import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import {
  ArrowLeft, CheckCircle2, Clock, Copy, CreditCard, Landmark,
  QrCode, ShieldCheck, Smartphone, Store, Upload, RefreshCw,
  AlertCircle,
} from 'lucide-react'
import api from '../lib/api'
import './PaymentPage.css'

function formatPrice(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

function PaymentPage() {
  const { orderId } = useParams()
  const [order, setOrder] = useState(null)
  const [instructions, setInstructions] = useState(null)
  const [file, setFile] = useState(null)
  const [loading, setLoading] = useState(true)
  const [uploading, setUploading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const fetchData = useCallback(() => Promise.allSettled([
    api.get(`/orders/${orderId}`),
    api.get('/payment/manual-transfer/instructions'),
  ]), [orderId])

  const applyData = useCallback((orderResult, instructionResult) => {
    if (orderResult.status === 'fulfilled') {
      setOrder(orderResult.value.data.order)
    } else {
      setError(orderResult.reason.response?.data?.message || 'Pesanan gagal dimuat.')
    }

    if (instructionResult.status === 'fulfilled') {
      setInstructions(instructionResult.value.data)
    } else {
      setInstructions({ configured: false, account: null })
    }
  }, [])

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')
    const [orderResult, instructionResult] = await fetchData()
    applyData(orderResult, instructionResult)
    setLoading(false)
  }, [fetchData, applyData])

  useEffect(() => {
    let active = true

    const loadInitialData = async () => {
      const [orderResult, instructionResult] = await fetchData()
      if (!active) return
      applyData(orderResult, instructionResult)
      setLoading(false)
    }

    loadInitialData()

    return () => {
      active = false
    }
  }, [fetchData, applyData])

  const payment = useMemo(() => (
    [...(order?.payments || [])].reverse()
      .find((item) => item.provider === 'manual_transfer')
  ), [order])

  const proofs = payment?.transfer_proofs || []
  const pendingProof = proofs.some((proof) => proof.status === 'pending')
  const expired = payment?.expired_at && new Date(payment.expired_at) <= new Date()
  const canUpload = order?.status === 'pending'
    && order?.payment_status === 'pending'
    && payment?.status === 'pending'
    && !pendingProof
    && !expired

  const uploadProof = async (event) => {
    event.preventDefault()
    if (!file) {
      setError('Pilih file bukti transfer terlebih dahulu.')
      return
    }

    setUploading(true)
    setError('')
    setNotice('')

    try {
      const formData = new FormData()
      formData.append('proof', file)

      const { data } = await api.post(
        `/orders/${orderId}/manual-transfer-proof`,
        formData,
      )

      setNotice(data.message || 'Bukti transfer berhasil dikirim.')
      setFile(null)
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Bukti transfer gagal dikirim.')
    } finally {
      setUploading(false)
    }
  }

  const copyAccount = async (value) => {
    try {
      await navigator.clipboard.writeText(value)
      setNotice('Nomor rekening berhasil disalin.')
      setError('')
    } catch {
      setError('Gagal menyalin nomor rekening. Silakan salin secara manual.')
    }
  }

  if (loading) {
    return <main className="payment-page"><div className="payment-loading">Memuat detail pembayaran...</div></main>
  }

  if (!order) {
    return (
      <main className="payment-page">
        <div className="payment-state">
          <AlertCircle size={30} />
          <h2>Pesanan tidak ditemukan</h2>
          <p>{error || 'Periksa kembali pesananmu.'}</p>
          <Link to="/orders" className="payment-primary-link">Lihat pesanan</Link>
        </div>
      </main>
    )
  }

  const account = instructions?.account

  return (
    <main className="payment-page">
      <div className="payment-page-shell">
        <header className="payment-page-header">
          <Link to="/orders"><ArrowLeft size={17} /> Pesanan saya</Link>
          <div><ShieldCheck size={20} /> SiTOKO <span>PEMBAYARAN AMAN</span></div>
        </header>

        <section className="payment-page-title">
          <span className="payment-eyebrow">PEMBAYARAN PESANAN</span>
          <h1>Selesaikan pembayaranmu</h1>
          <p>Transfer ke rekening resmi SiTOKO, lalu unggah bukti pembayaran untuk diverifikasi admin.</p>
        </section>

        {notice && <div className="payment-alert success"><CheckCircle2 size={18} /> {notice}</div>}
        {error && <div className="payment-alert error"><AlertCircle size={18} /> {error}</div>}

        <section className="payment-order-summary">
          <div>
            <span>Nomor pesanan</span>
            <strong>{order.order_number}</strong>
          </div>
          <div>
            <span>Total pembayaran</span>
            <strong className="payment-total">{formatPrice(payment?.amount ?? order.grand_total)}</strong>
          </div>
          <div>
            <span>Status pembayaran</span>
            <strong className={`payment-status ${order.payment_status}`}>
              {order.payment_status === 'paid' ? 'Lunas' : pendingProof ? 'Menunggu verifikasi' : 'Belum dibayar'}
            </strong>
          </div>
        </section>

        <section className="payment-method-section">
          <div className="payment-section-title">
            <div>
              <span className="payment-eyebrow">METODE PEMBAYARAN</span>
              <h2>Pilih metode pembayaran</h2>
            </div>
            <span className="payment-live-tag"><span /> Tersedia sekarang</span>
          </div>

          <div className="payment-method-grid">
            <div className="payment-method-card active">
              <div className="payment-method-icon"><Landmark size={23} /></div>
              <div>
                <strong>Transfer Bank Manual</strong>
                <p>Transfer langsung ke rekening resmi SiTOKO</p>
              </div>
              <CheckCircle2 size={20} className="payment-method-check" />
              <span className="payment-method-label">AKTIF</span>
            </div>

            <div className="payment-method-card coming">
              <div className="payment-method-icon"><QrCode size={23} /></div>
              <div><strong>QRIS</strong><p>Pembayaran melalui pemindaian kode QR</p></div>
              <span className="coming-overlay">SEGERA HADIR</span>
            </div>
            <div className="payment-method-card coming">
              <div className="payment-method-icon"><Smartphone size={23} /></div>
              <div><strong>E-Wallet</strong><p>Dompet digital pilihanmu</p></div>
              <span className="coming-overlay">SEGERA HADIR</span>
            </div>
            <div className="payment-method-card coming">
              <div className="payment-method-icon"><CreditCard size={23} /></div>
              <div><strong>Kartu Kredit / Debit</strong><p>Pembayaran kartu secara online</p></div>
              <span className="coming-overlay">SEGERA HADIR</span>
            </div>
            <div className="payment-method-card coming">
              <div className="payment-method-icon"><Store size={23} /></div>
              <div><strong>Virtual Account / Retail</strong><p>Metode pembayaran otomatis</p></div>
              <span className="coming-overlay">SEGERA HADIR</span>
            </div>
          </div>
        </section>

        <section className="payment-transfer-layout">
          <div className="payment-bank-card">
            <span className="payment-eyebrow">REKENING RESMI SITOKO</span>
            <h2>Transfer sesuai jumlah pembayaran</h2>
            {instructions?.configured && account ? (
              <>
                <div className="payment-bank-detail">
                  <span>Nama bank</span>
                  <strong>{account.bank_name}</strong>
                </div>
                <div className="payment-account-number">
                  <div><span>Nomor rekening</span><strong>{account.account_number}</strong></div>
                  <button type="button" onClick={() => copyAccount(account.account_number)} aria-label="Salin nomor rekening">
                    <Copy size={17} /> Salin
                  </button>
                </div>
                <div className="payment-bank-detail">
                  <span>Atas nama</span>
                  <strong>{account.account_holder}</strong>
                </div>
                <div className="payment-bank-amount">
                  <span>Jumlah yang harus ditransfer</span>
                  <strong>{formatPrice(payment?.amount ?? order.grand_total)}</strong>
                </div>
                <p className="payment-bank-note">
                  Pastikan nama penerima dan jumlah transfer sudah benar sebelum mengirim pembayaran.
                </p>
              </>
            ) : (
              <div className="payment-unconfigured">
                <AlertCircle size={21} />
                <p>Rekening transfer SiTOKO belum dikonfigurasi. Silakan hubungi admin sebelum melakukan pembayaran.</p>
              </div>
            )}
          </div>

          <div className="payment-proof-card">
            <span className="payment-eyebrow">KONFIRMASI PEMBAYARAN</span>
            <h2>Unggah bukti transfer</h2>

            {order.payment_status === 'paid' ? (
              <div className="payment-proof-state success">
                <CheckCircle2 size={25} />
                <strong>Pembayaran telah dikonfirmasi</strong>
                <p>Terima kasih. Pembayaran pesanan ini sudah diterima SiTOKO.</p>
              </div>
            ) : pendingProof ? (
              <div className="payment-proof-state">
                <Clock size={25} />
                <strong>Bukti sedang diperiksa admin</strong>
                <p>Bukti transfer sudah diterima. Kamu dapat melihat statusnya di bawah.</p>
              </div>
            ) : canUpload && instructions?.configured ? (
              <form onSubmit={uploadProof} className="payment-upload-form">
                <label className="payment-file-picker">
                  <Upload size={23} />
                  <strong>{file ? file.name : 'Pilih bukti transfer'}</strong>
                  <span>JPG, PNG, WebP, atau PDF · Maksimal 4 MB</span>
                  <input
                    type="file"
                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                    onChange={(event) => setFile(event.target.files?.[0] || null)}
                  />
                </label>
                <button className="payment-submit-button" type="submit" disabled={!file || uploading}>
                  {uploading ? 'Mengirim bukti...' : 'Kirim bukti transfer'}
                  <Upload size={17} />
                </button>
                <p className="payment-review-note">Pesanan baru dianggap lunas setelah admin memverifikasi dan menyetujui bukti transfer.</p>
              </form>
            ) : (
              <div className="payment-proof-state">
                <AlertCircle size={25} />
                <strong>{expired ? 'Batas waktu pembayaran berakhir' : 'Unggah bukti belum tersedia'}</strong>
                <p>{expired ? 'Hubungi admin untuk bantuan pembayaran.' : 'Status pesanan tidak menerima unggahan bukti baru.'}</p>
              </div>
            )}

            {proofs.length > 0 && (
              <div className="payment-proof-history">
                <strong>Riwayat bukti transfer</strong>
                {proofs.map((proof) => (
                  <div className="payment-proof-row" key={proof.id}>
                    <span>
                      {proof.status === 'approved' ? 'Disetujui' : proof.status === 'rejected' ? 'Ditolak' : 'Menunggu pemeriksaan'}
                    </span>
                    <span className={`proof-status ${proof.status}`}>{proof.status}</span>
                    {proof.rejection_reason && <p>Alasan penolakan: {proof.rejection_reason}</p>}
                  </div>
                ))}
              </div>
            )}
          </div>
        </section>

        <footer className="payment-page-footer">
          <ShieldCheck size={17} />
          Bukti transfer hanya dapat dilihat oleh admin SiTOKO dan tidak otomatis mengonfirmasi pembayaran.
          <button type="button" onClick={loadData}><RefreshCw size={15} /> Perbarui status</button>
        </footer>
      </div>
    </main>
  )
}

export default PaymentPage
