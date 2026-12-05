import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import {
  ArrowLeft,
  CreditCard,
  CalendarDays,
  GraduationCap,
  MapPin,
  MessageCircle,
  MessageSquareText,
  ShoppingBag,
  ShoppingCart,
  Star,
  Store,
} from 'lucide-react'
import { useCart } from '../components/CartContext.js'
import { useFeedback } from '../components/FeedbackContext.js'
import ListingCard from '../components/ListingCard.jsx'
import MarketplaceFooter from '../components/MarketplaceFooter.jsx'
import MarketplaceHeader from '../components/MarketplaceHeader.jsx'
import api from '../lib/api'
import { formatPrice, mapListing } from '../lib/catalog'
import './ListingDetailPage.css'

function RatingStars({ rating }) {
  return (
    <span className="rating-stars" aria-label={`Rating ${rating} dari 5`}>
      {Array.from({ length: 5 }, (_, index) => (
        <Star
          key={index}
          size={15}
          fill={index < Math.round(rating) ? 'currentColor' : 'none'}
        />
      ))}
    </span>
  )
}

function ListingDetailPage() {
  const { slug } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const { addToCart } = useCart()
  const { showToast } = useFeedback()
  const [detailResponse, setDetailResponse] = useState(null)
  const [selectedImageId, setSelectedImageId] = useState(null)
  const [variantSelection, setVariantSelection] = useState({ slug: '', size: '', color: '' })
  const [eligibilityResponse, setEligibilityResponse] = useState(null)
  const [refreshKey, setRefreshKey] = useState(0)
  const [rating, setRating] = useState('5')
  const [comment, setComment] = useState('')
  const [reviewError, setReviewError] = useState('')
  const [submittingReview, setSubmittingReview] = useState(false)
  const [startingChat, setStartingChat] = useState(false)
  const [propertySurveyState, setPropertySurveyState] = useState(null)
  const [surveySchedule, setSurveySchedule] = useState('')
  const [surveyNote, setSurveyNote] = useState('')
  const [externalPaymentReference, setExternalPaymentReference] = useState('')
  const [surveyAction, setSurveyAction] = useState('')

  const currentDetail = detailResponse?.slug === slug && detailResponse?.refreshKey === refreshKey
    ? detailResponse
    : null
  const listing = currentDetail?.data?.listing
  const shop = listing?.shop
  const shopId = shop?.id
  const isAuthenticated = Boolean(sessionStorage.getItem('tokoku_token'))
  const selectedSize = variantSelection.slug === slug ? variantSelection.size : ''
  const selectedColor = variantSelection.slug === slug ? variantSelection.color : ''
  const eligibilityKey = `${shopId}:${refreshKey}`
  const currentEligibility = eligibilityResponse?.key === eligibilityKey
    ? eligibilityResponse
    : null
  const eligibilityLoading = Boolean(isAuthenticated && shopId && !currentEligibility)
  const isAssetListing = listing?.type === 'product' && listing.category?.slug === 'assets'
  const listingPropertySurveys = listing?.id != null
    && propertySurveyState?.listingId === listing.id
    ? propertySurveyState?.surveys || []
    : []
  const currentPropertySurvey = listingPropertySurveys.find(
    (survey) => !['rejected', 'released', 'sold'].includes(survey.status)
  ) || (listingPropertySurveys[0]?.status === 'sold' ? listingPropertySurveys[0] : null)

  useEffect(() => {
    let active = true
    api.get(`/catalog/listings/${encodeURIComponent(slug)}`)
      .then(({ data }) => {
        if (active) setDetailResponse({ slug, refreshKey, status: 'success', data })
      })
      .catch((error) => {
        console.error('Detail listing:', error)
        if (active) setDetailResponse({ slug, refreshKey, status: 'error' })
      })

    return () => {
      active = false
    }
  }, [slug, refreshKey])

  useEffect(() => {
    let active = true
    if (!isAuthenticated || !shopId) return undefined

    api.get(`/catalog/shops/${shopId}/review-eligibility`)
      .then(({ data }) => {
        if (active) setEligibilityResponse({ key: eligibilityKey, data })
      })
      .catch((error) => {
        console.error('Kelayakan rating toko:', error)
        if (active) setEligibilityResponse({
          key: eligibilityKey,
          data: { error: 'Status kelayakan rating gagal dimuat.' },
        })
      })

    return () => {
      active = false
    }
  }, [isAuthenticated, shopId, eligibilityKey])

  useEffect(() => {
    if (!isAuthenticated || !listing?.id || !isAssetListing) return undefined

    let active = true
    api.get('/property-surveys/mine', { params: { listing_id: listing.id } })
      .then(({ data }) => {
        if (active) {
          setPropertySurveyState({ listingId: listing.id, surveys: data.surveys || [], error: '' })
        }
      })
      .catch((error) => {
        if (active) {
          setPropertySurveyState({
            listingId: listing.id,
            surveys: [],
            error: error.response?.data?.message || 'Status survey properti gagal dimuat.',
          })
        }
      })

    return () => {
      active = false
    }
  }, [isAuthenticated, listing?.id, isAssetListing, refreshKey])

  const handleAddToCart = async () => {
    if (listing.variants?.length && !selectedVariant) {
      showToast('Pilih semua opsi varian yang tersedia terlebih dahulu.', 'info')
      return
    }

    if (!isAuthenticated) {
      showToast('Silakan login terlebih dahulu untuk melanjutkan.', 'info')
      navigate(`/auth?redirect=${encodeURIComponent(location.pathname)}`)
      return
    }

    const added = await addToCart({
      ...mapListing(listing),
      variantId: selectedVariant?.id,
    })
    showToast(
      added ? `${listing.title} ditambahkan ke keranjang.` : 'Produk gagal ditambahkan ke keranjang.',
      added ? 'success' : 'error'
    )
  }

  const handleBuyNow = () => {
    if (listing.variants?.length && !selectedVariant) {
      showToast('Pilih semua opsi varian yang tersedia terlebih dahulu.', 'info')
      return
    }

    const query = new URLSearchParams({ buy: slug })
    if (selectedVariant) query.set('variant', String(selectedVariant.id))
    const checkoutPath = `/cart?${query.toString()}`
    if (!isAuthenticated) {
      navigate(`/auth?redirect=${encodeURIComponent(checkoutPath)}`)
      return
    }

    navigate(checkoutPath)
  }

  const createPropertySurvey = async (event) => {
    event.preventDefault()
    if (!isAuthenticated) {
      navigate(`/auth?redirect=${encodeURIComponent(location.pathname)}`)
      return
    }
    if (!surveySchedule) return

    setSurveyAction('create')
    try {
      const { data } = await api.post('/property-surveys', {
        listing_id: listing.id,
        requested_at: new Date(surveySchedule).toISOString(),
        buyer_note: surveyNote.trim() || null,
      })
      setPropertySurveyState({
        listingId: listing.id,
        surveys: [data.survey],
        error: '',
      })
      setSurveySchedule('')
      setSurveyNote('')
      showToast(data.message || 'Permintaan survey berhasil dikirim.', 'success')
    } catch (error) {
      showToast(error.response?.data?.message || 'Permintaan survey gagal dikirim.', 'error')
    } finally {
      setSurveyAction('')
    }
  }

  const confirmSurveySchedule = async () => {
    setSurveyAction('confirm-schedule')
    try {
      const { data } = await api.post(`/property-surveys/${currentPropertySurvey.id}/confirm-schedule`)
      setPropertySurveyState((current) => ({
        ...current,
        surveys: (current?.surveys || []).map((survey) => survey.id === data.survey.id ? data.survey : survey),
      }))
      showToast(data.message || 'Jadwal survey dikonfirmasi.', 'success')
    } catch (error) {
      showToast(error.response?.data?.message || 'Konfirmasi jadwal gagal.', 'error')
    } finally {
      setSurveyAction('')
    }
  }

  const reportExternalPayment = async (event) => {
    event.preventDefault()
    setSurveyAction('report-payment')
    try {
      const { data } = await api.post(
        `/property-surveys/${currentPropertySurvey.id}/report-external-payment`,
        { payment_reference: externalPaymentReference.trim() },
      )
      setPropertySurveyState((current) => ({
        ...current,
        surveys: (current?.surveys || []).map((survey) => survey.id === data.survey.id ? data.survey : survey),
      }))
      setExternalPaymentReference('')
      showToast(data.message || 'Laporan pembayaran dikirim ke seller.', 'success')
    } catch (error) {
      showToast(error.response?.data?.message || 'Laporan pembayaran gagal dikirim.', 'error')
    } finally {
      setSurveyAction('')
    }
  }

  const handleChatWithSeller = async () => {
    if (!isAuthenticated) {
      navigate(`/auth?redirect=${encodeURIComponent(location.pathname)}`)
      return
    }

    setStartingChat(true)
    try {
      const { data } = await api.post('/messages/conversations', { shop_id: shopId })
      navigate(`/messages?conversation=${data.conversation.id}`)
    } catch (error) {
      showToast(error.response?.data?.message || 'Chat dengan penjual gagal dibuka.', 'error')
    } finally {
      setStartingChat(false)
    }
  }

  const handleReviewSubmit = async (event) => {
    event.preventDefault()
    setReviewError('')
    setSubmittingReview(true)

    try {
      await api.post(`/catalog/shops/${shopId}/reviews`, {
        seller_order_id: currentEligibility.data.seller_order_id,
        rating: Number(rating),
        comment: comment.trim() || null,
      })
      setComment('')
      setRefreshKey((current) => current + 1)
      showToast('Rating toko berhasil dikirim.', 'success')
    } catch (error) {
      setReviewError(error.response?.data?.message || 'Rating toko gagal dikirim.')
    } finally {
      setSubmittingReview(false)
    }
  }

  const response = currentDetail?.data
  const reviews = response?.shop_reviews || []
  const recommendations = response?.recommendations || { same_shop: [], other_shops: [] }
  const images = listing?.images || []
  const variants = listing?.variants || []
  const requiresSize = variants.some((variant) => variant.attributes?.size)
  const requiresColor = variants.some((variant) => variant.attributes?.color)
  const sizes = [...new Set(variants
    .filter((variant) => variant.stock > 0 && (!selectedColor || variant.attributes?.color === selectedColor))
    .map((variant) => variant.attributes?.size)
    .filter(Boolean))]
  const colors = [...new Set(variants
    .filter((variant) => variant.stock > 0 && (!selectedSize || variant.attributes?.size === selectedSize))
    .map((variant) => variant.attributes?.color)
    .filter(Boolean))]
  const selectedVariant = variants.find((variant) => (
    variant.stock > 0
    && (!requiresSize || variant.attributes?.size === selectedSize)
    && (!requiresColor || variant.attributes?.color === selectedColor)
  ))
  const image = images.find((item) => item.id === selectedImageId)
    || images.find((item) => item.is_primary)
    || images[0]
  const storageBase = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/api\/?$/, '')
  const detailUrl = image?.image_path ? `${storageBase}/storage/${image.image_path}` : ''
  const address = shop
    ? [shop.address_line, shop.subdistrict, shop.district, shop.city, shop.province, shop.postal_code]
      .filter(Boolean)
      .join(', ')
    : ''
  const ItemIcon = listing?.type === 'service' ? GraduationCap : ShoppingBag
  const isLoading = !currentDetail
  const isError = currentDetail?.status === 'error'
  const localDateTimeValue = (value) => {
    if (!value) return ''
    const date = new Date(value)
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
  }

  return (
    <div className="app-shell">
      <MarketplaceHeader />
      <main className="listing-detail-page">
        <div className="container listing-detail-content">
          <Link className="detail-back-link" to={listing?.type === 'service' ? '/services' : '/products'}>
            <ArrowLeft size={16} /> Kembali ke katalog
          </Link>

          {isLoading ? (
            <div className="empty-state">Memuat detail listing...</div>
          ) : isError ? (
            <div className="empty-state">
              Listing tidak ditemukan atau sudah tidak tersedia.
              <div><Link to="/products">Kembali ke katalog</Link></div>
            </div>
          ) : (
            <>
              <section className="listing-detail-grid">
                <div className="listing-detail-media">
                  <div className={`listing-detail-image visual-${listing.type === 'service' ? 'purple' : 'blue'}`}>
                    {detailUrl
                      ? <img src={detailUrl} alt={image.alt_text || listing.title} />
                      : <ItemIcon size={100} strokeWidth={1.2} />}
                    <span className="product-tag">{listing.type === 'service' ? 'Layanan' : 'Produk'}</span>
                  </div>
                  {images.length > 1 && (
                    <div className="listing-detail-gallery" aria-label="Galeri gambar listing">
                      {images.map((item, index) => (
                        <button
                          type="button"
                          key={item.id}
                          className={image?.id === item.id ? 'active' : ''}
                          onClick={() => setSelectedImageId(item.id)}
                          aria-label={`Tampilkan gambar ${index + 1}`}
                          aria-pressed={image?.id === item.id}
                        >
                          <img
                            src={`${storageBase}/storage/${item.image_path}`}
                            alt={item.alt_text || `${listing.title}, gambar ${index + 1}`}
                          />
                        </button>
                      ))}
                    </div>
                  )}
                </div>
                <div className="listing-detail-info">
                  <span className="section-kicker">{listing.category?.name || 'SITOKO'}</span>
                  <h1>{listing.title}</h1>
                  <p className="listing-detail-shop">
                    <Store size={16} /> {shop.name}
                    <span className={`shop-presence ${shop.is_online ? 'is-online' : ''}`}>
                      <span aria-hidden="true" />
                      {shop.is_online ? 'Pemilik sedang online' : 'Offline'}
                    </span>
                  </p>
                  <div className="listing-detail-rating">
                    <RatingStars rating={Number(response.shop_rating?.average ?? 0)} />
                    <span>{Number(response.shop_rating?.average ?? 0).toFixed(1)} ({response.shop_rating?.count ?? 0} ulasan toko)</span>
                  </div>
                  <strong className="listing-detail-price">{formatPrice(listing.price)}</strong>
                  {listing.type === 'service' && listing.service_detail?.dp_percentage != null && (
                    <p className="listing-detail-dp">
                      Uang muka: <strong>
                        {Number(listing.service_detail.dp_percentage).toLocaleString('id-ID', {
                          maximumFractionDigits: 2,
                        })}%
                      </strong>
                      {' · Bayar sekarang '}
                      <strong>{formatPrice(
                        Number(listing.price) * Number(listing.service_detail.dp_percentage) / 100
                      )}</strong>
                    </p>
                  )}
                  <p className="listing-detail-stock">
                    {listing.type === 'service'
                      ? 'Layanan tersedia'
                      : selectedVariant
                        ? `${selectedVariant.stock} stok varian tersedia`
                        : `${listing.product_detail?.stock ?? 0} stok tersedia`}
                  </p>
                  {listing.type === 'product' && listing.product_detail?.brand && (
                    <p className="listing-detail-brand">Merek: <strong>{listing.product_detail.brand}</strong></p>
                  )}
                  {variants.length > 0 && (
                    <div className="listing-variant-options">
                      {requiresSize && (
                        <label>
                          Ukuran
                          <select
                            value={selectedSize}
                            onChange={(event) => {
                              setVariantSelection({
                                slug,
                                size: event.target.value,
                                color: '',
                              })
                            }}
                          >
                            <option value="">Pilih ukuran</option>
                            {sizes.map((size) => <option key={size} value={size}>{size}</option>)}
                          </select>
                        </label>
                      )}
                      {requiresColor && (
                        <label>
                          Warna
                          <select
                            value={selectedColor}
                            onChange={(event) => setVariantSelection((current) => ({
                              slug,
                              size: current.slug === slug ? current.size : '',
                              color: event.target.value,
                            }))}
                          >
                            <option value="">Pilih warna</option>
                            {colors.map((color) => <option key={color} value={color}>{color}</option>)}
                          </select>
                        </label>
                      )}
                      {!selectedVariant && (
                        <small>
                          {requiresSize && !selectedSize
                            ? 'Pilih ukuran'
                            : requiresColor && !selectedColor
                              ? 'Pilih warna'
                              : 'Kombinasi ini tidak tersedia'}
                        </small>
                      )}
                    </div>
                  )}
                  <p className="listing-detail-description">{listing.description}</p>
                  {listing.type === 'product' && listing.product_detail?.condition && (
                    <p className="listing-detail-condition">Kondisi: {listing.product_detail.condition}</p>
                  )}
                  <div className="listing-detail-actions">
                    <button
                      type="button"
                      className="listing-chat-button"
                      onClick={handleChatWithSeller}
                      disabled={startingChat}
                    >
                      <MessageCircle size={17} /> {startingChat ? 'Membuka chat...' : 'Chat dengan Penjual'}
                    </button>
                    {!isAssetListing && (
                      <>
                        <button type="button" className="add-cart-button listing-detail-cart" onClick={handleAddToCart}>
                          <ShoppingCart size={17} /> Tambah ke Keranjang
                        </button>
                        <button type="button" className="listing-buy-now-button" onClick={handleBuyNow}>
                          <CreditCard size={17} /> Checkout
                        </button>
                      </>
                    )}
                  </div>
                  {isAssetListing && (
                    <section className="property-survey-panel">
                      <span className="section-kicker">TRANSAKSI PROPERTI</span>
                      <h2>Mulai dengan survey atau booking fee</h2>
                      <p>
                        Ajukan survey gratis dengan jadwal pilihanmu. Setelah survey, seller akan
                        mengatur booking fee; pembayarannya masuk ke SiTOKO dan tidak dapat dikembalikan.
                      </p>
                      {!isAuthenticated ? (
                        <button
                          type="button"
                          className="listing-buy-now-button"
                          onClick={() => navigate(`/auth?redirect=${encodeURIComponent(location.pathname)}`)}
                        >
                          Login untuk mengajukan survey
                        </button>
                      ) : propertySurveyState?.listingId !== listing.id ? (
                        <p role="status">Memuat status survey...</p>
                      ) : propertySurveyState.error ? (
                        <p className="property-survey-error" role="alert">{propertySurveyState.error}</p>
                      ) : currentPropertySurvey ? (
                        <div className="property-survey-status">
                          <strong>Status: {({
                            requested: 'Menunggu konfirmasi jadwal seller',
                            reschedule_proposed: 'Seller mengajukan jadwal baru',
                            scheduled: 'Jadwal survey dikonfirmasi',
                            survey_completed: 'Survey selesai',
                            booking_payment_pending: 'Menunggu pembayaran booking fee',
                            booked: 'Properti dibooking',
                            final_payment_pending: 'Menunggu pembayaran sisa di SiTOKO',
                            external_payment_reported: 'Menunggu konfirmasi pembayaran seller',
                            rejected: 'Permintaan survey ditolak',
                            released: 'Reservasi dilepas seller',
                            sold: 'Properti terjual',
                          })[currentPropertySurvey.status] || currentPropertySurvey.status}</strong>
                          {(currentPropertySurvey.scheduled_at || currentPropertySurvey.proposed_at) && (
                            <span>
                              Jadwal: {new Date(currentPropertySurvey.scheduled_at || currentPropertySurvey.proposed_at)
                                .toLocaleString('id-ID')}
                            </span>
                          )}
                          {currentPropertySurvey.status === 'reschedule_proposed' && (
                            <button
                              type="button"
                              onClick={confirmSurveySchedule}
                              disabled={Boolean(surveyAction)}
                            >
                              <CalendarDays size={16} /> Konfirmasi jadwal baru
                            </button>
                          )}
                          {currentPropertySurvey.status === 'survey_completed' && (
                            <>
                              <span>Booking fee: {formatPrice(currentPropertySurvey.booking_fee_amount)}</span>
                              <button
                                type="button"
                                className="listing-buy-now-button"
                                onClick={() => navigate(`/cart?buy=${encodeURIComponent(slug)}&checkout=property_booking_fee&survey=${currentPropertySurvey.id}`)}
                              >
                                <CreditCard size={17} /> Bayar booking fee
                              </button>
                            </>
                          )}
                          {currentPropertySurvey.status === 'booking_payment_pending'
                            && currentPropertySurvey.booking_order?.id && (
                              <Link to={`/payment/${currentPropertySurvey.booking_order.id}`} className="property-survey-link">
                                Lanjutkan pembayaran booking fee
                              </Link>
                          )}
                          {currentPropertySurvey.status === 'booked' && (
                            <>
                              <span>
                                Reservasi berlangsung sampai seller melepasnya. Booking fee tidak refundable.
                                Sisa harga: {formatPrice(Number(listing.price) - Number(currentPropertySurvey.booking_fee_amount))}.
                              </span>
                              <button
                                type="button"
                                className="listing-buy-now-button"
                                onClick={() => navigate(`/cart?buy=${encodeURIComponent(slug)}&checkout=property_purchase&survey=${currentPropertySurvey.id}`)}
                              >
                                <CreditCard size={17} /> Bayar sisa melalui SiTOKO
                              </button>
                              <form className="property-external-payment-form" onSubmit={reportExternalPayment}>
                                <label>
                                  Referensi pembayaran ke seller
                                  <input
                                    value={externalPaymentReference}
                                    onChange={(event) => setExternalPaymentReference(event.target.value)}
                                    minLength={4}
                                    maxLength={150}
                                    required
                                  />
                                </label>
                                <button type="submit" disabled={Boolean(surveyAction)}>
                                  Laporkan pembayaran di luar SiTOKO
                                </button>
                              </form>
                            </>
                          )}
                          {currentPropertySurvey.status === 'final_payment_pending'
                            && currentPropertySurvey.final_order?.id && (
                              <Link to={`/payment/${currentPropertySurvey.final_order.id}`} className="property-survey-link">
                                Lanjutkan pembayaran sisa
                              </Link>
                          )}
                          {currentPropertySurvey.status === 'external_payment_reported' && (
                            <span>
                              Referensi {currentPropertySurvey.external_payment_reference || '-'} · seller sedang memeriksa pembayaran.
                            </span>
                          )}
                        </div>
                      ) : (
                        <form className="property-survey-request-form" onSubmit={createPropertySurvey}>
                          <label>
                            Waktu survey yang diajukan
                            <input
                              type="datetime-local"
                              required
                              min={localDateTimeValue(new Date())}
                              value={surveySchedule}
                              onChange={(event) => setSurveySchedule(event.target.value)}
                            />
                          </label>
                          <label>
                            Catatan untuk seller (opsional)
                            <textarea
                              rows={2}
                              maxLength={1000}
                              value={surveyNote}
                              onChange={(event) => setSurveyNote(event.target.value)}
                            />
                          </label>
                          <button type="submit" disabled={surveyAction === 'create'}>
                            {surveyAction === 'create' ? 'Mengirim...' : 'Ajukan survey gratis'}
                          </button>
                        </form>
                      )}
                    </section>
                  )}
                </div>
              </section>

              <section className="shop-detail-panel">
                <div className="shop-detail-heading">
                  <span className="shop-detail-icon"><Store size={22} /></span>
                  <div>
                    <span className="section-kicker">INFORMASI TOKO</span>
                    <h2>{shop.name}</h2>
                  </div>
                </div>
                {shop.description && <p className="shop-detail-description">{shop.description}</p>}
                <div className="shop-detail-contact">
                  {address && (
                    <p><MapPin size={17} /><span>{address}</span></p>
                  )}
                  <p>
                    <MessageSquareText size={17} />
                    <span>{shop.public_contact || 'Toko belum mencantumkan kontak publik.'}</span>
                  </p>
                </div>
              </section>

              <section className="shop-reviews-section">
                <div className="detail-section-heading">
                  <div>
                    <span className="section-kicker">PENGALAMAN PEMBELI</span>
                    <h2>Rating dan komentar toko</h2>
                  </div>
                  <div className="shop-rating-summary">
                    <RatingStars rating={Number(response.shop_rating?.average ?? 0)} />
                    <strong>{Number(response.shop_rating?.average ?? 0).toFixed(1)}</strong>
                    <span>{response.shop_rating?.count ?? 0} rating</span>
                  </div>
                </div>

                {reviews.length ? (
                  <div className="shop-review-list">
                    {reviews.map((review) => (
                      <article className="shop-review-card" key={review.id}>
                        <div className="shop-review-header">
                          <strong>{review.reviewer?.name || 'Pembeli SiTOKO - Serba Ada'}</strong>
                          <RatingStars rating={review.rating} />
                        </div>
                        {review.comment && <p>{review.comment}</p>}
                        <small>{new Date(review.created_at).toLocaleDateString('id-ID')}</small>
                      </article>
                    ))}
                  </div>
                ) : (
                  <p className="shop-review-empty">Belum ada komentar atau rating untuk toko ini.</p>
                )}

                <div className="shop-review-form-wrap">
                  <h3>Beri rating toko</h3>
                  {!isAuthenticated ? (
                    <p><Link to={`/auth?redirect=${encodeURIComponent(location.pathname)}`}>Masuk</Link> dan selesaikan pesanan dari toko ini untuk memberi rating.</p>
                  ) : eligibilityLoading ? (
                    <p>Memeriksa kelayakan rating...</p>
                  ) : currentEligibility?.data.error ? (
                    <p role="alert">{currentEligibility.data.error}</p>
                  ) : currentEligibility?.data.can_review ? (
                    <form className="shop-review-form" onSubmit={handleReviewSubmit}>
                      <label>
                        Rating
                        <select value={rating} onChange={(event) => setRating(event.target.value)}>
                          <option value="5">5 - Sangat puas</option>
                          <option value="4">4 - Puas</option>
                          <option value="3">3 - Cukup</option>
                          <option value="2">2 - Kurang puas</option>
                          <option value="1">1 - Tidak puas</option>
                        </select>
                      </label>
                      <label>
                        Komentar (opsional)
                        <textarea
                          value={comment}
                          onChange={(event) => setComment(event.target.value)}
                          maxLength={2000}
                          rows={3}
                        />
                      </label>
                      {reviewError && <p className="review-error" role="alert">{reviewError}</p>}
                      <button type="submit" disabled={submittingReview}>
                        {submittingReview ? 'Mengirim...' : 'Kirim rating'}
                      </button>
                    </form>
                  ) : currentEligibility?.data.already_reviewed ? (
                    <p>Kamu sudah memberi rating untuk toko ini.</p>
                  ) : (
                    <p>Rating dapat diberikan setelah pesanan dari toko ini selesai.</p>
                  )}
                </div>
              </section>

              {recommendations.same_shop.length > 0 && (
                <section className="detail-recommendations">
                  <div className="detail-section-heading">
                    <div>
                      <span className="section-kicker">LEBIH DARI TOKO INI</span>
                      <h2>{listing.type === 'service' ? 'Layanan serupa dari toko ini' : 'Produk serupa dari toko ini'}</h2>
                    </div>
                  </div>
                  <div className="product-grid">
                    {recommendations.same_shop.map((item) => (
                      <ListingCard listing={mapListing(item)} key={item.id} />
                    ))}
                  </div>
                </section>
              )}

              {recommendations.other_shops.length > 0 && (
                <section className="detail-recommendations">
                  <div className="detail-section-heading">
                    <div>
                      <span className="section-kicker">PILIHAN TOKO LAIN</span>
                      <h2>{listing.type === 'service' ? 'Layanan serupa dari toko lain' : 'Produk serupa dari toko lain'}</h2>
                    </div>
                  </div>
                  <div className="product-grid">
                    {recommendations.other_shops.map((item) => (
                      <ListingCard listing={mapListing(item)} key={item.id} />
                    ))}
                  </div>
                </section>
              )}
            </>
          )}
        </div>
      </main>
      <MarketplaceFooter />
    </div>
  )
}

export default ListingDetailPage
