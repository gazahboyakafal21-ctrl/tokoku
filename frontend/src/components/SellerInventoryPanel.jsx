import { useEffect, useState } from 'react'
import { LoaderCircle, Package, Pencil, Plus, Printer, RefreshCw, Trash2, Upload } from 'lucide-react'
import api from '../lib/api'
import { useFeedback } from './FeedbackContext.js'
import './SellerInventoryPanel.css'

const LOW_STOCK_THRESHOLD = 5

const emptyForm = {
  title: '',
  description: '',
  category_id: '',
  type: 'product',
  price: '',
  status: 'draft',
  condition: 'like_new',
  brand: '',
  vehicle_brand: '',
  vehicle_model: '',
  vehicle_year: '',
  transmission: 'manual',
  fuel_type: 'petrol',
  mileage_km: '',
  property_type: 'house',
  land_area_sqm: '',
  building_area_sqm: '',
  bedrooms: '',
  bathrooms: '',
  property_location: '',
  property_address: '',
  stock: '1',
  manageVariants: false,
  sizesText: '',
  colorsText: '',
  variantStocks: {},
  weight_grams: '',
  dp_percentage: '',
  free_revision_limit: '0',
  images: [],
}

export default function SellerInventoryPanel({ shop, onOrderCompleted }) {
  const { confirmAction } = useFeedback()
  const [categories, setCategories] = useState([])
  const [listings, setListings] = useState([])
  const [orders, setOrders] = useState([])
  const [propertySurveys, setPropertySurveys] = useState([])
  const [shipmentDrafts, setShipmentDrafts] = useState({})
  const [propertyScheduleDrafts, setPropertyScheduleDrafts] = useState({})
  const [propertyFeeDrafts, setPropertyFeeDrafts] = useState({})
  const [updatingPropertySurveyId, setUpdatingPropertySurveyId] = useState(null)
  const [printingOrderId, setPrintingOrderId] = useState(null)
  const [deletingOrderId, setDeletingOrderId] = useState(null)
  const [serviceDpValues, setServiceDpValues] = useState({})
  const [deliverableFiles, setDeliverableFiles] = useState({})
  const [uploadingServiceOrderId, setUploadingServiceOrderId] = useState(null)
  const [uploadProgress, setUploadProgress] = useState(0)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [editingListing, setEditingListing] = useState(null)
  const [editPrice, setEditPrice] = useState('')
  const [editStock, setEditStock] = useState('')
  const [editWeightGrams, setEditWeightGrams] = useState('')
  const [editVariantStocks, setEditVariantStocks] = useState({})
  const [form, setForm] = useState(emptyForm)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const availableCategories = categories.filter((category) => category.type === form.type)
  const selectedCategory = availableCategories.find((category) => String(category.id) === String(form.category_id))
  const selectedCategoryRoot = categories.find(
    (category) => String(category.id) === String(selectedCategory?.parent_id)
  ) || selectedCategory
  const isElectronics = selectedCategoryRoot?.slug === 'electronics'
  const isFashion = selectedCategoryRoot?.slug === 'fashion'
  const isVehicle = selectedCategoryRoot?.slug === 'vehicles'
  const isProperty = selectedCategoryRoot?.slug === 'assets'
  const isPhysicalProduct = form.type === 'product' && !isProperty
  const isEditingProperty = editingListing?.type === 'product' && editingListing?.category?.slug === 'assets'
  const sizes = [...new Set(form.sizesText.split(',').map((value) => value.trim()).filter(Boolean))]
  const colors = [...new Set(form.colorsText.split(',').map((value) => value.trim()).filter(Boolean))]
  const lowStockListings = listings.filter((listing) => {
    if (listing.type !== 'product' || !listing.product_detail) return false
    if (listing.variants?.length) {
      return listing.variants.some((variant) => Number(variant.stock) <= LOW_STOCK_THRESHOLD)
    }
    return Number(listing.product_detail.stock) <= LOW_STOCK_THRESHOLD
  })
  const variantCombinations = form.manageVariants && isFashion
    ? (sizes.length ? sizes : [null]).flatMap((size) => (colors.length ? colors : [null]).map((color) => ({
      size,
      color,
      key: JSON.stringify([size, color]),
    })))
    : []

  const loadData = async () => {
    setLoading(true)
    setError('')
    try {
      const [categoryResponse, listingResponse, orderResponse, surveyResponse] = await Promise.all([
        api.get('/seller/listings/categories'),
        api.get('/seller/listings'),
        api.get('/seller/orders'),
        api.get('/seller/property-surveys'),
      ])
      setCategories(categoryResponse.data.categories || [])
      setListings(listingResponse.data.data || [])
      setOrders(orderResponse.data.data || [])
      setPropertySurveys(surveyResponse.data.data || [])
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal memuat data penjual.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    if (shop?.status !== 'active') return

    Promise.all([
      api.get('/seller/listings/categories'),
      api.get('/seller/listings'),
      api.get('/seller/orders'),
      api.get('/seller/property-surveys'),
    ]).then(([categoryResponse, listingResponse, orderResponse, surveyResponse]) => {
      setCategories(categoryResponse.data.categories || [])
      setListings(listingResponse.data.data || [])
      setOrders(orderResponse.data.data || [])
      setPropertySurveys(surveyResponse.data.data || [])
      setLoading(false)
    }).catch((err) => {
      setError(err.response?.data?.message || 'Gagal memuat data penjual.')
      setLoading(false)
    })
  }, [shop?.status])

  useEffect(() => {
    if (!printingOrderId) return undefined

    const finishPrinting = () => {
      document.body.classList.remove('seller-printing')
      setPrintingOrderId(null)
    }

    document.body.classList.add('seller-printing')
    window.addEventListener('afterprint', finishPrinting)
    window.print()

    return () => {
      window.removeEventListener('afterprint', finishPrinting)
      document.body.classList.remove('seller-printing')
    }
  }, [printingOrderId])

  const updateForm = (event) => {
    const { name, value, files } = event.target
    setForm((current) => ({
      ...current,
      [name]: files ? Array.from(files) : value,
    }))
  }

  const submitListing = async (event) => {
    event.preventDefault()
    if (form.type === 'product' && isFashion && form.manageVariants && !sizes.length && !colors.length) {
      setError('Masukkan setidaknya satu ukuran atau warna.')
      return
    }
    if (isPhysicalProduct && (!form.weight_grams || Number(form.weight_grams) < 1 || Number(form.weight_grams) > 1000000)) {
      setError('Berat produk (gram) wajib diisi untuk produk kategori selain Aset.')
      return
    }
    if (sizes.length > 10 || colors.length > 10) {
      setError('Maksimal 10 ukuran dan 10 warna per listing.')
      return
    }
    if (variantCombinations.length > 100) {
      setError('Jumlah kombinasi varian tidak boleh lebih dari 100.')
      return
    }
    const totalVariantStock = variantCombinations.reduce(
      (total, variant) => total + Number(form.variantStocks[variant.key] || 0),
      0
    )
    if (totalVariantStock > 100000) {
      setError('Total stok seluruh varian tidak boleh melebihi 100.000.')
      return
    }
    if (variantCombinations.some(({ key }) =>
      form.variantStocks[key] === undefined ||
      form.variantStocks[key] === '' ||
      Number(form.variantStocks[key]) < 1
    )) {
      setError('Setiap kombinasi ukuran dan warna wajib memiliki stok minimal 1.')
      return
    }

    setSaving(true)
    setError('')
    setNotice('')

    try {
      const payload = new FormData()
      payload.append('title', form.title)
      payload.append('description', form.description)
      payload.append('category_id', form.category_id)
      payload.append('type', form.type)
      payload.append('price', form.price)
      payload.append('status', form.status)

      if (form.type === 'product') {
        payload.append('condition', form.condition)
        payload.append('stock', variantCombinations.length ? String(totalVariantStock) : form.stock)
        if (form.brand.trim()) payload.append('brand', form.brand.trim())
        if (isPhysicalProduct && form.weight_grams) payload.append('weight_grams', form.weight_grams)
        sizes.forEach((size) => payload.append('variant_options[size][]', size))
        colors.forEach((color) => payload.append('variant_options[color][]', color))
        variantCombinations.forEach((variant, index) => {
          if (variant.size !== null) payload.append(`variants[${index}][size]`, variant.size)
          if (variant.color !== null) payload.append(`variants[${index}][color]`, variant.color)
          payload.append(`variants[${index}][stock]`, form.variantStocks[variant.key] || '0')
        })
      } else {
        if (form.dp_percentage) payload.append('dp_percentage', form.dp_percentage)
        payload.append('free_revision_limit', form.free_revision_limit)
      }

      if (isVehicle) {
        payload.append('vehicle_brand', form.vehicle_brand)
        payload.append('vehicle_model', form.vehicle_model)
        payload.append('vehicle_year', form.vehicle_year)
        payload.append('transmission', form.transmission)
        payload.append('fuel_type', form.fuel_type)
        payload.append('mileage_km', form.mileage_km)
      }

      if (isProperty) {
        payload.append('property_type', form.property_type)
        payload.append('land_area_sqm', form.land_area_sqm)
        if (form.property_type !== 'land') {
          payload.append('building_area_sqm', form.building_area_sqm)
        }
        if (form.property_type === 'house') {
          payload.append('bedrooms', form.bedrooms)
          payload.append('bathrooms', form.bathrooms)
        }
        payload.append('location', form.property_location)
        if (form.property_address.trim()) {
          payload.append('address', form.property_address.trim())
        }
      }

      form.images.forEach((image) => payload.append('images[]', image))

      await api.post('/seller/listings', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      setNotice('Produk atau layanan berhasil ditambahkan.')
      setForm(emptyForm)
      setShowForm(false)
      await loadData()
    } catch (err) {
      const validation = err.response?.data?.errors
      setError(validation
        ? Object.values(validation).flat().join(' ')
        : err.response?.data?.message || 'Produk atau layanan gagal disimpan.')
    } finally {
      setSaving(false)
    }
  }

  const updateListingStatus = async (listing, status) => {
    setError('')
    setNotice('')
    try {
      await api.put(`/seller/listings/${listing.id}`, { status })
      setNotice(status === 'active'
        ? 'Produk atau layanan sudah aktif dan dapat dilihat pembeli.'
        : 'Status produk atau layanan berhasil diperbarui.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Status gagal diperbarui.')
    }
  }

  const beginEditListing = (listing) => {
    setEditingListing(listing)
    setEditPrice(String(listing.price))
    setEditStock(String(listing.product_detail?.stock ?? 0))
    setEditWeightGrams(listing.product_detail?.weight_grams ? String(listing.product_detail.weight_grams) : '')
    setEditVariantStocks(Object.fromEntries(
      (listing.variants || []).map((variant) => [variant.id, String(variant.stock)])
    ))
    setError('')
    setNotice('')
  }

  const saveListingChanges = async (event) => {
    event.preventDefault()
    if (!editingListing) return
    if (
      editingListing.type === 'product' &&
      !isEditingProperty &&
      (!editWeightGrams || Number(editWeightGrams) < 1 || Number(editWeightGrams) > 1000000)
    ) {
      setError('Berat produk (gram) wajib diisi untuk produk kategori selain Aset.')
      return
    }

    setSaving(true)
    setError('')
    setNotice('')
    const payload = {
      price: Number(editPrice),
      ...(editingListing.type === 'product' && !isEditingProperty
        ? { weight_grams: Number(editWeightGrams) }
        : {}),
      ...(editingListing.variants?.length
        ? {
          variants: editingListing.variants.map((variant) => ({
            id: variant.id,
            stock: Number(editVariantStocks[variant.id]),
          })),
        }
        : { stock: Number(editStock) }),
    }

    try {
      await api.put(`/seller/listings/${editingListing.id}`, payload)
      setNotice('Harga dan stok listing berhasil diperbarui.')
      setEditingListing(null)
      await loadData()
    } catch (err) {
      const validation = err.response?.data?.errors
      setError(validation
        ? Object.values(validation).flat().join(' ')
        : err.response?.data?.message || 'Harga dan stok gagal diperbarui.')
    } finally {
      setSaving(false)
    }
  }

  const updateServiceDp = async (listing) => {
    const dpPercentage = serviceDpValues[listing.id]
    if (!dpPercentage || Number(dpPercentage) < 30 || Number(dpPercentage) > 70) {
      setError('DP layanan harus diatur antara 30% dan 70%.')
      return
    }

    setError('')
    setNotice('')
    try {
      await api.put(`/seller/listings/${listing.id}`, { dp_percentage: Number(dpPercentage) })
      setNotice('Persentase DP layanan berhasil disimpan.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Persentase DP layanan gagal disimpan.')
    }
  }

  const uploadServiceDeliverable = async (serviceOrder) => {
    const file = deliverableFiles[serviceOrder.id]
    if (!file) {
      setError('Pilih file hasil layanan terlebih dahulu.')
      return
    }

    setUploadingServiceOrderId(serviceOrder.id)
    setUploadProgress(0)
    setError('')
    setNotice('')
    try {
      const payload = new FormData()
      payload.append('file', file)
      const { data } = await api.post(
        `/seller/service-orders/${serviceOrder.id}/deliverables`,
        payload,
        {
          headers: { 'Content-Type': 'multipart/form-data' },
          timeout: 300000,
          onUploadProgress: (event) => {
            if (event.total) {
              setUploadProgress(Math.round((event.loaded / event.total) * 100))
            }
          },
        },
      )
      setNotice(data.message || 'File hasil layanan berhasil diunggah.')
      setDeliverableFiles((current) => ({ ...current, [serviceOrder.id]: null }))
      await loadData()
    } catch (err) {
      setError(err.response?.status === 413
        ? 'Server hosting menolak ukuran file ini. Batas aplikasi adalah 50 MB; periksa batas unggahan PHP atau proxy hosting.'
        : err.code === 'ECONNABORTED'
          ? 'Unggahan memerlukan waktu terlalu lama. Periksa koneksi lalu coba kembali.'
          : err.response?.data?.message || 'File hasil layanan gagal diunggah.')
    } finally {
      setUploadingServiceOrderId(null)
      setUploadProgress(0)
    }
  }

  const deleteListing = async (listing) => {
    if (!window.confirm(`Hapus "${listing.title}"? Tindakan ini tidak dapat dibatalkan.`)) return
    try {
      await api.delete(`/seller/listings/${listing.id}`)
      setNotice('Produk atau layanan berhasil dihapus.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Produk atau layanan gagal dihapus.')
    }
  }

  const updateOrderStatus = async (order, status, extra = {}) => {
    setError('')
    setNotice('')
    try {
      await api.put(`/seller/orders/${order.id}/status`, { status, ...extra })
      setNotice(
        status === 'completed'
          ? 'Pesanan selesai & di-ACC. Saldo tersedia toko telah diperbarui dan dapat diajukan pencairannya.'
          : 'Status pesanan berhasil diperbarui.'
      )
      await loadData()
      if (status === 'completed') {
        onOrderCompleted?.()
      }
    } catch (err) {
      setError(err.response?.data?.message || 'Status pesanan gagal diperbarui.')
    }
  }

  const toDateTimeLocal = (value) => {
    if (!value) return ''
    const date = new Date(value)
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
  }

  const updatePropertySurvey = async (survey, action) => {
    setError('')
    setNotice('')
    const payload = { action }
    if (action === 'propose_schedule') {
      const proposedAt = propertyScheduleDrafts[survey.id] || toDateTimeLocal(survey.requested_at)
      if (!proposedAt) {
        setError('Pilih jadwal alternatif terlebih dahulu.')
        return
      }
      payload.proposed_at = new Date(proposedAt).toISOString()
    }
    if (action === 'complete_survey') {
      const fee = propertyFeeDrafts[survey.id]
      if (!fee || Number(fee) < 1) {
        setError('Masukkan booking fee yang valid.')
        return
      }
      payload.booking_fee_amount = Number(fee)
    }

    setUpdatingPropertySurveyId(survey.id)
    try {
      const { data } = await api.put(`/seller/property-surveys/${survey.id}`, payload)
      setNotice(data.message || 'Status survey properti berhasil diperbarui.')
      await loadData()
    } catch (err) {
      const validationMessage = Object.values(err.response?.data?.errors || {}).flat()[0]
      setError(validationMessage || err.response?.data?.message || 'Status survey properti gagal diperbarui.')
    } finally {
      setUpdatingPropertySurveyId(null)
    }
  }

  const confirmExternalPropertyPayment = async (survey) => {
    setError('')
    setNotice('')
    setUpdatingPropertySurveyId(survey.id)
    try {
      const { data } = await api.post(`/seller/property-surveys/${survey.id}/confirm-external-payment`)
      setNotice(data.message || 'Pembayaran luar SiTOKO berhasil dikonfirmasi.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Konfirmasi pembayaran luar SiTOKO gagal.')
    } finally {
      setUpdatingPropertySurveyId(null)
    }
  }

  const deleteOrderHistory = async (order) => {
    const confirmed = await confirmAction({
      title: 'Hapus riwayat pesanan?',
      message: 'Pesanan ini akan disembunyikan dari daftar toko. Data transaksi tetap tersimpan.',
      confirmText: 'Hapus riwayat',
      danger: true,
    })
    if (!confirmed) return

    setError('')
    setNotice('')
    setDeletingOrderId(order.id)
    try {
      await api.delete(`/seller/orders/${order.id}`)
      setNotice('Riwayat pesanan berhasil dihapus.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Riwayat pesanan gagal dihapus.')
    } finally {
      setDeletingOrderId(null)
    }
  }

  const shipOrder = (order) => {
    const draft = shipmentDrafts[order.id] || {}
    const carrier = draft.carrier?.trim() || order.shipping_details?.carrier || 'JNE'
    const trackingNumber = draft.tracking_number?.trim() || ''
    if (!carrier || !trackingNumber) {
      setError('Pilih kurir dan masukkan nomor resi sebelum mengirim pesanan.')
      return
    }
    updateOrderStatus(order, 'shipped', { carrier, tracking_number: trackingNumber })
  }

  const printReceipt = (order) => setPrintingOrderId(order.id)

  if (shop?.status !== 'active') {
    return (
      <div className="seller-inventory-message">
        Pengelolaan produk dan pesanan akan tersedia setelah toko disetujui oleh administrator.
      </div>
    )
  }

  return (
    <div className="seller-inventory">
      {error && <div className="seller-inventory-error" role="alert">{error}</div>}
      {notice && <div className="seller-inventory-notice" role="status">{notice}</div>}

      <div className="seller-inventory-toolbar">
        <div>
          <span>PRODUK &amp; LAYANAN</span>
          <strong>{listings.length} listing</strong>
        </div>
        <div>
          <button type="button" onClick={loadData} disabled={loading}>
            <RefreshCw size={16} /> Segarkan
          </button>
          <button type="button" className="seller-inventory-add" onClick={() => setShowForm(true)}>
            <Plus size={16} /> Tambahkan Produk
          </button>
        </div>
      </div>

      {lowStockListings.length > 0 && (
        <section className="seller-low-stock">
          <div className="seller-low-stock-heading">
            <strong>Stok menipis</strong>
            <span>{lowStockListings.length} produk perlu diperhatikan</span>
          </div>
          <p>Menampilkan stok tersisa 5 unit atau kurang.</p>
          {lowStockListings.map((listing) => (
            <article key={listing.id}>
              <strong>{listing.title}</strong>
              {listing.variants?.length ? (
                <ul>
                  {listing.variants
                    .filter((variant) => Number(variant.stock) <= LOW_STOCK_THRESHOLD)
                    .map((variant) => (
                      <li key={variant.id}>
                        {Object.values(variant.attributes || {}).join(' / ') || 'Varian'}:
                        {' '}{variant.stock} unit
                      </li>
                    ))}
                </ul>
              ) : (
                <span>
                  {Number(listing.product_detail.stock) === 0
                    ? 'Stok habis'
                    : `Tersisa ${listing.product_detail.stock} unit`}
                </span>
              )}
            </article>
          ))}
        </section>
      )}

      {showForm && (
        <form className="seller-listing-form" onSubmit={submitListing}>
          <h3>{form.type === 'product' ? 'Tambah produk' : 'Tambah layanan'}</h3>
          <div className="seller-listing-grid">
            <label>
              Nama <span>*</span>
              <input name="title" value={form.title} onChange={updateForm} required maxLength={200} placeholder="Nama produk atau layanan" />
            </label>
            <label>
              Jenis <span>*</span>
              <select
                name="type"
                value={form.type}
                onChange={(event) => setForm((current) => ({
                  ...current,
                  type: event.target.value,
                  category_id: '',
                  manageVariants: false,
                  sizesText: '',
                  colorsText: '',
                  variantStocks: {},
                }))}
              >
                <option value="product">Produk</option>
                <option value="service">Layanan</option>
              </select>
            </label>
            <label>
              Kategori <span>*</span>
              <select
                name="category_id"
                value={form.category_id}
                onChange={(event) => setForm((current) => ({
                  ...current,
                  category_id: event.target.value,
                  manageVariants: false,
                  vehicle_brand: '',
                  vehicle_model: '',
                  vehicle_year: '',
                  transmission: 'manual',
                  fuel_type: 'petrol',
                  mileage_km: '',
                  property_type: 'house',
                  land_area_sqm: '',
                  building_area_sqm: '',
                  bedrooms: '',
                  bathrooms: '',
                  property_location: '',
                  property_address: '',
                }))}
                required
              >
                <option value="">Pilih kategori</option>
                {availableCategories.map((category) => (
                  <option key={category.id} value={category.id}>{category.name}</option>
                ))}
                {availableCategories.length === 0 && (
                  <option value="" disabled>Belum ada kategori untuk jenis ini</option>
                )}

              </select>
            </label>
            <label>
              Harga <span>*</span>
              <input name="price" type="number" min="0" step="100" value={form.price} onChange={updateForm} required placeholder="0" />
            </label>

            {form.type === 'product' ? (
              <>
                <label>
                  Kondisi
                  <select name="condition" value={form.condition} onChange={updateForm}>
                    <option value="new">Baru</option>
                    <option value="like_new">Seperti baru</option>
                    <option value="good">Baik</option>
                    <option value="fair">Layak</option>
                  </select>
                </label>
                {isElectronics && (
                  <label>
                    Merek <span>*</span>
                    <input
                      name="brand"
                      value={form.brand}
                      onChange={updateForm}
                      required
                      maxLength={100}
                      placeholder="Contoh: Samsung"
                    />
                  </label>
                )}
                {!(isFashion && form.manageVariants) && <label>
                  Stok
                  <input name="stock" type="number" min="1" max="100000" value={form.stock} onChange={updateForm} required />
                </label>}
                {isPhysicalProduct && (
                  <label>
                    Berat (gram) <span>*</span>
                    <input
                      name="weight_grams"
                      type="number"
                      min="1"
                      max="1000000"
                      value={form.weight_grams}
                      onChange={updateForm}
                      required
                      placeholder="Contoh: 500"
                    />
                  </label>
                )}
                {isFashion && (
                  <label className="seller-variant-toggle">
                    <input
                      type="checkbox"
                      checked={form.manageVariants}
                      onChange={(event) => setForm((current) => ({
                        ...current,
                        manageVariants: event.target.checked,
                      }))}
                    />
                    Atur ukuran/warna dengan stok per kombinasi
                  </label>
                )}
              </>
            ) : (
              <>
                <label>
                  Uang muka (30–70%) <span>*</span>
                  <input name="dp_percentage" type="number" min="30" max="70" step="0.01" value={form.dp_percentage} onChange={updateForm} required />
                </label>
                <label>
                  Revisi gratis
                  <input name="free_revision_limit" type="number" min="0" max="100" value={form.free_revision_limit} onChange={updateForm} />
                </label>
              </>
            )}

            {isVehicle && (
              <section className="seller-category-detail">
                <h4>Detail kendaraan</h4>
                <div className="seller-category-detail-grid">
                  <label>
                    Merek kendaraan <span>*</span>
                    <input name="vehicle_brand" value={form.vehicle_brand} onChange={updateForm} required maxLength={100} placeholder="Contoh: Toyota" />
                  </label>
                  <label>
                    Model kendaraan <span>*</span>
                    <input name="vehicle_model" value={form.vehicle_model} onChange={updateForm} required maxLength={100} placeholder="Contoh: Avanza" />
                  </label>
                  <label>
                    Tahun kendaraan <span>*</span>
                    <input name="vehicle_year" type="number" min="1900" max={new Date().getFullYear() + 1} value={form.vehicle_year} onChange={updateForm} required placeholder="Contoh: 2022" />
                  </label>
                  <label>
                    Transmisi <span>*</span>
                    <select name="transmission" value={form.transmission} onChange={updateForm} required>
                      <option value="manual">Manual</option>
                      <option value="automatic">Otomatis</option>
                      <option value="cvt">CVT</option>
                      <option value="other">Lainnya</option>
                    </select>
                  </label>
                  <label>
                    Bahan bakar <span>*</span>
                    <select name="fuel_type" value={form.fuel_type} onChange={updateForm} required>
                      <option value="petrol">Bensin</option>
                      <option value="diesel">Diesel</option>
                      <option value="hybrid">Hybrid</option>
                      <option value="electric">Listrik</option>
                      <option value="other">Lainnya</option>
                    </select>
                  </label>
                  <label>
                    Kilometer pemakaian <span>*</span>
                    <input name="mileage_km" type="number" min="0" max="10000000" value={form.mileage_km} onChange={updateForm} required placeholder="Contoh: 25000" />
                  </label>
                </div>
              </section>
            )}

            {isProperty && (
              <section className="seller-category-detail">
                <h4>Detail aset / properti</h4>
                <div className="seller-category-detail-grid">
                  <label>
                    Jenis aset <span>*</span>
                    <select
                      name="property_type"
                      value={form.property_type}
                      onChange={(event) => setForm((current) => ({
                        ...current,
                        property_type: event.target.value,
                        building_area_sqm: '',
                        bedrooms: '',
                        bathrooms: '',
                      }))}
                      required
                    >
                      <option value="house">Rumah</option>
                      <option value="land">Tanah</option>
                      <option value="building">Gedung / bangunan</option>
                    </select>
                  </label>
                  <label>
                    Luas tanah (m²) <span>*</span>
                    <input name="land_area_sqm" type="number" min="0.01" step="0.01" value={form.land_area_sqm} onChange={updateForm} required placeholder="Contoh: 120" />
                  </label>
                  {form.property_type !== 'land' && (
                    <label>
                      Luas bangunan (m²) <span>*</span>
                      <input name="building_area_sqm" type="number" min="0.01" step="0.01" value={form.building_area_sqm} onChange={updateForm} required placeholder="Contoh: 90" />
                    </label>
                  )}
                  {form.property_type === 'house' && (
                    <>
                      <label>
                        Kamar tidur <span>*</span>
                        <input name="bedrooms" type="number" min="0" max="1000" value={form.bedrooms} onChange={updateForm} required />
                      </label>
                      <label>
                        Kamar mandi <span>*</span>
                        <input name="bathrooms" type="number" min="0" max="1000" value={form.bathrooms} onChange={updateForm} required />
                      </label>
                    </>
                  )}
                  <label>
                    Lokasi properti <span>*</span>
                    <input name="property_location" value={form.property_location} onChange={updateForm} required maxLength={255} placeholder="Contoh: Serang, Banten" />
                  </label>
                  <label>
                    Alamat lengkap
                    <textarea name="property_address" rows="2" value={form.property_address} onChange={updateForm} maxLength={2000} placeholder="Alamat atau patokan lokasi properti" />
                  </label>
                </div>
              </section>
            )}

            <label>
              Status awal
              <select name="status" value={form.status} onChange={updateForm}>
                <option value="draft">Draf</option>
                <option value="active">Aktif</option>
                <option value="paused">Dijeda</option>
              </select>
            </label>
          </div>

          {form.type === 'product' && isFashion && form.manageVariants && (
            <section className="seller-variant-config" aria-label="Pengaturan varian fashion">
              <h4>Varian produk fashion</h4>
              <p>Pisahkan pilihan dengan koma. Stok dikelola terpisah untuk setiap kombinasi.</p>
              <div className="seller-variant-options">
                <label>
                  Ukuran
                  <input
                    value={form.sizesText}
                    onChange={(event) => setForm((current) => ({ ...current, sizesText: event.target.value }))}
                    placeholder="Contoh: S, M, L, XL"
                    maxLength={500}
                  />
                </label>
                <label>
                  Warna
                  <input
                    value={form.colorsText}
                    onChange={(event) => setForm((current) => ({ ...current, colorsText: event.target.value }))}
                    placeholder="Contoh: Hitam, Putih"
                    maxLength={500}
                  />
                </label>
              </div>
              {(sizes.length > 10 || colors.length > 10) && (
                <p className="seller-variant-error">Maksimal 10 ukuran dan 10 warna per listing.</p>
              )}
              {variantCombinations.length > 0 && (
                <div className="seller-variant-stock-list">
                  {variantCombinations.map((variant) => (
                    <label key={variant.key}>
                      <span>{[variant.size, variant.color].filter(Boolean).join(' · ') || 'Varian'}</span>
                      <input
                        type="number"
                        min="1"
                        max="100000"
                        required
                        value={form.variantStocks[variant.key] ?? ''}
                        onChange={(event) => setForm((current) => ({
                          ...current,
                          variantStocks: {
                            ...current.variantStocks,
                            [variant.key]: event.target.value,
                          },
                        }))}
                        placeholder="Stok"
                        aria-label={`Stok ${[variant.size, variant.color].filter(Boolean).join(' ')}`}
                      />
                    </label>
                  ))}
                </div>
              )}
              {variantCombinations.length > 100 && (
                <p className="seller-variant-error">Kurangi pilihan agar jumlah kombinasi maksimal 100.</p>
              )}
              <small>Total stok varian: {variantCombinations.reduce(
                (total, variant) => total + Number(form.variantStocks[variant.key] || 0),
                0
              )}</small>
            </section>
          )}

          <label>
            Deskripsi <span>*</span>
            <textarea name="description" rows="4" value={form.description} onChange={updateForm} required maxLength={5000} placeholder="Jelaskan kondisi, detail, atau cakupan layanan." />
          </label>

          <label className="seller-image-upload">
            <Upload size={18} />
            <span>{form.images.length ? `${form.images.length} gambar dipilih` : 'Pilih hingga 6 gambar'}</span>
            <input name="images" type="file" accept="image/jpeg,image/png,image/webp" multiple onChange={updateForm} />
          </label>

          <div className="seller-listing-form-actions">
            <button type="button" onClick={() => setShowForm(false)} disabled={saving}>Batal</button>
            <button type="submit" disabled={saving}>
              {saving ? <LoaderCircle size={16} className="seller-spinner" /> : <Plus size={16} />}
              Simpan listing
            </button>
          </div>
        </form>
      )}

      {editingListing && (
        <form className="seller-listing-edit-form" onSubmit={saveListingChanges}>
          <div className="seller-listing-edit-heading">
            <div>
              <span>EDIT LISTING</span>
              <strong>{editingListing.title}</strong>
            </div>
            <button type="button" onClick={() => setEditingListing(null)} disabled={saving}>Tutup</button>
          </div>
          <label>
            Harga (Rp)
            <input
              type="number"
              min="0"
              step="100"
              value={editPrice}
              onChange={(event) => setEditPrice(event.target.value)}
              required
            />
          </label>
          {editingListing.type === 'product' && !isEditingProperty && (
            <label>
              Berat (gram) <span>*</span>
              <input
                type="number"
                min="1"
                max="1000000"
                value={editWeightGrams}
                onChange={(event) => setEditWeightGrams(event.target.value)}
                required
              />
            </label>
          )}
          {editingListing.type === 'product' && (editingListing.variants?.length ? (
            <div className="seller-variant-stock-list">
              {editingListing.variants.map((variant) => (
                <label key={variant.id}>
                  <span>{Object.values(variant.attributes || {}).join(' / ') || 'Varian'}</span>
                  <input
                    type="number"
                    min="0"
                    max="100000"
                    value={editVariantStocks[variant.id] ?? ''}
                    onChange={(event) => setEditVariantStocks((current) => ({
                      ...current,
                      [variant.id]: event.target.value,
                    }))}
                    required
                    aria-label={`Stok ${Object.values(variant.attributes || {}).join(' ')}`}
                  />
                </label>
              ))}
            </div>
          ) : (
            <label>
              Stok tersedia
              <input
                type="number"
                min="0"
                max="100000"
                value={editStock}
                onChange={(event) => setEditStock(event.target.value)}
                required
              />
            </label>
          ))}
          <div className="seller-listing-form-actions">
            <button type="button" onClick={() => setEditingListing(null)} disabled={saving}>Batal</button>
            <button type="submit" disabled={saving}>
              {saving ? <LoaderCircle size={16} className="seller-spinner" /> : <Pencil size={15} />}
              Simpan perubahan
            </button>
          </div>
        </form>
      )}

      {loading ? (
        <div className="seller-inventory-loading"><LoaderCircle size={22} className="seller-spinner" /> Memuat listing...</div>
      ) : listings.length === 0 ? (
        <div className="seller-inventory-empty">
          <Package size={32} />
          <strong>Belum ada listing</strong>
          <span>Tambahkan produk atau layanan pertama agar muncul di marketplace.</span>
        </div>
      ) : (
        <div className="seller-listings">
          {listings.map((listing) => (
            <article key={listing.id}>
              <div>
                <span className={`listing-status ${listing.status}`}>{listing.status}</span>
                <h3>{listing.title}</h3>
                <p>{listing.category?.name || 'Tanpa kategori'} · {listing.type === 'product' ? 'Produk' : 'Layanan'}</p>
                {listing.product_detail?.brand && <small>Merek: {listing.product_detail.brand}</small>}
                {listing.product_detail && <small>Stok: {listing.product_detail.stock}</small>}
                {listing.product_detail?.weight_grams && <small>Berat: {listing.product_detail.weight_grams} gram</small>}
                {listing.type === 'service' && (
                  <small>
                    DP: {listing.service_detail?.dp_percentage
                      ? `${Number(listing.service_detail.dp_percentage)}%`
                      : 'Belum diatur'}
                  </small>
                )}
                {listing.variants?.length > 0 && (
                  <small>
                    Varian: {[...new Set(listing.variants.flatMap((variant) => Object.values(variant.attributes || {})))].join(', ')}
                  </small>
                )}
              </div>
              <strong>Rp{Number(listing.price).toLocaleString('id-ID')}</strong>
              {listing.type === 'service' && !listing.service_detail?.dp_percentage && (
                <div className="seller-service-dp">
                  <label htmlFor={`service-dp-${listing.id}`}>Atur DP 30–70%</label>
                  <input
                    id={`service-dp-${listing.id}`}
                    type="number"
                    min="30"
                    max="70"
                    step="0.01"
                    value={serviceDpValues[listing.id] || ''}
                    onChange={(event) => setServiceDpValues((current) => ({
                      ...current,
                      [listing.id]: event.target.value,
                    }))}
                    required
                  />
                  <button type="button" onClick={() => updateServiceDp(listing)}>Simpan DP</button>
                </div>
              )}
              <div className="seller-listing-actions">
                <button
                  type="button"
                  onClick={() => beginEditListing(listing)}
                  aria-label={`Edit harga dan stok ${listing.title}`}
                >
                  <Pencil size={15} />
                </button>
                {listing.status !== 'active' ? (
                  <button type="button" onClick={() => updateListingStatus(listing, 'active')}>Aktifkan</button>
                ) : (
                  <button type="button" onClick={() => updateListingStatus(listing, 'paused')}>Jeda</button>
                )}
                <button type="button" className="danger" onClick={() => deleteListing(listing)} aria-label={`Hapus ${listing.title}`}>
                  <Trash2 size={15} />
                </button>
              </div>
            </article>
          ))}
        </div>
      )}

      <section className="seller-orders">
        <div className="seller-orders-heading">
          <h3>Pesanan masuk</h3>
          <button type="button" onClick={loadData} disabled={loading}>
            <RefreshCw size={14} /> Perbarui pesanan
          </button>
        </div>
        {orders.length === 0 ? (
          <p>Belum ada pesanan.</p>
        ) : (
          <div className="seller-orders-list">
            {orders.map((order) => (
            <article key={order.id}>
              <div className="seller-order-details">
                <div className="seller-order-meta">
                  <strong>{order.seller_order_number}</strong>
                  <span>{order.order?.user?.name || 'Pembeli'}</span>
                </div>
                {order.items?.map((item) => {
                  const variantDetails = Object.entries(item.attributes || {})
                    .filter(([key]) => key !== 'variant_id')
                    .map(([key, value]) => `${key === 'size' ? 'Ukuran' : 'Warna'}: ${value}`)
                  return (
                    <small key={item.id}>
                      {item.listing_title} × {item.quantity}
                      {variantDetails.length ? ` · ${variantDetails.join(' · ')}` : ''}
                    </small>
                  )
                })}
                  {order.items?.filter((item) => item.service_order).map((item) => {
                    const serviceOrder = item.service_order
                    const dpPaid = serviceOrder.milestones?.some(
                      (milestone) => milestone.milestone_type === 'dp' && milestone.payment_status === 'paid',
                    )
                    const finalPaid = serviceOrder.milestones?.some(
                      (milestone) => milestone.milestone_type === 'final' && milestone.payment_status === 'paid',
                    )
                    return (
                      <div className="seller-service-delivery" key={`delivery-${serviceOrder.id}`}>
                        <strong>
                          {item.listing_title} · {
                            finalPaid
                              ? 'Pelunasan diterima'
                              : serviceOrder.status === 'delivered'
                                ? 'Hasil menunggu pelunasan'
                                : dpPaid
                                  ? 'Sedang dikerjakan'
                                  : 'Menunggu pembayaran DP'
                          }
                        </strong>
                        <small>
                          DP {Number(serviceOrder.dp_percentage)}%{dpPaid ? ' dibayar' : ' belum dibayar'} · Sisa Rp
                          {Number(serviceOrder.remaining_amount).toLocaleString('id-ID')}
                        </small>
                        {serviceOrder.deliverables?.length > 0 && (
                          <small>{serviceOrder.deliverables.length} file hasil diunggah</small>
                        )}
                        {dpPaid && !finalPaid && order.status === 'processing' && (
                          <div>
                            <label className="seller-deliverable-picker">
                              <span>Pilih file hasil untuk customer</span>
                              <input
                                type="file"
                                accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.txt,.rtf,.odt,.ods,.odp,.csv,.jpg,.jpeg,.png,.webp"
                                aria-label={`Pilih file hasil ${item.listing_title}`}
                                onChange={(event) => {
                                  const file = event.target.files?.[0] || null
                                  if (file && file.size > 50 * 1024 * 1024) {
                                    setError('Ukuran file hasil maksimal 50 MB.')
                                    setDeliverableFiles((current) => ({
                                      ...current,
                                      [serviceOrder.id]: null,
                                    }))
                                    return
                                  }
                                  setError('')
                                  setDeliverableFiles((current) => ({
                                    ...current,
                                    [serviceOrder.id]: file,
                                  }))
                                }}
                              />
                            </label>
                            <button
                              type="button"
                              onClick={() => uploadServiceDeliverable(serviceOrder)}
                              disabled={uploadingServiceOrderId === serviceOrder.id}
                            >
                              <Upload size={14} />
                              {uploadingServiceOrderId === serviceOrder.id
                                ? `Mengunggah ${uploadProgress}%...`
                                : serviceOrder.deliverables?.length ? 'Unggah revisi hasil' : 'Unggah hasil layanan'}
                            </button>
                          </div>
                        )}
                        {dpPaid && !finalPaid && order.status === 'pending' && (
                          <small>DP sudah diterima. Pilih “Proses pesanan” untuk mulai mengerjakan dan mengunggah hasil.</small>
                        )}
                        {dpPaid && !finalPaid && order.status === 'processing' && (
                          <small>Customer dapat melunasi sisa setelah hasil diunggah; file baru dapat diunduh setelah lunas.</small>
                        )}
                      </div>
                    )
                  })}
              </div>
              <div className="seller-order-actions">
                <span className={`listing-status ${order.status}`}>{order.status}</span>
                <button type="button" onClick={() => printReceipt(order)}>
                  <Printer size={14} /> Cetak struk
                </button>
                {order.status === 'pending' && order.order?.order_type === 'property_purchase'
                  && order.order?.payment_status === 'paid' && (
                    <button type="button" onClick={() => updateOrderStatus(order, 'completed')}>
                      Konfirmasi penjualan selesai
                    </button>
                )}
                {order.status === 'processing' && order.order?.order_type === 'property_purchase' && (
                  <button type="button" onClick={() => updateOrderStatus(order, 'completed')}>
                    Konfirmasi penjualan selesai
                  </button>
                )}
                {order.status === 'pending' && order.order?.order_type !== 'property_purchase' && (
                  ['paid', 'partially_paid'].includes(order.order?.payment_status)
                  || order.order?.payments?.some((payment) => payment.provider === 'cod')
                ) && (
                  <button type="button" onClick={() => updateOrderStatus(order, 'processing')}>Proses pesanan</button>
                )}
                {order.status === 'pending'
                  && order.order?.order_type !== 'property_purchase'
                  && !['paid', 'partially_paid'].includes(order.order?.payment_status)
                  && !order.order?.payments?.some((payment) => payment.provider === 'cod') && (
                    <small>Menunggu pembayaran customer sebelum pesanan dapat diproses.</small>
                )}
                {order.status === 'shipped' && order.items?.some((item) => item.listing_type === 'product') && (
                  <>
                    <small style={{ color: order.buyer_received_at ? '#15803d' : '#b45309', fontWeight: 600 }}>
                      {order.buyer_received_at
                        ? `Pembeli sudah konfirmasi pesanan diterima (${new Date(order.buyer_received_at).toLocaleString('id-ID')}). ACC untuk menyelesaikan & mencairkan saldo.`
                        : 'Menunggu pembeli mengonfirmasi pesanan diterima.'}
                    </small>
                    <button type="button" onClick={() => updateOrderStatus(order, 'completed')}>
                      {order.buyer_received_at ? 'ACC & Selesaikan Pesanan' : 'ACC Selesaikan'}
                    </button>
                  </>
                )}
                {order.status === 'completed' && !order.seller_accepted_at && order.order?.order_type !== 'property_purchase' && (
                  <button type="button" onClick={() => updateOrderStatus(order, 'completed')}>
                    ACC Layanan Selesai
                  </button>
                )}
                {order.status === 'completed' && order.seller_accepted_at && (
                  <small style={{ color: '#15803d', fontWeight: 600 }}>
                    Di-ACC seller ({new Date(order.seller_accepted_at).toLocaleString('id-ID')}) · Saldo tersedia siap dicairkan.
                  </small>
                )}
                {['pending', 'cancelled'].includes(order.status) && (
                  <button
                    type="button"
                    className="seller-order-delete"
                    onClick={() => deleteOrderHistory(order)}
                    disabled={deletingOrderId === order.id}
                    aria-label={`Hapus riwayat pesanan ${order.seller_order_number}`}
                  >
                    <Trash2 size={14} />
                    {deletingOrderId === order.id ? 'Menghapus...' : 'Hapus riwayat'}
                  </button>
                )}
              </div>
              {order.status === 'processing' && (
                order.order?.order_type === 'property_purchase'
                  ? <small>Transaksi properti menunggu konfirmasi penyelesaian oleh seller.</small>
                  :
                order.items?.some((item) => item.listing_type === 'product')
                  ? (
                    <form
                      className="seller-shipment-form"
                      onSubmit={(event) => {
                        event.preventDefault()
                        shipOrder(order)
                      }}
                    >
                      <label>
                        Kurir (pengiriman manual)
                        <select
                          required
                          disabled={Boolean(order.shipping_details?.carrier)}
                          value={shipmentDrafts[order.id]?.carrier ?? order.shipping_details?.carrier ?? 'JNE'}
                          onChange={(event) => setShipmentDrafts((current) => ({
                            ...current,
                            [order.id]: { ...current[order.id], carrier: event.target.value },
                          }))}
                        >
                          <option value="JNE">JNE</option>
                          <option value="JNT">JNT</option>
                          <option value="TIKI">TIKI</option>
                        </select>
                      </label>
                      <label>
                        Nomor resi
                        <input
                          type="text"
                          required
                          maxLength={100}
                          value={shipmentDrafts[order.id]?.tracking_number || ''}
                          onChange={(event) => setShipmentDrafts((current) => ({
                            ...current,
                            [order.id]: { ...current[order.id], tracking_number: event.target.value },
                          }))}
                          placeholder="Masukkan nomor resi"
                        />
                      </label>
                      <button type="submit">Simpan resi & kirim pesanan</button>
                    </form>
                  )
                  : <small>Unggah hasil layanan untuk menunggu pelunasan customer.</small>
              )}
              <div className={`seller-print-receipt ${printingOrderId === order.id ? 'is-target' : ''}`}>
                <h1>Struk Pesanan SiTOKO</h1>
                <p>Nomor pesanan: {order.seller_order_number}</p>
                <p>Pembeli: {order.order?.recipient_name || order.order?.user?.name || 'Pembeli'}</p>
                <p>Telepon: {order.order?.recipient_phone || '-'}</p>
                <p>Alamat: {order.order?.shipping_address || '-'}</p>
                <hr />
                {(order.items || []).map((item) => (
                  <p key={`receipt-${item.id}`}>
                    {item.listing_title} × {item.quantity} · Rp{Number(item.subtotal || 0).toLocaleString('id-ID')}
                  </p>
                ))}
                <hr />
                <strong>Total: Rp{Number(order.total_amount || 0).toLocaleString('id-ID')}</strong>
                <p>Status pembayaran: {order.order?.payment_status === 'paid' ? 'Lunas' : order.order?.payments?.some((payment) => payment.provider === 'cod') ? 'COD' : 'Menunggu pembayaran'}</p>
                <p>Kurir: {order.shipments?.[0]?.carrier || order.shipping_details?.carrier || '-'}</p>
                <p>Nomor resi: {order.shipments?.[0]?.tracking_number || '-'}</p>
              </div>
            </article>
            ))}
          </div>
        )}
      </section>

      <section className="seller-property-surveys">
        <div className="seller-property-surveys-heading">
          <div>
            <span>RUMAH &amp; TANAH</span>
            <h3>Survey dan booking fee</h3>
          </div>
          <button type="button" onClick={loadData} disabled={loading}>
            <RefreshCw size={14} /> Perbarui
          </button>
        </div>
        {propertySurveys.length === 0 ? (
          <p>Belum ada permintaan survey properti.</p>
        ) : (
          <div className="seller-property-surveys-list">
            {propertySurveys.map((survey) => {
              const isUpdating = updatingPropertySurveyId === survey.id
              return (
                <article className="seller-property-survey-card" key={survey.id}>
                  <div className="seller-property-survey-details">
                    <strong>{survey.listing?.title || 'Listing properti'}</strong>
                    <span>Pembeli: {survey.buyer?.name || 'Pembeli'}</span>
                    <small>Status: {({
                      requested: 'Menunggu jadwal seller',
                      reschedule_proposed: 'Menunggu konfirmasi jadwal pembeli',
                      scheduled: 'Jadwal dikonfirmasi',
                      survey_completed: 'Survey selesai',
                      booking_payment_pending: 'Menunggu booking fee',
                      booked: 'Properti dibooking',
                      final_payment_pending: 'Menunggu pelunasan SiTOKO',
                      external_payment_reported: 'Menunggu konfirmasi pembayaran luar',
                      rejected: 'Ditolak',
                      released: 'Reservasi dilepas',
                      sold: 'Terjual',
                    })[survey.status] || survey.status}</small>
                    {(survey.scheduled_at || survey.proposed_at || survey.requested_at) && (
                      <small>
                        Jadwal: {new Date(
                          survey.scheduled_at || survey.proposed_at || survey.requested_at,
                        ).toLocaleString('id-ID')}
                      </small>
                    )}
                    {survey.buyer_note && <p>Catatan pembeli: {survey.buyer_note}</p>}
                    {survey.seller_note && <p>Catatan seller: {survey.seller_note}</p>}
                    {Number(survey.booking_fee_amount) > 0 && (
                      <small>Booking fee: Rp{Number(survey.booking_fee_amount).toLocaleString('id-ID')}</small>
                    )}
                    {survey.status === 'booked' && (
                      <small>
                        Booking fee sudah diterima SiTOKO dan tidak refundable. Reservasi tetap aktif sampai dilepas seller.
                      </small>
                    )}
                    {survey.status === 'external_payment_reported' && (
                      <small>Referensi pembayaran pembeli: {survey.external_payment_reference || '-'}</small>
                    )}
                  </div>

                  {survey.status === 'requested' && (
                    <div className="seller-property-survey-actions">
                      <button
                        type="button"
                        onClick={() => updatePropertySurvey(survey, 'confirm_schedule')}
                        disabled={isUpdating}
                      >
                        Konfirmasi jadwal
                      </button>
                      <label>
                        Jadwal alternatif
                        <input
                          type="datetime-local"
                          min={toDateTimeLocal(new Date())}
                          value={propertyScheduleDrafts[survey.id] ?? toDateTimeLocal(survey.requested_at)}
                          onChange={(event) => setPropertyScheduleDrafts((current) => ({
                            ...current,
                            [survey.id]: event.target.value,
                          }))}
                        />
                      </label>
                      <button
                        type="button"
                        onClick={() => updatePropertySurvey(survey, 'propose_schedule')}
                        disabled={isUpdating}
                      >
                        Ajukan jadwal alternatif
                      </button>
                      <button
                        type="button"
                        className="danger"
                        onClick={() => updatePropertySurvey(survey, 'reject')}
                        disabled={isUpdating}
                      >
                        Tolak permintaan
                      </button>
                    </div>
                  )}

                  {survey.status === 'scheduled' && (
                    <div className="seller-property-survey-actions">
                      <label>
                        Booking fee setelah survey (Rp)
                        <input
                          type="number"
                          min="1"
                          max={Math.max(1, Number(survey.listing?.price || 1) - 1)}
                          step="1"
                          value={propertyFeeDrafts[survey.id] || ''}
                          onChange={(event) => setPropertyFeeDrafts((current) => ({
                            ...current,
                            [survey.id]: event.target.value,
                          }))}
                        />
                      </label>
                      <button
                        type="button"
                        onClick={() => updatePropertySurvey(survey, 'complete_survey')}
                        disabled={isUpdating}
                      >
                        Tandai survey selesai &amp; atur fee
                      </button>
                      <small>Booking fee hanya dapat ditetapkan setelah waktu survey sesuai jadwal.</small>
                    </div>
                  )}

                  {survey.status === 'booked' && (
                    <div className="seller-property-survey-actions">
                      <button
                        type="button"
                        className="danger"
                        onClick={() => updatePropertySurvey(survey, 'release_reservation')}
                        disabled={isUpdating}
                      >
                        Lepas reservasi
                      </button>
                    </div>
                  )}

                  {survey.status === 'external_payment_reported' && (
                    <div className="seller-property-survey-actions">
                      <button
                        type="button"
                        onClick={() => confirmExternalPropertyPayment(survey)}
                        disabled={isUpdating}
                      >
                        Konfirmasi pembayaran &amp; selesaikan
                      </button>
                    </div>
                  )}
                </article>
              )
            })}
          </div>
        )}
      </section>
    </div>
  )
}
