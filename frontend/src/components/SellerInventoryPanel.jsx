import { useEffect, useState } from 'react'
import { LoaderCircle, Package, Plus, RefreshCw, Trash2, Upload } from 'lucide-react'
import api from '../lib/api'
import './SellerInventoryPanel.css'

const emptyForm = {
  title: '',
  description: '',
  category_id: '',
  type: 'product',
  price: '',
  status: 'draft',
  condition: 'like_new',
  brand: '',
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

export default function SellerInventoryPanel({ shop }) {
  const [categories, setCategories] = useState([])
  const [listings, setListings] = useState([])
  const [orders, setOrders] = useState([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState(emptyForm)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const selectedCategory = categories.find((category) => String(category.id) === String(form.category_id))
  const isElectronics = selectedCategory?.slug === 'electronics'
  const isFashion = selectedCategory?.slug === 'fashion'
  const sizes = [...new Set(form.sizesText.split(',').map((value) => value.trim()).filter(Boolean))]
  const colors = [...new Set(form.colorsText.split(',').map((value) => value.trim()).filter(Boolean))]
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
      const [categoryResponse, listingResponse, orderResponse] = await Promise.all([
        api.get('/seller/listings/categories'),
        api.get('/seller/listings'),
        api.get('/seller/orders'),
      ])
      setCategories(categoryResponse.data.categories || [])
      setListings(listingResponse.data.data || [])
      setOrders(orderResponse.data.data || [])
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
    ]).then(([categoryResponse, listingResponse, orderResponse]) => {
      setCategories(categoryResponse.data.categories || [])
      setListings(listingResponse.data.data || [])
      setOrders(orderResponse.data.data || [])
      setLoading(false)
    }).catch((err) => {
      setError(err.response?.data?.message || 'Gagal memuat data penjual.')
      setLoading(false)
    })
  }, [shop?.status])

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
    if (variantCombinations.some(({ key }) => form.variantStocks[key] === undefined || form.variantStocks[key] === '')) {
      setError('Isi stok untuk setiap kombinasi ukuran dan warna.')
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
        if (form.weight_grams) payload.append('weight_grams', form.weight_grams)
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

  const updateOrderStatus = async (order, status) => {
    setError('')
    setNotice('')
    try {
      await api.put(`/seller/orders/${order.id}/status`, { status })
      setNotice('Status pesanan berhasil diperbarui.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Status pesanan gagal diperbarui.')
    }
  }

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
            <Plus size={16} /> Tambah listing
          </button>
        </div>
      </div>

      {showForm && (
        <form className="seller-listing-form" onSubmit={submitListing}>
          <h3>Tambah produk atau layanan</h3>
          <div className="seller-listing-grid">
            <label>
              Nama <span>*</span>
              <input name="title" value={form.title} onChange={updateForm} required maxLength={200} placeholder="Nama produk atau layanan" />
            </label>
            <label>
              Jenis <span>*</span>
              <select name="type" value={form.type} onChange={updateForm}>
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
                }))}
                required
              >
                <option value="">Pilih kategori</option>
                {categories.map((category) => (
                  <option key={category.id} value={category.id}>{category.name}</option>
                ))}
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
                  <input name="stock" type="number" min="0" max="100000" value={form.stock} onChange={updateForm} required />
                </label>}
                <label>
                  Berat (gram)
                  <input name="weight_grams" type="number" min="1" value={form.weight_grams} onChange={updateForm} placeholder="Contoh: 500" />
                </label>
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
                  Uang muka (%)
                  <input name="dp_percentage" type="number" min="0" max="100" step="0.01" value={form.dp_percentage} onChange={updateForm} />
                </label>
                <label>
                  Revisi gratis
                  <input name="free_revision_limit" type="number" min="0" max="100" value={form.free_revision_limit} onChange={updateForm} />
                </label>
              </>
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
                        min="0"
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
                {listing.variants?.length > 0 && (
                  <small>
                    Varian: {[...new Set(listing.variants.flatMap((variant) => Object.values(variant.attributes || {})))].join(', ')}
                  </small>
                )}
              </div>
              <strong>Rp{Number(listing.price).toLocaleString('id-ID')}</strong>
              <div className="seller-listing-actions">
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
        <h3>Pesanan masuk</h3>
        {orders.length === 0 ? (
          <p>Belum ada pesanan.</p>
        ) : (
          orders.map((order) => (
            <article key={order.id}>
              <div>
                <strong>{order.seller_order_number}</strong>
                <span>{order.order?.user?.name || 'Pembeli'}</span>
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
              </div>
              <span className={`listing-status ${order.status}`}>{order.status}</span>
              {order.status === 'pending' && (
                <button type="button" onClick={() => updateOrderStatus(order, 'processing')}>Proses pesanan</button>
              )}
              {order.status === 'processing' && (
                <button type="button" onClick={() => updateOrderStatus(order, 'shipped')}>Kirim pesanan</button>
              )}
              {order.status === 'shipped' && (
                <button type="button" onClick={() => updateOrderStatus(order, 'completed')}>Selesaikan</button>
              )}
            </article>
          ))
        )}
      </section>
    </div>
  )
}
