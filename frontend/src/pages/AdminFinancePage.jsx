import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  ArrowLeft, Banknote, CheckCircle2, Clock3, LoaderCircle,
  Printer, RefreshCw, ShieldCheck, TrendingUp, Wallet,
} from 'lucide-react'
import api from '../lib/api'
import './AdminFinancePage.css'

const today = new Date().toISOString().slice(0, 10)
const initialDateRange = {
  from: new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10),
  to: today,
}

const money = (value) => new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
}).format(Number(value) || 0)

const statusNames = {
  pending: 'Menunggu persetujuan admin',
  submitting: 'Dikirim',
  awaiting_approval: 'Menunggu OTP',
  approving: 'Mengirim persetujuan',
  rejecting: 'Mengirim penolakan',
  processing: 'Diproses',
  provider_unknown: 'Perlu diperiksa',
  paid: 'Berhasil',
  failed: 'Gagal',
  rejected: 'Ditolak',
}

export default function AdminFinancePage() {
  const navigate = useNavigate()
  const [insights, setInsights] = useState(null)
  const [shops, setShops] = useState([])
  const [withdrawals, setWithdrawals] = useState([])
  const [completedOrders, setCompletedOrders] = useState([])
  const [payoutConfigured, setPayoutConfigured] = useState(false)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [otpValues, setOtpValues] = useState({})
  const [reasons, setReasons] = useState({})
  const [amounts, setAmounts] = useState({})
  const [payoutMethods, setPayoutMethods] = useState({})
  const [transferReferences, setTransferReferences] = useState({})
  const [payoutNotes, setPayoutNotes] = useState({})
  const [filters, setFilters] = useState(initialDateRange)

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const [insightResponse, payoutResponse] = await Promise.all([
        api.get('/admin/insights', { params: filters }),
        api.get('/admin/payouts'),
      ])
      setInsights(insightResponse.data)
      setShops(payoutResponse.data.shops || [])
      setWithdrawals(payoutResponse.data.withdrawals?.data || [])
      setCompletedOrders(payoutResponse.data.completed_orders || [])
      setPayoutConfigured(Boolean(payoutResponse.data.payout_configured))
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        sessionStorage.removeItem('tokoku_token')
        navigate('/auth?redirect=/admin/insights', { replace: true })
        return
      }
      setError(requestError.response?.data?.message || 'Data insight dan payout gagal dimuat.')
    } finally {
      setLoading(false)
    }
  }, [filters, navigate])

  useEffect(() => {
    let active = true
    api.get('/user')
      .then(({ data }) => {
        if (!active) return
        if ((data.user ?? data).role !== 'admin') {
          setError('Akses ditolak. Halaman ini hanya untuk administrator.')
          setLoading(false)
          return
        }
        loadData()
      })
      .catch((requestError) => {
        if (!active) return
        if (requestError.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/admin/insights', { replace: true })
        } else {
          setError(requestError.response?.data?.message || 'Hak akses admin gagal diperiksa.')
          setLoading(false)
        }
      })
    return () => { active = false }
  }, [loadData, navigate])

  const runAction = async (key, action, successMessage) => {
    setBusy(key)
    setError('')
    setNotice('')
    try {
      const { data } = await action()
      setNotice(data.message || successMessage)
      await loadData()
    } catch (requestError) {
      setError(requestError.response?.data?.message || 'Tindakan payout gagal diproses.')
    } finally {
      setBusy('')
    }
  }

  const createPayout = (shop) => {
    const amount = Number(amounts[shop.id])
    if (!Number.isInteger(amount) || amount < 1000) {
      setError('Masukkan jumlah pencairan minimal Rp1.000.')
      return
    }
    if (!window.confirm(`Buat payout ${money(amount)} untuk ${shop.name}?`)) return

    runAction(`create-${shop.id}`, () => api.post('/admin/payouts', {
      shop_id: shop.id,
      amount,
      payout_method: payoutMethods[shop.id] || 'midtrans_iris',
    }), 'Payout berhasil dibuat.')
  }

  const approvePayout = (withdrawal) => {
    const otp = otpValues[withdrawal.id] || ''
    if (!/^\d{4,10}$/.test(otp)) {
      setError('Masukkan OTP Midtrans 4 sampai 10 digit.')
      return
    }
    runAction(`approve-${withdrawal.id}`, () => api.post(
      `/admin/payouts/${withdrawal.id}/approve`,
      { otp },
    ), 'Persetujuan payout berhasil dikirim.')
  }

  const rejectPayout = (withdrawal) => {
    const reason = reasons[withdrawal.id]?.trim()
    if (!reason || reason.length < 5) {
      setError('Alasan penolakan harus berisi minimal 5 karakter.')
      return
    }
    if (!window.confirm(`Tolak payout ${withdrawal.withdrawal_number} dan kembalikan saldo?`)) return
    runAction(`reject-${withdrawal.id}`, () => api.post(
      `/admin/payouts/${withdrawal.id}/reject`,
      { reason },
    ), 'Payout ditolak dan saldo dikembalikan.')
  }

  const confirmManualPayout = (withdrawal) => {
    const reference = transferReferences[withdrawal.id]?.trim()
    if (!reference) {
      setError('Masukkan referensi transfer manual sebelum mengonfirmasi payout.')
      return
    }
    if (!window.confirm(`Konfirmasi transfer ${money(withdrawal.amount)} untuk ${withdrawal.shop?.name}?`)) return

    runAction(`manual-${withdrawal.id}`, () => api.post(
      `/admin/payouts/${withdrawal.id}/approve`,
      {
        payout_method: 'manual_transfer',
        transfer_reference: reference,
        note: payoutNotes[withdrawal.id]?.trim() || null,
      },
    ), 'Transfer manual dikonfirmasi dan saldo seller telah dicairkan.')
  }

  const formatPeriod = (period) => {
    if (!period) return 'Belum ada data'
    const [year, month] = period.split('-')
    return new Date(Number(year), Number(month) - 1).toLocaleDateString('id-ID', {
      month: 'long',
      year: 'numeric',
    })
  }

  return (
    <main className="admin-finance-page">
      <header className="admin-finance-top">
        <Link to="/"><ArrowLeft size={17} /> Kembali</Link>
        <strong><ShieldCheck size={20} /> SiTOKO - Serba Ada Admin</strong>
      </header>

      <div className="admin-finance-content">
        <div className="admin-finance-heading">
          <div>
            <span>RINGKASAN BISNIS</span>
            <h1>Insight & pembayaran seller</h1>
            <p>Pantau performa marketplace dan kelola pencairan saldo seller.</p>
          </div>
          <div className="finance-heading-actions">
            <button type="button" className="finance-print" onClick={() => window.print()}>
              <Printer size={16} /> Cetak laporan
            </button>
            <button type="button" className="finance-refresh" onClick={loadData} disabled={loading}>
              {loading ? <LoaderCircle className="spin" size={16} /> : <RefreshCw size={16} />}
              Perbarui
            </button>
          </div>
        </div>

        {error && <div className="finance-alert error" role="alert">{error}</div>}
        {notice && <div className="finance-alert success" role="status"><CheckCircle2 size={17} />{notice}</div>}

        <section className="finance-section finance-insights-section">
          <div className="finance-section-heading">
            <div>
              <h2>Insight marketplace</h2>
              <p>Ringkasan pesanan terbayar dan tren pelanggan. Produk terlaris dihitung dari pesanan selesai.</p>
              <p className="finance-report-range">Periode laporan: {filters.from} — {filters.to}</p>
            </div>
            <div className="finance-date-filters">
              <label>Dari <input type="date" value={filters.from} max={filters.to} onChange={(event) => setFilters((current) => ({ ...current, from: event.target.value }))} /></label>
              <label>Sampai <input type="date" value={filters.to} min={filters.from} onChange={(event) => setFilters((current) => ({ ...current, to: event.target.value }))} /></label>
            </div>
          </div>

          {loading && !insights ? <p className="finance-empty">Memuat insight...</p> : insights && (
            <>
              <div className="finance-stat-grid">
                <article><span><Banknote size={17} /> Penjualan terbayar</span><strong>{money(insights.overview?.paid_sales_total)}</strong></article>
                <article><span><CheckCircle2 size={17} /> Pesanan terbayar</span><strong>{insights.overview?.paid_order_count || 0}</strong></article>
                <article><span><TrendingUp size={17} /> Pembeli unik</span><strong>{insights.overview?.unique_customers || 0}</strong></article>
                <article><span><TrendingUp size={17} /> Akun baru</span><strong>{insights.overview?.new_accounts || 0}</strong></article>
                <article><span><Wallet size={17} /> Saldo seller tersedia</span><strong>{money(insights.wallets.available_balance)}</strong></article>
                <article><span><Clock3 size={17} /> Saldo tertahan</span><strong>{money(insights.wallets.pending_balance)}</strong></article>
                <article><span><TrendingUp size={17} /> Seller baru</span><strong>{(insights.seller_growth || []).reduce((sum, item) => sum + Number(item.new_sellers), 0)}</strong></article>
                <article><span><Banknote size={17} /> Refund perlu ditindaklanjuti</span><strong>{money(insights.pending_refunds?.amount)} <small>({insights.pending_refunds?.request_count || 0})</small></strong></article>
              </div>

              <div className="finance-tables-grid">
                <div className="finance-table-wrap">
                  <h3>Produk terlaris</h3>
                  {(insights.top_listings || []).length ? (
                    <table>
                      <thead><tr><th>Produk</th><th>Toko</th><th>Terjual</th><th>Penjualan</th></tr></thead>
                      <tbody>{insights.top_listings.map((item) => (
                        <tr key={`${item.listing_id}-${item.shop_id}`}>
                          <td>{item.listing_title}</td><td>{item.shop_name || '-'}</td>
                          <td>{item.sold_quantity}</td><td>{money(item.sales_amount)}</td>
                        </tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="finance-empty">Belum ada penjualan pada rentang tanggal ini.</p>}
                </div>
                <div className="finance-table-wrap">
                  <h3>Toko dengan penjualan tertinggi</h3>
                  {(insights.top_shops || []).length ? (
                    <table>
                      <thead><tr><th>Toko</th><th>Pesanan selesai</th><th>Penjualan</th></tr></thead>
                      <tbody>{insights.top_shops.map((item) => (
                        <tr key={item.shop_id}>
                          <td>{item.shop_name || '-'}</td><td>{item.completed_orders}</td><td>{money(item.sales_amount)}</td>
                        </tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="finance-empty">Belum ada data penjualan toko.</p>}
                </div>
              </div>

              <div className="finance-lower-grid">
                <div className="finance-table-wrap">
                  <h3>Pertumbuhan seller</h3>
                  {(insights.seller_growth || []).length ? (
                    <table>
                      <thead><tr><th>Periode</th><th>Seller baru</th></tr></thead>
                      <tbody>{insights.seller_growth.map((item) => (
                        <tr key={item.period}><td>{formatPeriod(item.period)}</td><td>{item.new_sellers}</td></tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="finance-empty">Belum ada seller baru pada rentang ini.</p>}
                </div>
                <div className="finance-table-wrap">
                  <h3>Pertumbuhan pelanggan</h3>
                  {(insights.customer_growth || []).length ? (
                    <table>
                      <thead><tr><th>Periode</th><th>Akun anggota baru</th></tr></thead>
                      <tbody>{insights.customer_growth.map((item) => (
                        <tr key={item.period}><td>{formatPeriod(item.period)}</td><td>{item.new_customers}</td></tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="finance-empty">Belum ada akun baru pada rentang ini.</p>}
                </div>
                <div className="finance-table-wrap">
                  <h3>Ringkasan payout</h3>
                  {(insights.payouts || []).length ? (
                    <table>
                      <thead><tr><th>Status</th><th>Permintaan</th><th>Jumlah</th></tr></thead>
                      <tbody>{insights.payouts.map((item) => (
                        <tr key={item.status}><td>{statusNames[item.status] || item.status}</td><td>{item.request_count}</td><td>{money(item.amount)}</td></tr>
                      ))}</tbody>
                    </table>
                  ) : <p className="finance-empty">Belum ada riwayat payout.</p>}
                </div>
              </div>
            </>
          )}
        </section>

        <section className="finance-section finance-payout-section">
          <div className="finance-section-heading">
            <div>
              <h2>Pesanan Produk & Layanan Selesai (Terkonfirmasi)</h2>
              <p>Daftar pesanan yang telah diselesaikan/di-ACC seller dan dikonfirmasi pembeli sehingga saldo tersedia siap dicairkan.</p>
            </div>
          </div>
          {completedOrders.length ? (
            <div className="finance-table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Pesanan / Toko</th>
                    <th>Pembeli &amp; Item</th>
                    <th>Nominal</th>
                    <th>Konfirmasi &amp; Status</th>
                  </tr>
                </thead>
                <tbody>
                  {completedOrders.map((item) => (
                    <tr key={item.id}>
                      <td>
                        {item.shop_name}
                        <small>{item.seller_order_number} · {item.order_number}</small>
                      </td>
                      <td>
                        {item.buyer_name}
                        <small>
                          {(item.items || []).map((entry) => `${entry.listing_title} (${entry.quantity}×)`).join(', ')}
                        </small>
                      </td>
                      <td>
                        {money(item.total_amount)}
                        <small>Saldo toko: {money(item.available_balance)}</small>
                      </td>
                      <td>
                        <span className="finance-status paid">Selesai</span>
                        <small>
                          {item.buyer_received_at ? 'Pembeli konfirmasi ✓' : 'Menunggu konfirmasi pembeli'}
                          {' · '}
                          {item.seller_accepted_at ? 'ACC Seller ✓' : 'Selesai'}
                        </small>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className="finance-empty">Belum ada pesanan produk atau layanan yang selesai.</p>
          )}
        </section>

        <section className="finance-section finance-payout-section">
          <div className="finance-section-heading">
            <div>
              <h2>Saldo siap dicairkan</h2>
              <p>Buat payout ke rekening seller. Transfer manual perlu dikonfirmasi setelah dana dikirim.</p>
            </div>
            {!payoutConfigured && <span className="finance-config-warning">Kredensial Midtrans Iris belum lengkap</span>}
          </div>
          {shops.length ? (
            <div className="finance-table-wrap">
              <table>
                <thead><tr><th>Toko / seller</th><th>Rekening</th><th>Saldo tersedia</th><th>Jumlah payout</th><th></th></tr></thead>
                <tbody>{shops.map((shop) => (
                  <tr key={shop.id}>
                    <td>{shop.name}<small>{shop.seller_name}</small></td>
                    <td>{shop.payout_account
                      ? `${shop.payout_account.bank_code.toUpperCase()} · ${shop.payout_account.account_holder} · ${shop.payout_account.masked_account_number}`
                      : 'Rekening belum diatur'}</td>
                    <td>{money(shop.available_balance)}</td>
                    <td>
                      <label className="finance-amount">
                        <span className="sr-only">Jumlah payout untuk {shop.name}</span>
                        <input
                          type="number" min="1000" max={shop.available_balance} step="1000"
                          value={amounts[shop.id] ?? ''}
                          onChange={(event) => setAmounts((current) => ({ ...current, [shop.id]: event.target.value }))}
                          placeholder="Rp"
                        />
                      </label>
                      <label>
                        <span className="sr-only">Metode payout untuk {shop.name}</span>
                        <select
                          value={payoutMethods[shop.id] || 'midtrans_iris'}
                          onChange={(event) => setPayoutMethods((current) => ({
                            ...current,
                            [shop.id]: event.target.value,
                          }))}
                        >
                          <option value="midtrans_iris">Midtrans Iris</option>
                          <option value="manual_transfer">Transfer manual</option>
                        </select>
                      </label>
                    </td>
                    <td><button type="button" className="finance-action primary" disabled={
                      ((payoutMethods[shop.id] || 'midtrans_iris') === 'midtrans_iris' && !payoutConfigured)
                      || busy === `create-${shop.id}` || !shop.payout_account
                    } onClick={() => createPayout(shop)}>
                      {busy === `create-${shop.id}` ? <LoaderCircle className="spin" size={15} /> : <Banknote size={15} />} Buat payout
                    </button></td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
          ) : <p className="finance-empty">Belum ada saldo seller yang tersedia untuk dicairkan.</p>}
        </section>

        <section className="finance-section finance-payout-section">
          <div className="finance-section-heading">
            <div>
              <h2>Riwayat dan persetujuan payout</h2>
              <p>Konfirmasikan payout manual setelah transfer; payout Midtrans memerlukan persetujuan OTP.</p>
            </div>
          </div>
          {withdrawals.length ? (
            <div className="finance-table-wrap">
              <table>
                <thead><tr><th>Seller</th><th>Jumlah / rekening</th><th>Status</th><th>Tindakan</th></tr></thead>
                <tbody>{withdrawals.map((withdrawal) => (
                  <tr key={withdrawal.id}>
                    <td>{withdrawal.shop?.name}<small>{withdrawal.withdrawal_number}</small></td>
                    <td>{money(withdrawal.amount)}<small>{withdrawal.payout_account
                      ? `${withdrawal.payout_account.bank_code.toUpperCase()} · ${withdrawal.payout_account.account_holder} · ${withdrawal.payout_account.masked_account_number}`
                      : 'Rekening tidak tersedia'}</small></td>
                    <td><span className={`finance-status ${withdrawal.status}`}>{statusNames[withdrawal.status] || withdrawal.status}</span></td>
                    <td>
                      {withdrawal.status === 'pending' && (
                        <div className="finance-row-actions">
                          {withdrawal.payout_provider !== 'manual_transfer' && (
                            <button type="button" className="finance-action primary" disabled={!payoutConfigured || busy === `approve-${withdrawal.id}`} onClick={() => runAction(
                              `approve-${withdrawal.id}`,
                              () => api.post(`/admin/payouts/${withdrawal.id}/approve`),
                              'Permintaan disetujui dan dikirim ke Midtrans.',
                            )}>Kirim via Midtrans</button>
                          )}
                          <input
                            type="text" maxLength={500} placeholder="Alasan penolakan"
                            aria-label={`Alasan penolakan ${withdrawal.withdrawal_number}`}
                            value={reasons[withdrawal.id] || ''}
                            onChange={(event) => setReasons((current) => ({ ...current, [withdrawal.id]: event.target.value }))}
                          />
                          <button type="button" className="finance-action danger" disabled={busy === `reject-${withdrawal.id}`} onClick={() => rejectPayout(withdrawal)}>Tolak</button>
                          <input
                            type="text" maxLength={150} placeholder="Referensi transfer manual"
                            aria-label={`Referensi transfer manual ${withdrawal.withdrawal_number}`}
                            value={transferReferences[withdrawal.id] || ''}
                            onChange={(event) => setTransferReferences((current) => ({
                              ...current,
                              [withdrawal.id]: event.target.value,
                            }))}
                          />
                          <input
                            type="text" maxLength={500} placeholder="Catatan transfer (opsional)"
                            aria-label={`Catatan transfer ${withdrawal.withdrawal_number}`}
                            value={payoutNotes[withdrawal.id] || ''}
                            onChange={(event) => setPayoutNotes((current) => ({
                              ...current,
                              [withdrawal.id]: event.target.value,
                            }))}
                          />
                          <button
                            type="button"
                            className="finance-action primary"
                            disabled={!transferReferences[withdrawal.id]?.trim() || busy === `manual-${withdrawal.id}`}
                            onClick={() => confirmManualPayout(withdrawal)}
                          >
                            Konfirmasi transfer manual
                          </button>
                        </div>
                      )}
                      {withdrawal.status === 'awaiting_approval' && (
                        <div className="finance-row-actions">
                          <input
                            type="text" inputMode="numeric" maxLength={10} placeholder="OTP Midtrans"
                            aria-label={`OTP Midtrans untuk ${withdrawal.withdrawal_number}`}
                            value={otpValues[withdrawal.id] || ''}
                            onChange={(event) => setOtpValues((current) => ({ ...current, [withdrawal.id]: event.target.value }))}
                          />
                          <button type="button" className="finance-action primary" disabled={busy === `approve-${withdrawal.id}`} onClick={() => approvePayout(withdrawal)}>Setujui</button>
                          <input
                            type="text" maxLength={500} placeholder="Alasan penolakan"
                            aria-label={`Alasan penolakan ${withdrawal.withdrawal_number}`}
                            value={reasons[withdrawal.id] || ''}
                            onChange={(event) => setReasons((current) => ({ ...current, [withdrawal.id]: event.target.value }))}
                          />
                          <button type="button" className="finance-action danger" disabled={busy === `reject-${withdrawal.id}`} onClick={() => rejectPayout(withdrawal)}>Tolak</button>
                        </div>
                      )}
                      {withdrawal.provider_reference && !['paid', 'failed', 'rejected'].includes(withdrawal.status) && (
                        <button type="button" className="finance-action" disabled={busy === `refresh-${withdrawal.id}`} onClick={() => runAction(`refresh-${withdrawal.id}`, () => api.post(`/admin/payouts/${withdrawal.id}/refresh`), 'Status payout diperbarui.')}>
                          {busy === `refresh-${withdrawal.id}` ? <LoaderCircle className="spin" size={15} /> : <RefreshCw size={15} />} Periksa status
                        </button>
                      )}
                    </td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
          ) : <p className="finance-empty">Belum ada permintaan payout.</p>}
        </section>
      </div>
    </main>
  )
}
