import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  ArrowDownToLine, ArrowLeft, ArrowRight, Ban, Box, CheckCircle2, Clock3, CreditCard,
  Eye, LoaderCircle, PackageCheck, PackageOpen, RefreshCw, ShoppingBag, Truck, XCircle,
  Star,
} from 'lucide-react'
import api from '../lib/api'
import ServiceDeliverablePreview from '../components/ServiceDeliverablePreview.jsx'
import { getOrderStatus, orderStatusLabels } from '../lib/orderStatus'
import './OrdersPage.css'

const tabs = [
  { id: 'all', label: 'Semua', icon: ShoppingBag },
  { id: 'awaiting_payment', label: 'Menunggu pembayaran', icon: Clock3 },
  { id: 'processing', label: 'Diproses', icon: Box },
  { id: 'shipped', label: 'Dikirim', icon: Truck },
  { id: 'completed', label: 'Selesai', icon: CheckCircle2 },
  { id: 'cancelled', label: 'Dibatalkan', icon: XCircle },
]

const statusClassNames = {
  awaiting_payment: 'orders-status-waiting',
  processing: 'orders-status-processing',
  shipped: 'orders-status-shipped',
  completed: 'orders-status-completed',
  cancelled: 'orders-status-cancelled',
}

function requestOrders(page) {
  return api.get('/orders', { params: { page } }).then(({ data }) => data)
}

function formatPrice(amount) {
  return `Rp${Number(amount || 0).toLocaleString('id-ID')}`
}

function getPaidAmount(order) {
  return (order.payments || [])
    .filter((payment) => payment.status === 'paid')
    .reduce((total, payment) => total + Number(payment.amount || 0), 0)
}

function getRemainingAmount(order) {
  return Math.max(Number(order.grand_total || 0) - getPaidAmount(order), 0)
}

function formatDate(value) {
  if (!value) return 'Tanggal tidak tersedia'
  return new Date(value).toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

function getPaymentActions(order) {
  const canCancel = order.can_cancel === true
  const expiration = order.payment_expires_at ? Date.parse(order.payment_expires_at) : NaN
  const expired = Number.isFinite(expiration) && expiration <= Date.now()
  return { canCancel, expired }
}

function getTrackingWebsite(sellerOrder) {
  const value = sellerOrder.shipping_details?.carrier_website
  if (typeof value !== 'string' || !value) return null

  try {
    const url = new URL(value)
    return url.protocol === 'https:' ? url.toString() : null
  } catch {
    return null
  }
}

export default function OrdersPage() {
  const [orders, setOrders] = useState([])
  const [activeTab, setActiveTab] = useState('all')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [actionError, setActionError] = useState('')
  const [actionMessage, setActionMessage] = useState('')
  const [cancellingOrderId, setCancellingOrderId] = useState(null)
  const [confirmingSellerOrderId, setConfirmingSellerOrderId] = useState(null)
  const [downloadingDeliverableId, setDownloadingDeliverableId] = useState(null)
  const [previewDeliverable, setPreviewDeliverable] = useState(null)
  const [ratings, setRatings] = useState({})
  const [comments, setComments] = useState({})
  const [submittingReviewId, setSubmittingReviewId] = useState(null)
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })

  const loadOrders = useCallback(() => {
    setLoading(true)
    setError('')
    requestOrders(page)
      .then((data) => {
        setOrders(data.data || [])
        setPagination({
          current_page: data.current_page || page,
          last_page: data.last_page || 1,
          per_page: data.per_page || 20,
          total: data.total || 0,
        })
      })
      .catch((requestError) => {
        console.error('Pesanan pengguna:', requestError)
        setError('Pesanan gagal dimuat. Periksa koneksi lalu coba lagi.')
      })
      .finally(() => setLoading(false))
  }, [page])

  useEffect(() => {
    let active = true
    requestOrders(page)
      .then((result) => {
        if (active) {
          setOrders(result.data || [])
          setPagination({
            current_page: result.current_page || page,
            last_page: result.last_page || 1,
            per_page: result.per_page || 20,
            total: result.total || 0,
          })
        }
      })
      .catch((requestError) => {
        console.error('Pesanan pengguna:', requestError)
        if (active) setError('Pesanan gagal dimuat. Periksa koneksi lalu coba lagi.')
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [page])

  const ordersWithStatus = useMemo(() => (
    orders.map((order) => ({ ...order, displayStatus: getOrderStatus(order) }))
  ), [orders])

  const counts = useMemo(() => {
    const result = Object.fromEntries(tabs.map(({ id }) => [id, 0]))
    result.all = ordersWithStatus.length
    ordersWithStatus.forEach(({ displayStatus }) => {
      result[displayStatus] += 1
    })
    return result
  }, [ordersWithStatus])

  const visibleOrders = activeTab === 'all'
    ? ordersWithStatus
    : ordersWithStatus.filter(({ displayStatus }) => displayStatus === activeTab)

  const cancelOrder = async (order) => {
    if (!window.confirm('Batalkan pesanan ini? Stok akan dikembalikan ke toko.')) return

    setCancellingOrderId(order.id)
    setActionError('')
    setActionMessage('')

    try {
      const { data } = await api.post(`/orders/${order.id}/cancel`)
      setActionMessage(data.message || 'Pesanan berhasil dibatalkan.')
      loadOrders()
    } catch (requestError) {
      console.error('Pembatalan pesanan:', requestError)
      setActionError(
        requestError.response?.data?.message
        || 'Pesanan gagal dibatalkan. Periksa koneksi lalu coba lagi.'
      )
      if (requestError.response?.status === 409) loadOrders()
    } finally {
      setCancellingOrderId(null)
    }
  }

  const confirmBuyerReceipt = async (order, sellerOrder) => {
    setConfirmingSellerOrderId(sellerOrder.id)
    setActionError('')
    setActionMessage('')
    try {
      const { data } = await api.post(
        `/orders/${order.id}/seller-orders/${sellerOrder.id}/confirm-receipt`
      )
      setActionMessage(
        data.message || 'Pesanan dikonfirmasi diterima. Menunggu ACC seller agar saldo dapat dicairkan.'
      )
      loadOrders()
    } catch (requestError) {
      setActionError(
        requestError.response?.data?.message || 'Konfirmasi pesanan diterima gagal diproses.'
      )
    } finally {
      setConfirmingSellerOrderId(null)
    }
  }

  const downloadDeliverable = async (deliverable) => {
    setDownloadingDeliverableId(deliverable.id)
    setActionError('')
    try {
      const { data } = await api.get(
        `/service-deliverables/${deliverable.id}/download`,
        { responseType: 'blob' },
      )
      const url = URL.createObjectURL(data)
      const link = document.createElement('a')
      link.href = url
      link.download = deliverable.original_filename
      document.body.append(link)
      link.click()
      link.remove()
      URL.revokeObjectURL(url)
    } catch (requestError) {
      setActionError(requestError.response?.data?.message || 'File hasil layanan gagal diunduh.')
    } finally {
      setDownloadingDeliverableId(null)
    }
  }

  const submitReview = async (sellerOrder) => {
    setSubmittingReviewId(sellerOrder.id)
    setActionError('')
    setActionMessage('')
    try {
      const { data } = await api.post(
        `/catalog/shops/${sellerOrder.shop_id}/reviews`,
        {
          seller_order_id: sellerOrder.id,
          rating: Number(ratings[sellerOrder.id] || 5),
          comment: comments[sellerOrder.id]?.trim() || null,
        },
      )
      setActionMessage(data.message || 'Rating dan komentar berhasil dikirim.')
      loadOrders()
    } catch (requestError) {
      setActionError(requestError.response?.data?.message || 'Rating pesanan gagal dikirim.')
    } finally {
      setSubmittingReviewId(null)
    }
  }

  return (
    <main className="orders-page">
      <div className="orders-container">
        <Link to="/profile" className="orders-back-link">
          <ArrowLeft size={16} /> Kembali ke profil
        </Link>

        <section className="orders-hero">
          <div>
            <span className="orders-kicker">RUANG BELANJAMU</span>
            <h1>Pesanan Saya</h1>
            <p>Pantau setiap pesanan dan lihat perkembangannya dengan mudah.</p>
          </div>
          <div className="orders-hero-art" aria-hidden="true">
            <PackageCheck size={52} />
          </div>
          <div className="orders-summary">
            <span>Total pesanan</span>
            <strong>{pagination.total}</strong>
            <small>transaksi di SiTOKO - Serba Ada</small>
          </div>
        </section>

        <section className="orders-panel" aria-label="Daftar pesanan">
          <div className="orders-tabs" role="tablist" aria-label="Filter status pesanan">
            {tabs.map(({ id, label, icon: Icon }) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={activeTab === id}
                className={`orders-tab ${activeTab === id ? 'is-active' : ''}`}
                onClick={() => setActiveTab(id)}
              >
                <Icon size={16} />
                <span>{label}</span>
                <b>{counts[id]}</b>
              </button>
            ))}
          </div>

          {actionError && <p className="orders-action-feedback is-error" role="alert">{actionError}</p>}
          {actionMessage && <p className="orders-action-feedback" role="status">{actionMessage}</p>}

          {loading ? (
            <div className="orders-state">
              <LoaderCircle className="orders-spinner" size={30} />
              <strong>Memuat pesanan...</strong>
              <span>Sebentar ya, kami siapkan riwayat belanjamu.</span>
            </div>
          ) : error ? (
            <div className="orders-state">
              <span className="orders-state-icon is-error"><RefreshCw size={24} /></span>
              <strong>Pesanan belum bisa ditampilkan</strong>
              <span>{error}</span>
              <button type="button" className="orders-retry" onClick={loadOrders}>
                <RefreshCw size={15} /> Coba lagi
              </button>
            </div>
          ) : visibleOrders.length === 0 ? (
            <div className="orders-state">
              <span className="orders-state-icon"><PackageOpen size={25} /></span>
              <strong>
                {activeTab === 'all'
                  ? 'Belum ada pesanan'
                  : `Belum ada pesanan ${orderStatusLabels[activeTab].toLowerCase()}`}
              </strong>
              <span>Pesananmu akan terlihat di sini setelah kamu berbelanja.</span>
              <Link to="/products" className="orders-shop-link">
                Jelajahi produk <ArrowRight size={15} />
              </Link>
            </div>
          ) : (
            <div className="orders-list">
              {visibleOrders.map((order) => (
                <article className="order-card" key={order.id}>
                  <header className="order-card-header">
                    <div className="order-card-meta">
                      <span className="order-shop-icon"><ShoppingBag size={17} /></span>
                      <div>
                        <strong>Pesanan {order.order_number}</strong>
                        <span>{formatDate(order.created_at)}</span>
                        {order.order_type === 'property_booking_fee' && <small>Booking fee properti · Tidak refundable</small>}
                        {order.order_type === 'property_purchase' && <small>Pelunasan sisa harga properti</small>}
                        {order.order_type === 'property_external_payment' && <small>Pembayaran di luar SiTOKO</small>}
                      </div>
                    </div>
                    <span className={`orders-status ${statusClassNames[order.displayStatus]}`}>
                      {order.order_type === 'property_external_payment' && order.status === 'pending'
                        ? 'Menunggu konfirmasi seller'
                        : orderStatusLabels[order.displayStatus]}
                    </span>
                  </header>

                  {(order.seller_orders || []).map((sellerOrder) => (
                    <section className="order-seller-group" key={sellerOrder.id}>
                      <div className="order-seller-name">
                        <span>{sellerOrder.shop?.name || sellerOrder.shop_name || 'Toko SiTOKO - Serba Ada'}</span>
                        <small>
                          {sellerOrder.seller_order_number}
                          {' · '}
                          {sellerOrder.status === 'completed'
                            ? sellerOrder.seller_accepted_at
                              ? 'Selesai · Di-ACC seller'
                              : 'Selesai'
                            : sellerOrder.status === 'shipped'
                              ? sellerOrder.buyer_received_at
                                ? 'Diterima pembeli · Menunggu ACC seller'
                                : 'Dikirim'
                              : orderStatusLabels[sellerOrder.status] || sellerOrder.status}
                        </small>
                      </div>
                      {(sellerOrder.shipments || []).map((shipment) => (
                        <div className="order-shipment-info" key={shipment.id}>
                          <span><Truck size={15} /> {shipment.carrier || 'Kurir'}{shipment.shipping_service ? ` · ${shipment.shipping_service}` : ''}</span>
                          <strong>Nomor resi: {shipment.tracking_number || 'Belum tersedia'}</strong>
                          {getTrackingWebsite(sellerOrder) && shipment.tracking_number && (
                            <a href={getTrackingWebsite(sellerOrder)} target="_blank" rel="noreferrer">
                              Lacak manual di website kurir
                            </a>
                          )}
                        </div>
                      ))}
                      {(sellerOrder.items || []).map((item) => (
                        <div key={item.id}>
                          <div className="order-item">
                            <span className="order-item-icon">
                              {item.listing_type === 'service' ? <PackageCheck size={18} /> : <Box size={18} />}
                            </span>
                            <div className="order-item-copy">
                              <strong>{item.listing_title}</strong>
                              <span>{item.quantity} barang · {formatPrice(item.unit_price)}</span>
                            </div>
                            <strong className="order-item-subtotal">{formatPrice(item.subtotal)}</strong>
                          </div>
                          {item.service_order && (
                            <div className="order-service-delivery">
                              <span>
                                DP {Number(item.service_order.dp_percentage)}%:
                                {' '}{item.service_order.milestones?.find((milestone) => milestone.milestone_type === 'dp')?.payment_status === 'paid' ? 'dibayar' : 'menunggu'}
                                {' · '}Pelunasan: {item.service_order.milestones?.find((milestone) => milestone.milestone_type === 'final')?.payment_status === 'paid' ? 'lunas' : formatPrice(item.service_order.remaining_amount)}
                              </span>
                              {item.service_order.status === 'in_progress' && (
                                <span>
                                  Toko sedang mengerjakan pesanan. Sisa layanan dibayar setelah hasil diunggah, sebelum file dapat diunduh.
                                </span>
                              )}
                              {item.service_order.status === 'delivered' && (
                                <span>
                                  Hasil sudah diunggah. Lunasi {formatPrice(item.service_order.remaining_amount)} untuk membuka unduhan file.
                                </span>
                              )}
                              {item.service_order.deliverables?.map((deliverable) => (
                                deliverable.status === 'released' ? (
                                  <button
                                    type="button"
                                    key={deliverable.id}
                                    onClick={() => downloadDeliverable(deliverable)}
                                    disabled={downloadingDeliverableId === deliverable.id}
                                  >
                                    <ArrowDownToLine size={15} />
                                    {downloadingDeliverableId === deliverable.id
                                      ? 'Mengunduh...'
                                      : `Unduh ${deliverable.original_filename}`}
                                  </button>
                                ) : (
                                  <span className="order-service-file-actions" key={deliverable.id}>
                                    {item.service_order.status === 'delivered' && (
                                      <button
                                        type="button"
                                        onClick={() => setPreviewDeliverable(deliverable)}
                                      >
                                        <Eye size={15} /> Pratinjau {deliverable.original_filename}
                                      </button>
                                    )}
                                    <small>Unduhan terkunci sampai pelunasan dikonfirmasi.</small>
                                  </span>
                                )
                              ))}
                              {item.service_order.status === 'delivered'
                                && item.service_order.milestones?.some((milestone) => (
                                  milestone.milestone_type === 'final' && milestone.payment_status !== 'paid'
                                ))
                                && (
                                  <Link to={`/payment/${order.id}`} className="order-service-pay-link">
                                    <CreditCard size={14} /> Bayar sisa layanan
                                  </Link>
                                )}
                            </div>
                          )}
                        </div>
                      ))}
                      {(() => {
                        const hasService = (sellerOrder.items || []).some((item) => item.listing_type === 'service')
                        const hasProduct = (sellerOrder.items || []).some((item) => item.listing_type === 'product')
                        const serviceReadyForReceipt = hasService
                          && !hasProduct
                          && ['paid', 'partially_paid'].includes(order.payment_status)
                          && (
                            sellerOrder.status === 'completed'
                            || (sellerOrder.items || []).every((item) => (
                              !item.service_order
                              || ['delivered', 'completed'].includes(item.service_order.status)
                            ))
                          )
                        const canConfirmReceipt = !sellerOrder.buyer_received_at && (
                          (hasProduct && sellerOrder.status === 'shipped')
                          || serviceReadyForReceipt
                        )

                        return (
                          <>
                            {canConfirmReceipt && (
                              <div className="order-confirm-receipt-box">
                                <span>
                                  {hasProduct
                                    ? 'Barang sudah sampai? Konfirmasi agar penjual dapat ACC dan menyelesaikan pesanan.'
                                    : 'Hasil layanan sudah sesuai? Konfirmasi selesai agar diteruskan ke penjual dan Admin SiTOKO.'}
                                </span>
                                <button
                                  type="button"
                                  className="order-confirm-receipt-button"
                                  disabled={confirmingSellerOrderId === sellerOrder.id}
                                  onClick={() => confirmBuyerReceipt(order, sellerOrder)}
                                >
                                  <CheckCircle2 size={15} />
                                  {confirmingSellerOrderId === sellerOrder.id
                                    ? 'Mengonfirmasi...'
                                    : hasProduct
                                      ? 'Konfirmasi Pesanan Diterima'
                                      : 'Konfirmasi Layanan Selesai'}
                                </button>
                              </div>
                            )}

                            {sellerOrder.buyer_received_at && (
                              <div className="order-confirm-receipt-status" role="status">
                                <CheckCircle2 size={15} />
                                <span>
                                  Dikonfirmasi diterima pada {formatDate(sellerOrder.buyer_received_at)}
                                  {sellerOrder.seller_accepted_at || sellerOrder.status === 'completed'
                                    ? ' · Sudah di-ACC penjual & selesai.'
                                    : ' · Menunggu ACC penjual.'}
                                </span>
                              </div>
                            )}
                          </>
                        )
                      })()}

                      {sellerOrder.reviews?.length ? (
                        <div className="order-review-submitted">
                          <strong>
                            Ulasan Anda · {'★'.repeat(sellerOrder.reviews[0].rating)}
                            {'☆'.repeat(5 - sellerOrder.reviews[0].rating)}
                          </strong>
                          {sellerOrder.reviews[0].comment && <p>{sellerOrder.reviews[0].comment}</p>}
                        </div>
                      ) : sellerOrder.status === 'completed' ? (
                        <form
                          className="order-review-form"
                          onSubmit={(event) => {
                            event.preventDefault()
                            submitReview(sellerOrder)
                          }}
                        >
                          <strong>Beri rating pesanan ini</strong>
                          <div className="order-review-stars" role="group" aria-label="Pilih rating">
                            {[1, 2, 3, 4, 5].map((rating) => (
                              <button
                                type="button"
                                key={rating}
                                aria-label={`${rating} bintang`}
                                aria-pressed={Number(ratings[sellerOrder.id] || 5) === rating}
                                className={Number(ratings[sellerOrder.id] || 5) >= rating ? 'is-selected' : ''}
                                onClick={() => setRatings((current) => ({ ...current, [sellerOrder.id]: rating }))}
                              >
                                <Star size={20} fill="currentColor" />
                              </button>
                            ))}
                          </div>
                          <label>
                            Komentar (opsional)
                            <textarea
                              value={comments[sellerOrder.id] || ''}
                              maxLength={2000}
                              rows={3}
                              onChange={(event) => setComments((current) => ({
                                ...current,
                                [sellerOrder.id]: event.target.value,
                              }))}
                            />
                          </label>
                          <button type="submit" disabled={submittingReviewId === sellerOrder.id}>
                            {submittingReviewId === sellerOrder.id ? 'Mengirim...' : 'Kirim rating'}
                          </button>
                        </form>
                      ) : null}
                    </section>
                  ))}

                  <footer className="order-card-footer">
                    <span>
                      {order.order_type === 'property_external_payment'
                        ? 'Pembayaran luar SiTOKO'
                        : order.payment_status === 'paid' ? 'Pembayaran berhasil' : 'Status pembayaran'}
                      <small>
                        {order.order_type === 'property_external_payment' && order.status === 'pending'
                          ? 'Menunggu seller memverifikasi pembayaran'
                          : order.payment_status === 'paid'
                          ? 'Lunas'
                          : order.payment_status === 'partially_paid'
                            ? `Dibayar ${formatPrice(getPaidAmount(order))} · sisa ${formatPrice(getRemainingAmount(order))}`
                          : order.payment_status === 'pending'
                            ? 'Menunggu'
                            : order.payment_status === 'failed'
                              ? 'Gagal'
                              : 'Perlu diperiksa'}
                      </small>
                    </span>
                    <div>
                      <span>Total pesanan</span>
                      <strong>{formatPrice(order.grand_total)}</strong>
                    </div>
                  </footer>

                  {order.displayStatus === 'awaiting_payment'
                    && order.order_type !== 'property_external_payment' && (() => {
                    const { canCancel, expired } = getPaymentActions(order)
                    const sellerHasProgressed = (order.seller_orders || []).some(
                      (sellerOrder) => sellerOrder.status !== 'pending' || (sellerOrder.shipments && sellerOrder.shipments.length > 0)
                    )

                    if (order.payment_status !== 'pending' || order.status !== 'pending' || sellerHasProgressed) {
                      return null
                    }

                    return (
                      <div className="order-payment-actions">
                        <div className="order-payment-note" role="status">
                          {expired
                            ? 'Batas waktu pembayaran eksternal telah berakhir. Kamu tetap dapat melihat halaman pembayaran SiTOKO.'
                            : 'Buka kembali halaman pembayaran SiTOKO untuk melihat instruksi dan metode pembayaran pesanan.'}
                        </div>
                        <div className="order-payment-buttons">
                          <Link
                            to={`/payment/${order.id}`}
                            className="order-pay-button"
                          >
                            <CreditCard size={16} /> Kembali ke pembayaran
                          </Link>
                          {canCancel && (
                            <button
                              type="button"
                              className="order-cancel-button"
                              onClick={() => cancelOrder(order)}
                              disabled={cancellingOrderId === order.id}
                            >
                              {cancellingOrderId === order.id
                                ? <LoaderCircle className="orders-spinner" size={16} />
                                : <Ban size={16} />}
                              {cancellingOrderId === order.id ? 'Membatalkan...' : 'Batalkan pesanan'}
                            </button>
                          )}
                        </div>
                      </div>
                    )
                  })()}
                </article>
              ))}
            </div>
          )}

          {!loading && !error && pagination.last_page > 1 && (
            <nav className="orders-pagination" aria-label="Halaman daftar pesanan">
              <span>
                Menampilkan {(pagination.current_page - 1) * pagination.per_page + 1}–
                {Math.min(pagination.current_page * pagination.per_page, pagination.total)}
                {' '}dari {pagination.total} pesanan
              </span>
              <div>
                <button
                  type="button"
                  onClick={() => setPage((current) => Math.max(1, current - 1))}
                  disabled={pagination.current_page <= 1}
                >
                  Sebelumnya
                </button>
                <strong>{pagination.current_page} / {pagination.last_page}</strong>
                <button
                  type="button"
                  onClick={() => setPage((current) => Math.min(pagination.last_page, current + 1))}
                  disabled={pagination.current_page >= pagination.last_page}
                >
                  Berikutnya
                </button>
              </div>
            </nav>
          )}
        </section>
      </div>
      {previewDeliverable && (
        <ServiceDeliverablePreview
          deliverable={previewDeliverable}
          onClose={() => setPreviewDeliverable(null)}
        />
      )}
    </main>
  )
}
