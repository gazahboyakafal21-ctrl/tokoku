import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useEffect, useState } from 'react'
import {
  ArrowLeft,
  Minus,
  Plus,
  ShoppingBag,
  Trash2,
  ShoppingCart,
  ArrowRight,
  PackageCheck,
  Check,
  MapPin,
  CreditCard,
  ShieldCheck,
  Truck,
} from 'lucide-react'
import { useCart } from '../components/CartContext.js'
import { useFeedback } from '../components/FeedbackContext.js'
import api from '../lib/api'
import { mapListing } from '../lib/catalog'
import './CartPage.css'

function formatPrice(price) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(price)
}

function CartPage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const buySlug = searchParams.get('buy')
  const buyVariantId = searchParams.get('variant')
  const [addresses, setAddresses] = useState([])
  const [directListing, setDirectListing] = useState(null)
  const [directListingError, setDirectListingError] = useState('')
  const [directQuantity, setDirectQuantity] = useState(1)
  const [selectedAddress, setSelectedAddress] = useState('')
  const [showAddressForm, setShowAddressForm] = useState(false)
  const [checkingOut, setCheckingOut] = useState(false)
  const [regionLoading, setRegionLoading] = useState(false)
  const [regions, setRegions] = useState({
    provinces: [],
    cities: [],
    districts: [],
    villages: [],
  })
  const [addressForm, setAddressForm] = useState({
    label: 'Rumah',
    recipient_name: '',
    phone: '',
    province: '',
    provinceId: '',
    city: '',
    cityId: '',
    district: '',
    districtId: '',
    subdistrict: '',
    postal_code: '',
    address_line: '',
  })
  const {
    cart,
    cartCount,
    cartSubtotal,
    updateQuantity,
    removeFromCart,
  } = useCart()

  const { showToast, confirmAction } = useFeedback()

  useEffect(() => {
    if (!buySlug) return undefined

    let active = true
    api.get(`/catalog/listings/${encodeURIComponent(buySlug)}`)
      .then(({ data }) => {
        if (active) {
          const variants = data.listing.variants || []
          const variantMatches = buyVariantId
            ? variants.some((variant) => String(variant.id) === buyVariantId && variant.stock > 0)
            : variants.length === 0
          if (!variantMatches) {
            setDirectListingError('Pilih ukuran dan warna yang masih tersedia dari halaman detail listing.')
            setDirectListing(null)
            return
          }
          setDirectListing(data.listing)
          setDirectListingError('')
          setDirectQuantity(1)
        }
      })
      .catch((error) => {
        if (active) {
          setDirectListingError(error.response?.data?.message || 'Listing tidak tersedia untuk checkout.')
        }
      })

    return () => {
      active = false
    }
  }, [buySlug, buyVariantId])

  useEffect(() => {
    api.get('/addresses').then(({ data }) => {
      const rows = data.addresses || []
      setAddresses(rows)
      setSelectedAddress(String(rows.find((address) => address.is_default)?.id || rows[0]?.id || ''))
    }).catch(() => {})
  }, [])

  useEffect(() => {
    if (!showAddressForm || regions.provinces.length) return undefined

    let active = true
    api.get('/regions/provinces')
      .then(({ data }) => {
        if (active) {
          setRegions((current) => ({
            ...current,
            provinces: data.regions || [],
          }))
        }
      })
      .catch((err) => {
        if (active) {
          showToast(err.response?.data?.message || 'Data provinsi belum dapat dimuat.', 'error')
        }
      })

    return () => {
      active = false
    }
  }, [regions.provinces.length, showAddressForm, showToast])

  const loadRegions = async (type, id) => {
    setRegionLoading(true)
    try {
      const { data } = await api.get(`/regions/${type}/${id}`)
      return data.regions || []
    } catch (err) {
      showToast(err.response?.data?.message || 'Data wilayah belum dapat dimuat.', 'error')
      return null
    } finally {
      setRegionLoading(false)
    }
  }

  const selectProvince = async (provinceId) => {
    const province = regions.provinces.find((item) => item.id === provinceId)
    setAddressForm((current) => ({
      ...current,
      province: province?.name || '',
      provinceId,
      city: '',
      cityId: '',
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      cities: [],
      districts: [],
      villages: [],
    }))

    if (!provinceId) return
    const cities = await loadRegions('regencies', provinceId)
    if (cities) {
      setRegions((current) => ({ ...current, cities }))
    } else {
      setAddressForm((current) => ({ ...current, province: '', provinceId: '' }))
    }
  }

  const selectCity = async (cityId) => {
    const city = regions.cities.find((item) => item.id === cityId)
    setAddressForm((current) => ({
      ...current,
      city: city?.name || '',
      cityId,
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      districts: [],
      villages: [],
    }))

    if (!cityId) return
    const districts = await loadRegions('districts', cityId)
    if (districts) {
      setRegions((current) => ({ ...current, districts }))
    } else {
      setAddressForm((current) => ({ ...current, city: '', cityId: '' }))
    }
  }

  const selectDistrict = async (districtId) => {
    const district = regions.districts.find((item) => item.id === districtId)
    setAddressForm((current) => ({
      ...current,
      district: district?.name || '',
      districtId,
      subdistrict: '',
    }))
    setRegions((current) => ({ ...current, villages: [] }))

    if (!districtId) return
    const villages = await loadRegions('villages', districtId)
    if (villages) {
      setRegions((current) => ({ ...current, villages }))
    } else {
      setAddressForm((current) => ({ ...current, district: '', districtId: '' }))
    }
  }

  const handleRemove = async (item) => {
    const confirmed = await confirmAction({
      title: 'Hapus produk?',
      message: `Apakah kamu yakin ingin menghapus "${item.name}" dari keranjang?`,
      confirmText: 'Ya, hapus',
      cancelText: 'Batal',
      danger: true,
    })

    if (!confirmed) return

    removeFromCart(item.id)
    showToast('Produk berhasil dihapus dari keranjang.', 'success')
  }

  const handleCheckout = () => {
    if (!sessionStorage.getItem('tokoku_token')) {
      const redirect = buySlug ? `/cart?buy=${encodeURIComponent(buySlug)}` : '/cart'
      navigate(`/auth?redirect=${encodeURIComponent(redirect)}`)
      showToast('Silakan login sebelum melanjutkan checkout.', 'info')
      return
    }

    if (!addresses.length) {
      setShowAddressForm(true)
      showToast('Tambahkan alamat pengiriman sebelum checkout.', 'info')
      return
    }

    if (!selectedAddress) {
      showToast('Pilih alamat pengiriman.', 'info')
      return
    }

    setCheckingOut(true)
    const checkoutPayload = {
      address_id: Number(selectedAddress),
      notes: '',
    }
    if (buySlug && directListing) {
      checkoutPayload.listing_id = directListing.id
      checkoutPayload.quantity = directQuantity
      if (buyVariantId) checkoutPayload.variant_id = Number(buyVariantId)
    }

    api.post('/orders/checkout', checkoutPayload).then(({ data }) => {
      showToast(`Pesanan ${data.order.order_number} berhasil dibuat.`, 'success')
      window.location.assign(data.payment_url)
    }).catch((err) => {
      showToast(err.response?.data?.message || err.response?.data?.errors?.cart?.[0] || 'Checkout gagal diproses.', 'error')
    }).finally(() => setCheckingOut(false))
  }

  const saveAddress = async (event) => {
    event.preventDefault()
    try {
      const addressPayload = {
        label: addressForm.label,
        recipient_name: addressForm.recipient_name,
        phone: addressForm.phone,
        province: addressForm.province,
        city: addressForm.city,
        district: addressForm.district,
        subdistrict: addressForm.subdistrict,
        postal_code: addressForm.postal_code,
        address_line: addressForm.address_line,
      }
      const { data } = await api.post('/addresses', {
        ...addressPayload,
        is_default: true,
      })
      setAddresses((current) => [...current.map((address) => ({ ...address, is_default: false })), data.address])
      setSelectedAddress(String(data.address.id))
      setShowAddressForm(false)
      setAddressForm({
        label: 'Rumah',
        recipient_name: '',
        phone: '',
        province: '',
        provinceId: '',
        city: '',
        cityId: '',
        district: '',
        districtId: '',
        subdistrict: '',
        postal_code: '',
        address_line: '',
      })
      showToast('Alamat pengiriman berhasil ditambahkan.', 'success')
    } catch (err) {
      const validation = err.response?.data?.errors
      showToast(validation ? Object.values(validation).flat().join(' ') : 'Alamat gagal disimpan.', 'error')
    }
  }

  const checkoutItems = buySlug
    ? directListing
      ? [{
        ...mapListing(directListing),
        variant: directListing.variants?.find((variant) => String(variant.id) === buyVariantId)?.attributes || null,
        quantity: directQuantity,
      }]
      : []
    : cart
  const checkoutCount = buySlug
    ? directListing
      ? directQuantity
      : 0
    : cartCount
  const checkoutSubtotal = buySlug
    ? directListing
      ? Number(directListing.price) * directQuantity
      : 0
    : cartSubtotal
  const checkoutPaymentAmount = checkoutItems.reduce((total, item) => {
    const itemSubtotal = item.price * item.quantity
    if (item.type !== 'service') return total + itemSubtotal

    return total + itemSubtotal * Number(item.dpPercentage ?? 100) / 100
  }, 0)
  const remainingServiceAmount = checkoutSubtotal - checkoutPaymentAmount
  const directVariant = directListing?.variants?.find((variant) => String(variant.id) === buyVariantId)
  const directStock = directVariant?.stock ?? directListing?.product_detail?.stock ?? 100
  const selectedAddressRecord = addresses.find((address) => String(address.id) === selectedAddress)
  const selectedAddressLocation = selectedAddressRecord
    ? [
      selectedAddressRecord.address_line,
      selectedAddressRecord.subdistrict,
      selectedAddressRecord.district,
      selectedAddressRecord.city,
      selectedAddressRecord.province,
      selectedAddressRecord.postal_code,
    ].filter(Boolean).join(', ')
    : ''

  return (
    <main className="cart-page">
      <div className="cart-container">
        <Link to="/" className="cart-back-link">
          <ArrowLeft size={17} />
          Lanjut belanja
        </Link>

        <div className="cart-heading">
          <div>
            <span className="cart-kicker">SITOKO • BELANJA</span>
            <h1>{buySlug ? 'Checkout Cepat' : 'Keranjang Belanja'}</h1>
            <p>{buySlug ? 'Selesaikan pembelian listing ini tanpa mengubah isi keranjang.' : 'Periksa kembali produk pilihanmu sebelum melanjutkan.'}</p>
          </div>

          <div className="cart-heading-icon">
            <ShoppingCart size={27} />
          </div>
        </div>

        {buySlug && !directListing && !directListingError ? (
          <section className="cart-empty">
            <p>Memuat listing untuk checkout...</p>
          </section>
        ) : buySlug && directListingError ? (
          <section className="cart-empty">
            <h2>Listing tidak dapat di-checkout</h2>
            <p>{directListingError}</p>
            <Link to="/products" className="cart-primary-button">Kembali ke katalog</Link>
          </section>
        ) : checkoutItems.length === 0 ? (
          <section className="cart-empty">
            <div className="cart-empty-icon">
              <ShoppingBag size={43} />
            </div>
            <h2>Keranjangmu masih kosong</h2>
            <p>Yuk, temukan produk menarik dan tambahkan ke keranjangmu.</p>
            <Link to="/" className="cart-primary-button">
              Mulai Belanja <ArrowRight size={17} />
            </Link>
          </section>
        ) : (
          <div className="cart-layout">
            <div className="cart-checkout-steps" aria-label="Tahapan checkout">
              <div className="cart-checkout-step complete">
                <span><Check size={14} /></span>
                <div><small>LANGKAH 01</small><strong>Keranjang</strong></div>
              </div>
              <div className="cart-step-connector complete" />
              <div className="cart-checkout-step current" aria-current="step">
                <span>02</span>
                <div><small>LANGKAH 02</small><strong>Pengiriman</strong></div>
              </div>
              <div className="cart-step-connector" />
              <div className="cart-checkout-step">
                <span>03</span>
                <div><small>LANGKAH 03</small><strong>Pembayaran</strong></div>
              </div>
            </div>

            <div className="cart-main-column">
              <section className="cart-items-section">
              <div className="cart-items-heading">
                <div>
                  <span className="cart-section-eyebrow">RINGKASAN PRODUK</span>
                  <h2>{buySlug ? 'Listing yang akan dibeli' : 'Produk Pilihanmu'}</h2>
                </div>
                <span className="cart-item-count">{checkoutCount} barang</span>
              </div>

              <div className="cart-items-list">
                {checkoutItems.map((item) => {
                  const Icon = typeof item.icon === 'function' || item.icon?.$$typeof
                    ? item.icon
                    : ShoppingBag

                  return (
                    <article className="cart-item" key={item.id}>
                      <div className={`cart-item-visual visual-${item.color || 'blue'}`}>
                        <Icon size={36} strokeWidth={1.5} />
                      </div>

                      <div className="cart-item-info">
                        <span className="cart-item-category">{item.category}</span>
                        <h3>{item.name}</h3>
                        <p className="cart-item-seller">{item.seller}</p>
                        {item.variant && (
                          <p className="cart-item-variant">
                            {Object.entries(item.variant).map(([key, value]) => `${key === 'size' ? 'Ukuran' : 'Warna'}: ${value}`).join(' · ')}
                          </p>
                        )}
                        <strong>{formatPrice(item.price)}</strong>
                        {item.type === 'service' && (
                          <p className="cart-item-variant">
                            DP {Number(item.dpPercentage ?? 100)}% · Bayar sekarang {formatPrice(
                              item.price * item.quantity * Number(item.dpPercentage ?? 100) / 100
                            )}
                          </p>
                        )}

                        <div className="cart-quantity">
                          <button
                            type="button"
                            disabled={item.type === 'service' || (buySlug
                              ? directQuantity <= 1
                              : item.quantity <= 1)}
                            onClick={() => buySlug
                              ? setDirectQuantity((quantity) => quantity - 1)
                              : updateQuantity(item.id, item.quantity - 1)}
                            aria-label={`Kurangi jumlah ${item.name}`}
                          >
                            <Minus size={15} />
                          </button>

                          <span>{item.quantity}</span>

                          <button
                            type="button"
                            disabled={item.type === 'service' || (buySlug
                              && directQuantity >= Number(directStock))}
                            onClick={() => buySlug
                              ? setDirectQuantity((quantity) => Math.min(
                                quantity + 1,
                                Number(directStock)
                              ))
                              : updateQuantity(item.id, item.quantity + 1)}
                            aria-label={`Tambah jumlah ${item.name}`}
                          >
                            <Plus size={15} />
                          </button>
                        </div>
                      </div>

                      <div className="cart-item-actions">
                        {!buySlug && <button
                          type="button"
                          className="cart-remove-button"
                          onClick={() => handleRemove(item)}
                          aria-label={`Hapus ${item.name}`}
                        >
                          <Trash2 size={17} />
                        </button>}
                        <span className="cart-item-total">
                          {formatPrice(item.price * item.quantity)}
                        </span>
                      </div>
                    </article>
                  )
                })}
              </div>
              </section>

              <section className="cart-delivery-section">
              <header className="cart-feature-heading">
                <div className="cart-feature-icon delivery"><MapPin size={20} /></div>
                <div>
                  <span className="cart-section-eyebrow">TUJUAN PESANAN</span>
                  <h2>Alamat pengiriman</h2>
                  <p>Pilih alamat yang akan digunakan untuk pesanan ini.</p>
                </div>
              </header>

              {addresses.length > 0 ? (
                <>
                  <div className="cart-address-select">
                    <label>
                      Pilih alamat tersimpan
                      <select value={selectedAddress} onChange={(event) => setSelectedAddress(event.target.value)}>
                        {addresses.map((address) => (
                          <option key={address.id} value={address.id}>
                            {address.label} - {address.address_line}
                          </option>
                        ))}
                      </select>
                    </label>
                    <button type="button" onClick={() => setShowAddressForm(true)}>
                      <Plus size={15} /> Tambah alamat
                    </button>
                  </div>
                  {selectedAddressRecord && (
                    <div className="cart-address-preview">
                      <div className="cart-address-preview-icon"><Truck size={18} /></div>
                      <div>
                        <div className="cart-address-preview-title">
                          <strong>{selectedAddressRecord.label || 'Alamat pengiriman'}</strong>
                          {selectedAddressRecord.is_default && <span>UTAMA</span>}
                        </div>
                        <p>{selectedAddressRecord.recipient_name} · {selectedAddressRecord.phone}</p>
                        <small>{selectedAddressLocation}</small>
                      </div>
                    </div>
                  )}
                </>
              ) : (
                <div className="cart-address-empty">
                  <div>
                    <strong>Tambahkan alamat tujuan</strong>
                    <p>Alamat diperlukan agar pesanan dapat diproses.</p>
                  </div>
                  <button type="button" onClick={() => setShowAddressForm(true)}>
                    <Plus size={15} /> Tambah alamat
                  </button>
                </div>
              )}

              {showAddressForm && (
                <form className="cart-address-form" onSubmit={saveAddress}>
                  <div className="cart-address-form-heading">
                    <div>
                      <strong>Alamat baru</strong>
                      <span>Lengkapi detail penerima dan lokasi.</span>
                    </div>
                    <button type="button" className="cart-address-form-close" onClick={() => setShowAddressForm(false)}>
                      Batal
                    </button>
                  </div>
                  <div className="cart-address-form-grid">
                    {[
                      ['label', 'Label alamat'],
                      ['recipient_name', 'Nama penerima'],
                      ['phone', 'Nomor penerima'],
                    ].map(([name, label]) => (
                      <label key={name}>
                        {label}
                        <input
                          name={name}
                          value={addressForm[name]}
                          onChange={(event) => setAddressForm((current) => ({
                            ...current,
                            [name]: event.target.value,
                          }))}
                          required
                          maxLength={name === 'label' ? 50 : name === 'phone' ? 20 : 100}
                        />
                      </label>
                    ))}
                    <label>
                      Provinsi
                      <select
                        required
                        disabled={regionLoading}
                        value={addressForm.provinceId}
                        onChange={(event) => selectProvince(event.target.value)}
                      >
                        <option value="">Pilih provinsi</option>
                        {regions.provinces.map((province) => (
                          <option key={province.id} value={province.id}>{province.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kota/Kabupaten
                      <select
                        required
                        disabled={!addressForm.provinceId || regionLoading}
                        value={addressForm.cityId}
                        onChange={(event) => selectCity(event.target.value)}
                      >
                        <option value="">Pilih kota/kabupaten</option>
                        {regions.cities.map((city) => (
                          <option key={city.id} value={city.id}>{city.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kecamatan
                      <select
                        required
                        disabled={!addressForm.cityId || regionLoading}
                        value={addressForm.districtId}
                        onChange={(event) => selectDistrict(event.target.value)}
                      >
                        <option value="">Pilih kecamatan</option>
                        {regions.districts.map((district) => (
                          <option key={district.id} value={district.id}>{district.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kelurahan/Desa
                      <select
                        required
                        disabled={!addressForm.districtId || regionLoading}
                        value={addressForm.subdistrict}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          subdistrict: event.target.value,
                        }))}
                      >
                        <option value="">Pilih kelurahan/desa</option>
                        {regions.villages.map((village) => (
                          <option key={village.id} value={village.name}>{village.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kode pos
                      <input
                        inputMode="numeric"
                        pattern="[0-9]{5}"
                        value={addressForm.postal_code}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          postal_code: event.target.value.replace(/\D/g, '').slice(0, 5),
                        }))}
                        required
                        maxLength={5}
                      />
                    </label>
                    <label className="cart-address-full">
                      Alamat lengkap
                      <textarea
                        value={addressForm.address_line}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          address_line: event.target.value,
                        }))}
                        required
                        maxLength={500}
                        rows={3}
                      />
                    </label>
                  </div>
                  <div className="cart-address-form-actions">
                    <button type="button" onClick={() => setShowAddressForm(false)}>Batal</button>
                    <button type="submit" disabled={regionLoading}>
                      {regionLoading ? 'Memuat wilayah...' : 'Simpan alamat'}
                    </button>
                  </div>
                </form>
              )}
              </section>

              <section className="cart-payment-card">
              <div className="cart-feature-icon payment"><ShieldCheck size={20} /></div>
              <div className="cart-payment-copy">
                <span className="cart-section-eyebrow">PEMBAYARAN AMAN</span>
                <h2>Selesaikan pembayaran di Midtrans</h2>
                <p>Setelah melanjutkan, kamu akan diarahkan ke halaman pembayaran Midtrans untuk memilih metode yang tersedia.</p>
              </div>
              <div className="cart-payment-mark"><CreditCard size={18} /><span>SNAP</span></div>
              </section>
            </div>

            <aside className="cart-summary">
              <div className="cart-summary-heading">
                <div>
                  <span className="cart-section-eyebrow">SATU LANGKAH LAGI</span>
                  <h2>Ringkasan belanja</h2>
                </div>
                <div className="cart-summary-icon"><ShoppingBag size={18} /></div>
              </div>

              <div className="cart-summary-row">
                <span>Total barang</span>
                <strong>{checkoutCount} barang</strong>
              </div>

              <div className="cart-summary-row">
                <span>Total pesanan</span>
                <strong>{formatPrice(checkoutSubtotal)}</strong>
              </div>

              {remainingServiceAmount > 0 && (
                <div className="cart-summary-row">
                  <span>Sisa pembayaran layanan</span>
                  <strong>{formatPrice(remainingServiceAmount)}</strong>
                </div>
              )}

              <div className="cart-summary-note">
                <PackageCheck size={18} />
                Ongkos kirim dan biaya lainnya dihitung saat checkout.
              </div>

              <div className="cart-summary-total">
                <span>Bayar sekarang</span>
                <strong>{formatPrice(checkoutPaymentAmount)}</strong>
              </div>

              <button
                type="button"
                className="cart-checkout-button"
                onClick={handleCheckout}
                disabled={checkingOut}
              >
                {checkingOut ? 'Memproses...' : 'Lanjut ke pembayaran'} <ArrowRight size={17} />
              </button>

              <p className="cart-secure-note">
                <ShieldCheck size={14} /> Data pesananmu diproses dengan aman.
              </p>
            </aside>
          </div>
        )}
      </div>
    </main>
  )
}

export default CartPage
