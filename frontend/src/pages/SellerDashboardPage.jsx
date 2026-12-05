import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  Store,
  ArrowLeft,
  Banknote,
  Ban,
  Clock3,
  CheckCircle2,
  LoaderCircle,
  MessageCircle,
  Pencil,
  X,
} from 'lucide-react'
import api from '../lib/api'
import { sendSellerHeartbeat } from '../lib/sellerHeartbeat'
import SellerInventoryPanel from '../components/SellerInventoryPanel.jsx'
import SellerVoucherPanel from '../components/SellerVoucherPanel.jsx'
import './SellerPages.css'

const formatInsightCurrency = (value) => (
  `Rp${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 })}`
)

function SellerDashboardPage() {
  const navigate = useNavigate()
  const [shop, setShop] = useState(null)
  const [insights, setInsights] = useState(null)
  const [insightsLoading, setInsightsLoading] = useState(false)
  const [insightsError, setInsightsError] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [suspensionReason, setSuspensionReason] = useState('')
  const [shopAppealMessage, setShopAppealMessage] = useState('')
  const [shopAppealNotice, setShopAppealNotice] = useState('')
  const [shopAppealError, setShopAppealError] = useState('')
  const [shopAppealSubmitted, setShopAppealSubmitted] = useState(false)
  const [submittingShopAppeal, setSubmittingShopAppeal] = useState(false)
  const [publicContact, setPublicContact] = useState('')
  const [contactMessage, setContactMessage] = useState('')
  const [savingContact, setSavingContact] = useState(false)
  const [payoutAccount, setPayoutAccount] = useState(null)
  const [payoutRequests, setPayoutRequests] = useState([])
  const [withdrawalAmount, setWithdrawalAmount] = useState('')
  const [withdrawalSubmitting, setWithdrawalSubmitting] = useState(false)
  const [withdrawalMessage, setWithdrawalMessage] = useState('')
  const [payoutForm, setPayoutForm] = useState({
    bank_code: 'bca',
    account_holder: '',
    account_number: '',
    current_password: '',
  })
  const [payoutMessage, setPayoutMessage] = useState('')
  const [savingPayoutAccount, setSavingPayoutAccount] = useState(false)
  const [editingPayoutAccount, setEditingPayoutAccount] = useState(false)
  const payoutSubmissionRef = useRef('')
  const [editingDetails, setEditingDetails] = useState(false)
  const [savingDetails, setSavingDetails] = useState(false)
  const [detailsError, setDetailsError] = useState('')
  const [detailsMessage, setDetailsMessage] = useState('')
  const [detailsForm, setDetailsForm] = useState({
    name: '',
    description: '',
    province: '',
    city: '',
    district: '',
    subdistrict: '',
    postal_code: '',
    address_line: '',
    logo: null,
    remove_logo: false,
  })
  const isEwalletPayout = ['gopay', 'ovo'].includes(payoutForm.bank_code)
  const isShopSuspended = Boolean(shop?.suspended_at) || shop?.status === 'suspended'

  const refreshInsights = useCallback(async () => {
    setInsightsLoading(true)
    setInsightsError('')
    try {
      const { data } = await api.get('/seller/insights')
      setInsights(data)
    } catch (error) {
      setInsightsError(error.response?.data?.message || 'Insight toko gagal dimuat.')
    } finally {
      setInsightsLoading(false)
    }
  }, [])

  const refreshPayoutRequests = useCallback(async () => {
    try {
      const { data } = await api.get('/seller/payouts')
      setPayoutRequests(data.withdrawals || [])
    } catch (error) {
      setWithdrawalMessage(error.response?.data?.message || 'Riwayat pencairan gagal dimuat.')
    }
  }, [])

  const submitPayoutRequest = async (event) => {
    event.preventDefault()
    const amount = Number(withdrawalAmount)
    if (!Number.isInteger(amount) || amount < 1000) {
      setWithdrawalMessage('Masukkan nominal pencairan minimal Rp1.000.')
      return
    }
    if (!payoutAccount) {
      setWithdrawalMessage('Tambahkan rekening pencairan terlebih dahulu.')
      return
    }

    setWithdrawalSubmitting(true)
    setWithdrawalMessage('')
    try {
      const { data } = await api.post('/seller/payouts', { amount })
      setWithdrawalMessage(data.message || 'Permintaan pencairan dikirim.')
      setWithdrawalAmount('')
      await refreshPayoutRequests()
      await refreshInsights()
    } catch (requestError) {
      setWithdrawalMessage(requestError.response?.data?.message || 'Permintaan pencairan gagal dikirim.')
    } finally {
      setWithdrawalSubmitting(false)
    }
  }

  useEffect(() => {
    if (!shop?.id || shop.status !== 'active' || isShopSuspended) return undefined

    const sendHeartbeat = () => {
      if (document.visibilityState !== 'visible') return
      sendSellerHeartbeat()?.catch(() => {})
    }

    sendHeartbeat()
    const interval = window.setInterval(sendHeartbeat, 60000)
    document.addEventListener('visibilitychange', sendHeartbeat)

    return () => {
      window.clearInterval(interval)
      document.removeEventListener('visibilitychange', sendHeartbeat)
    }
  }, [shop?.id, shop?.status, isShopSuspended])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/seller/dashboard', { replace: true })
      return
    }

    api.get('/seller/shop')
      .then(({ data }) => {
        if (!data.has_shop) {
          navigate('/seller/start', { replace: true })
          return
        }
        setShop(data.shop)
        setShopAppealSubmitted(Boolean(data.appeal_submitted))
        setPublicContact(data.shop.public_contact || '')
        setPayoutAccount(data.payout_account || null)
        if (data.payout_account) {
          setPayoutForm((current) => ({
            ...current,
            bank_code: data.payout_account.bank_code,
            account_holder: data.payout_account.account_holder,
          }))
        }
        setLoading(false)
        if (data.shop.status === 'active' && !data.shop.suspended_at) {
          refreshInsights()
          refreshPayoutRequests()
        }
      })
      .catch((err) => {
        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/seller/dashboard', { replace: true })
          return
        }
        setSuspensionReason(err.response?.data?.suspension_reason || '')
        setError(err.response?.data?.message || 'Gagal memuat toko.')
        setLoading(false)
      })
  }, [navigate, refreshInsights, refreshPayoutRequests])

  useEffect(() => {
    if (!shop || (payoutAccount && !editingPayoutAccount) || savingPayoutAccount) {
      return undefined
    }

    const accountNumber = payoutForm.account_number.trim()
    const accountHolder = payoutForm.account_holder.trim()
    const ewallet = ['gopay', 'ovo'].includes(payoutForm.bank_code)
    const validAccountNumber = ewallet
      ? /^(?:62|08)[0-9]{7,12}$/.test(accountNumber)
      : /^[0-9]{6,30}$/.test(accountNumber)

    if (
      !payoutForm.bank_code ||
      !accountHolder ||
      !validAccountNumber ||
      (payoutAccount && !payoutForm.current_password)
    ) {
      return undefined
    }

    const payload = {
      bank_code: payoutForm.bank_code,
      account_holder: accountHolder,
      account_number: accountNumber,
      ...(payoutAccount ? { current_password: payoutForm.current_password } : {}),
    }
    const signature = JSON.stringify(payload)

    if (payoutSubmissionRef.current === signature) {
      return undefined
    }

    const timeout = window.setTimeout(async () => {
      payoutSubmissionRef.current = signature
      setSavingPayoutAccount(true)
      setPayoutMessage('Menyimpan rekening secara otomatis...')

      try {
        const { data } = await api.put('/seller/shop/payout-account', payload)

        setPayoutAccount(data.payout_account)
        setPayoutForm((current) => ({
          ...current,
          bank_code: data.payout_account.bank_code,
          account_holder: data.payout_account.account_holder,
          account_number: '',
          current_password: '',
        }))
        setEditingPayoutAccount(false)
        setPayoutMessage(data.message || 'Rekening pencairan berhasil disimpan.')
      } catch (requestError) {
        const validationErrors = requestError.response?.data?.errors
        const passwordError = validationErrors?.current_password?.[0]
        setPayoutMessage(
          passwordError ||
          requestError.response?.data?.message ||
          'Rekening pencairan gagal disimpan. Periksa kembali data yang dimasukkan.'
        )
      } finally {
        setSavingPayoutAccount(false)
      }
    }, 700)

    return () => window.clearTimeout(timeout)
  }, [shop, payoutAccount, editingPayoutAccount, payoutForm, savingPayoutAccount])

  const submitShopAppeal = async (event) => {
    event.preventDefault()
    setShopAppealNotice('')
    setShopAppealError('')
    setSubmittingShopAppeal(true)

    try {
      const { data } = await api.post('/seller/shop/suspension-appeals', {
        message: shopAppealMessage.trim(),
      })
      setShopAppealSubmitted(true)
      setShopAppealNotice(data.message)
      setShopAppealMessage('')
    } catch (requestError) {
      setShopAppealError(requestError.response?.data?.message || 'Sanggahan toko gagal dikirim.')
      if (requestError.response?.data?.appeal_submitted) setShopAppealSubmitted(true)
    } finally {
      setSubmittingShopAppeal(false)
    }
  }

  const savePublicContact = async (event) => {
    event.preventDefault()
    setContactMessage('')
    setSavingContact(true)

    try {
      const { data } = await api.put('/seller/shop/public-contact', {
        public_contact: publicContact.trim() || null,
      })
      setPublicContact(data.public_contact || '')
      setShop((current) => ({ ...current, public_contact: data.public_contact }))
      setContactMessage(data.message)
    } catch (requestError) {
      setContactMessage(requestError.response?.data?.message || 'Kontak publik gagal diperbarui.')
    } finally {
      setSavingContact(false)
    }
  }

  const openDetailsEditor = () => {
    setDetailsForm({
      name: shop.name || '',
      description: shop.description || '',
      province: shop.province || '',
      city: shop.city || '',
      district: shop.district || '',
      subdistrict: shop.subdistrict || '',
      postal_code: shop.postal_code || '',
      address_line: shop.address_line || '',
      logo: null,
      remove_logo: false,
    })
    setDetailsError('')
    setDetailsMessage('')
    setEditingDetails(true)
  }

  const saveShopDetails = async (event) => {
    event.preventDefault()
    setDetailsError('')
    setDetailsMessage('')
    setSavingDetails(true)

    try {
      const payload = new FormData()
      payload.append('_method', 'PUT')
      payload.append('name', detailsForm.name.trim())
      payload.append('description', detailsForm.description.trim())
      payload.append('province', detailsForm.province.trim())
      payload.append('city', detailsForm.city.trim())
      payload.append('district', detailsForm.district.trim())
      payload.append('subdistrict', detailsForm.subdistrict.trim())
      payload.append('postal_code', detailsForm.postal_code.trim())
      payload.append('address_line', detailsForm.address_line.trim())
      if (detailsForm.logo) payload.append('logo', detailsForm.logo)
      if (detailsForm.remove_logo) payload.append('remove_logo', '1')

      const { data } = await api.post('/seller/shop/details', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })

      setShop(data.shop)
      setEditingDetails(false)
      setDetailsMessage(data.message)
    } catch (requestError) {
      const validationErrors = requestError.response?.data?.errors
      setDetailsError(
        validationErrors
          ? Object.values(validationErrors).flat().join(' ')
          : requestError.response?.data?.message || 'Detail toko gagal diperbarui.'
      )
    } finally {
      setSavingDetails(false)
    }
  }

  if (loading) {
    return (
      <main className="seller-loading">
        <LoaderCircle className="seller-spinner" size={30} />
        <p>Memuat dashboard toko...</p>
      </main>
    )
  }

  const storageBase = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/api\/?$/, '')

  return (
    <main className="seller-page">
      <div className="seller-page-top">
        <Link to="/" className="seller-back"><ArrowLeft size={17} /> Beranda</Link>
        <span className="seller-brand">
          <Store size={19} />
          <span className="seller-brand-copy">
            <strong>SiTOKO - Serba Ada</strong>
            <small>Serba Ada</small>
          </span>
        </span>
        <Link to="/messages" className="seller-messages-link">
          <MessageCircle size={16} /> Pesan pembeli
        </Link>
      </div>

      <section className="seller-dashboard-card">
        {error ? (
          <div className="seller-error" role="alert">
            {error}
            {suspensionReason && (
              <p><strong>Alasan penangguhan:</strong> {suspensionReason}</p>
            )}
          </div>
        ) : (
          <>
            <header className="seller-dashboard-hero">
              <div className="seller-dashboard-heading">
                <div className="seller-shop-logo">
                  {shop?.logo
                    ? <img src={`${storageBase}/storage/${shop.logo}`} alt={`Logo ${shop.name}`} />
                    : <Store size={30} />}
                </div>
                <div>
                  <span className="seller-eyebrow">RUANG USAHA · SITOKO</span>
                  <h1>{shop?.name}</h1>
                  <p className="seller-shop-slug">sitoko.id/{shop?.slug}</p>
                  {!isShopSuspended && (
                    <button
                      type="button"
                      className="seller-edit-details-button"
                      onClick={openDetailsEditor}
                      aria-expanded={editingDetails}
                      aria-controls="seller-shop-edit-form"
                    >
                      <Pencil size={15} /> Edit detail toko
                    </button>
                  )}
                </div>
              </div>

              <div className={`seller-status ${isShopSuspended ? 'is-suspended' : shop?.status === 'active' ? 'is-active' : ''}`}>
                {isShopSuspended
                  ? <Ban size={20} />
                  : shop?.status === 'active'
                    ? <CheckCircle2 size={20} />
                    : <Clock3 size={20} />}
                <div>
                  <strong>
                    {isShopSuspended
                      ? 'Toko ditangguhkan'
                      : shop?.status === 'active'
                        ? 'Toko aktif'
                        : 'Menunggu persetujuan'}
                  </strong>
                  <p>
                    {isShopSuspended
                      ? 'Toko tidak tampil di katalog dan tidak dapat menerima pesanan.'
                      : shop?.status === 'active'
                        ? 'Etalasemu sudah siap menyambut pelanggan.'
                        : 'Tim SiTOKO - Serba Ada sedang meninjau informasi tokomu.'}
                  </p>
                </div>
              </div>
            </header>

            {isShopSuspended ? (
              <div className="seller-suspension-alert" role="alert">
                <strong>Alasan penangguhan dari administrator</strong>
                <p>{shop?.suspension_reason || 'Hubungi tim SiTOKO - Serba Ada untuk informasi lebih lanjut.'}</p>
                {shopAppealSubmitted ? (
                  <p className="seller-appeal-confirmation" role="status">
                    {shopAppealNotice || 'Permohonan pembukaan toko sudah tercatat dan menunggu peninjauan administrator.'}
                  </p>
                ) : (
                  <form className="seller-appeal-form" onSubmit={submitShopAppeal}>
                    <label htmlFor="shop-appeal-message">Ajukan sanggahan atau permintaan pembukaan toko</label>
                    <textarea
                      id="shop-appeal-message"
                      value={shopAppealMessage}
                      onChange={(event) => setShopAppealMessage(event.target.value)}
                      minLength={20}
                      maxLength={2000}
                      rows={4}
                      required
                      placeholder="Jelaskan langkah perbaikan atau alasan toko perlu ditinjau kembali."
                    />
                    {shopAppealError && <p className="seller-appeal-error" role="alert">{shopAppealError}</p>}
                    <button className="seller-appeal-submit" type="submit" disabled={submittingShopAppeal}>
                      {submittingShopAppeal ? 'Mengirim...' : 'Kirim sanggahan toko'}
                    </button>
                  </form>
                )}
              </div>
            ) : (
              <>
            {detailsMessage && (
              <p className="seller-shop-edit-notice" role="status">{detailsMessage}</p>
            )}

            {editingDetails ? (
              <form
                id="seller-shop-edit-form"
                className="seller-shop-edit-form"
                onSubmit={saveShopDetails}
              >
                <div className="seller-shop-edit-heading">
                  <div>
                    <span className="seller-eyebrow">INFORMASI USAHA</span>
                    <h2>Perbarui detail toko</h2>
                  </div>
                  <button
                    type="button"
                    className="seller-shop-edit-close"
                    onClick={() => {
                      setEditingDetails(false)
                      setDetailsError('')
                    }}
                    aria-label="Tutup formulir edit detail toko"
                    disabled={savingDetails}
                  >
                    <X size={18} />
                  </button>
                </div>

                {detailsError && <div className="seller-error" role="alert">{detailsError}</div>}

                <label>
                  Nama toko <span>*</span>
                  <input
                    required
                    maxLength={150}
                    value={detailsForm.name}
                    onChange={(event) => setDetailsForm((current) => ({
                      ...current,
                      name: event.target.value,
                    }))}
                  />
                </label>

                <label>
                  Cerita toko
                  <textarea
                    rows={3}
                    maxLength={2000}
                    value={detailsForm.description}
                    onChange={(event) => setDetailsForm((current) => ({
                      ...current,
                      description: event.target.value,
                    }))}
                  />
                </label>

                <div className="seller-shop-edit-address">
                  <label>
                    Provinsi <span>*</span>
                    <input
                      required
                      maxLength={100}
                      value={detailsForm.province}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        province: event.target.value,
                      }))}
                    />
                  </label>
                  <label>
                    Kota/Kabupaten <span>*</span>
                    <input
                      required
                      maxLength={100}
                      value={detailsForm.city}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        city: event.target.value,
                      }))}
                    />
                  </label>
                  <label>
                    Kecamatan <span>*</span>
                    <input
                      required
                      maxLength={100}
                      value={detailsForm.district}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        district: event.target.value,
                      }))}
                    />
                  </label>
                  <label>
                    Kelurahan/Desa <span>*</span>
                    <input
                      required
                      maxLength={100}
                      value={detailsForm.subdistrict}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        subdistrict: event.target.value,
                      }))}
                    />
                  </label>
                  <label>
                    Kode pos <span>*</span>
                    <input
                      required
                      inputMode="numeric"
                      pattern="[0-9]{5}"
                      maxLength={5}
                      value={detailsForm.postal_code}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        postal_code: event.target.value.replace(/\D/g, '').slice(0, 5),
                      }))}
                    />
                  </label>
                  <label className="seller-shop-edit-full-width">
                    Alamat lengkap <span>*</span>
                    <textarea
                      required
                      rows={3}
                      maxLength={500}
                      value={detailsForm.address_line}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        address_line: event.target.value,
                      }))}
                    />
                  </label>
                </div>

                <div className="seller-shop-edit-logo">
                  <div>
                    {shop?.logo && !detailsForm.remove_logo
                      ? <img src={`${storageBase}/storage/${shop.logo}`} alt={`Logo ${shop.name}`} />
                      : <Store size={23} />}
                  </div>
                  <label>
                    Logo toko
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        logo: event.target.files?.[0] || null,
                        remove_logo: false,
                      }))}
                    />
                    <small>
                      {detailsForm.logo?.name || 'Pilih JPG, PNG, atau WEBP · Maks. 2 MB'}
                    </small>
                  </label>
                  <label className="seller-shop-remove-logo">
                    <input
                      type="checkbox"
                      checked={detailsForm.remove_logo}
                      disabled={!shop?.logo || Boolean(detailsForm.logo)}
                      onChange={(event) => setDetailsForm((current) => ({
                        ...current,
                        remove_logo: event.target.checked,
                      }))}
                    />
                    Hapus logo
                  </label>
                </div>

                <div className="seller-shop-edit-actions">
                  <button
                    type="button"
                    onClick={() => {
                      setEditingDetails(false)
                      setDetailsError('')
                    }}
                    disabled={savingDetails}
                  >
                    Batal
                  </button>
                  <button type="submit" className="seller-submit" disabled={savingDetails}>
                    {savingDetails ? <><LoaderCircle size={16} className="seller-spinner" /> Menyimpan...</> : 'Simpan perubahan'}
                  </button>
                </div>
              </form>
            ) : (
              <div className="seller-dashboard-workspace">
                {shop?.status === 'active' && !isShopSuspended && (
                  <section className="seller-insights-panel" aria-label="Insight toko">
                    <div className="seller-insights-header">
                      <div>
                        <span className="seller-eyebrow">RINGKASAN USAHA</span>
                        <h2>Performa tokomu</h2>
                        <p>Statistik transaksi dan pendapatan tokomu.</p>
                      </div>
                      <button
                        type="button"
                        className="seller-insights-refresh"
                        onClick={refreshInsights}
                        disabled={insightsLoading}
                      >
                        {insightsLoading ? 'Memuat...' : 'Perbarui'}
                      </button>
                    </div>

                    {insightsError && (
                      <p className="seller-insights-error" role="alert">{insightsError}</p>
                    )}
                    {insightsLoading && !insights && (
                      <p className="seller-insights-empty">Memuat insight toko...</p>
                    )}

                    {insights && (
                      <>
                        <div className="seller-insights-grid">
                          <article className="seller-insight-stat">
                            <span>Produk aktif</span>
                            <strong>{insights.listing_summary.products}</strong>
                          </article>
                          <article className="seller-insight-stat">
                            <span>Layanan aktif</span>
                            <strong>{insights.listing_summary.services}</strong>
                          </article>
                          <article className="seller-insight-stat">
                            <span>Pesanan terbayar</span>
                            <strong>{insights.sales.paid_order_count}</strong>
                            <small>{formatInsightCurrency(insights.sales.paid_sales_total)} nilai pesanan</small>
                          </article>
                          <article className="seller-insight-stat">
                            <span>Item terjual</span>
                            <strong>{insights.sales.items_sold}</strong>
                            <small>{insights.sales.completed_order_count} pesanan selesai</small>
                          </article>
                          <article className="seller-insight-stat">
                            <span>Pendapatan terselesaikan</span>
                            <strong>{formatInsightCurrency(insights.income.settled_total)}</strong>
                            <small>Akumulasi kredit settlement ledger</small>
                          </article>
                          <article className="seller-insight-stat">
                            <span>Saldo tersedia</span>
                            <strong>{formatInsightCurrency(insights.income.available_balance)}</strong>
                            <small>Saldo wallet saat ini</small>
                          </article>
                        </div>

                        <div className="seller-insights-top-items">
                          <h3>Produk dan layanan terlaris</h3>
                          {insights.top_items?.length ? (
                            <div className="seller-insights-item-list">
                              {insights.top_items.map((item, index) => (
                                <div
                                  className="seller-insights-item"
                                  key={`${item.listing_type}-${item.listing_id ?? index}`}
                                >
                                  <div>
                                    <strong>{item.listing_title}</strong>
                                    <small>{item.listing_type === 'service' ? 'Layanan' : 'Produk'}</small>
                                  </div>
                                  <div className="seller-insights-item-total">
                                    <strong>{item.quantity_sold} terjual</strong>
                                    <small>{formatInsightCurrency(item.sales_amount)}</small>
                                  </div>
                                </div>
                              ))}
                            </div>
                          ) : (
                            <p className="seller-insights-empty">Belum ada penjualan terbayar.</p>
                          )}
                        </div>

                        <section className="seller-payout-request" aria-labelledby="seller-payout-title">
                          <div className="seller-payout-request-heading">
                            <div>
                              <span className="seller-eyebrow">PINDAH DANA</span>
                              <h3 id="seller-payout-title">Cairkan saldo</h3>
                            </div>
                            <strong>{formatInsightCurrency(insights.income.available_balance)}</strong>
                          </div>
                          <form onSubmit={submitPayoutRequest}>
                            <label>
                              Nominal pencairan
                              <input
                                type="number"
                                min="1000"
                                max={insights.income.available_balance}
                                step="1000"
                                value={withdrawalAmount}
                                onChange={(event) => setWithdrawalAmount(event.target.value)}
                                placeholder="Contoh: 250000"
                              />
                            </label>
                            <button
                              type="button"
                              className="seller-payout-all"
                              onClick={() => setWithdrawalAmount(String(Math.floor(insights.income.available_balance)))}
                              disabled={insights.income.available_balance < 1000}
                            >
                              Tarik semua
                            </button>
                            <button type="submit" className="seller-submit" disabled={withdrawalSubmitting || !payoutAccount}>
                              <Banknote size={16} />
                              {withdrawalSubmitting ? 'Mengirim...' : 'Ajukan pencairan'}
                            </button>
                          </form>
                          {withdrawalMessage && <p className="seller-payout-message" role="status">{withdrawalMessage}</p>}
                          {payoutRequests.length > 0 && (
                            <div className="seller-payout-history">
                              {payoutRequests.slice(0, 5).map((withdrawal) => (
                                <div key={withdrawal.id}>
                                  <span>{withdrawal.withdrawal_number}</span>
                                  <strong>{formatInsightCurrency(withdrawal.amount)}</strong>
                                  <small>{withdrawal.status === 'pending'
                                    ? 'Menunggu persetujuan admin'
                                    : withdrawal.status === 'paid'
                                      ? 'Berhasil ditransfer'
                                      : withdrawal.status}</small>
                                </div>
                              ))}
                            </div>
                          )}
                        </section>
                      </>
                    )}
                  </section>
                )}

                <div className="seller-dashboard-details">
                  {shop?.description && (
                    <section className="seller-description">
                      <span className="seller-eyebrow">CERITA TOKO</span>
                      <h3>Tentang toko</h3>
                      <p>{shop.description}</p>
                    </section>
                  )}

                  {shop?.province && (
                    <section className="seller-description">
                      <span className="seller-eyebrow">LOKASI USAHA</span>
                      <h3>Alamat toko</h3>
                      <p>
                        {[shop.address_line, shop.subdistrict, shop.district, shop.city, shop.province, shop.postal_code]
                          .filter(Boolean)
                          .join(', ')}
                      </p>
                    </section>
                  )}
                </div>

                <div className="seller-dashboard-settings">
                  <form className="seller-contact-form" onSubmit={savePublicContact}>
                    <label>
                      Kontak publik toko (opsional)
                      <input
                        type="text"
                        maxLength={100}
                        value={publicContact}
                        onChange={(event) => setPublicContact(event.target.value)}
                        placeholder="Contoh: WhatsApp 08xx atau @akun_toko"
                      />
                    </label>
                    <small>Kontak ini ditampilkan di halaman detail listing. Nomor profil pribadi tidak ditampilkan.</small>
                    {contactMessage && <p role="status">{contactMessage}</p>}
                    <button className="seller-submit" type="submit" disabled={savingContact}>
                      {savingContact ? 'Menyimpan...' : 'Simpan kontak publik'}
                    </button>
                  </form>

                  <form
                    className="seller-contact-form seller-payout-account-form"
                    onSubmit={(event) => event.preventDefault()}
                  >
                    {payoutAccount && !editingPayoutAccount ? (
                      <div className="seller-payout-account-locked">
                        <small>Rekening pencairan tersimpan dan terkunci</small>
                        <strong>
                          {payoutAccount.bank_code.toUpperCase()} · {payoutAccount.account_holder} · {payoutAccount.masked_account_number}
                        </strong>
                        <button
                          className="seller-submit"
                          type="button"
                          onClick={() => {
                            setPayoutMessage('')
                            setPayoutForm((current) => ({
                              ...current,
                              bank_code: payoutAccount.bank_code,
                              account_holder: payoutAccount.account_holder,
                              account_number: '',
                              current_password: '',
                            }))
                            setEditingPayoutAccount(true)
                          }}
                        >
                          Ubah Rekening
                        </button>
                      </div>
                    ) : (
                      <>
                        <label>
                          Metode pencairan
                          <select
                            required
                            disabled={savingPayoutAccount}
                            value={payoutForm.bank_code}
                            onChange={(event) => {
                              payoutSubmissionRef.current = ''
                              setPayoutForm((current) => ({
                                ...current,
                                bank_code: event.target.value,
                              }))
                            }}
                          >
                            <optgroup label="Transfer bank">
                              <option value="bca">BCA</option>
                              <option value="bni">BNI</option>
                              <option value="bri">BRI</option>
                              <option value="mandiri">Mandiri</option>
                              <option value="permata">Permata</option>
                              <option value="cimb">CIMB Niaga</option>
                              <option value="bsi">BSI</option>
                              <option value="btn">BTN</option>
                              <option value="danamon">Danamon</option>
                            </optgroup>
                            <optgroup label="E-wallet">
                              <option value="gopay">GoPay</option>
                              <option value="ovo">OVO</option>
                            </optgroup>
                          </select>
                        </label>
                        <label>
                          {isEwalletPayout ? 'Nama pemilik e-wallet' : 'Nama pemilik rekening'}
                          <input
                            required
                            maxLength={100}
                            disabled={savingPayoutAccount}
                            value={payoutForm.account_holder}
                            onChange={(event) => {
                              payoutSubmissionRef.current = ''
                              setPayoutForm((current) => ({
                                ...current,
                                account_holder: event.target.value,
                              }))
                            }}
                            autoComplete="name"
                          />
                        </label>
                        <label>
                          {isEwalletPayout ? 'Nomor HP e-wallet' : 'Nomor rekening'}
                          <input
                            required
                            inputMode="numeric"
                            pattern={isEwalletPayout ? '(?:62|08)[0-9]{7,12}' : '[0-9]{6,30}'}
                            maxLength={isEwalletPayout ? 14 : 30}
                            disabled={savingPayoutAccount}
                            value={payoutForm.account_number}
                            onChange={(event) => {
                              payoutSubmissionRef.current = ''
                              setPayoutForm((current) => ({
                                ...current,
                                account_number: event.target.value.replace(/\D/g, '').slice(0, isEwalletPayout ? 14 : 30),
                              }))
                            }}
                            autoComplete="off"
                            placeholder={isEwalletPayout ? '08xxxxxxxxxx atau 62xxxxxxxxxx' : undefined}
                          />
                        </label>
                        {payoutAccount && editingPayoutAccount && (
                          <label>
                            Password akun untuk mengubah rekening
                            <input
                              type="password"
                              required
                              autoComplete="current-password"
                              disabled={savingPayoutAccount}
                              value={payoutForm.current_password}
                              onChange={(event) => {
                                payoutSubmissionRef.current = ''
                                setPayoutForm((current) => ({
                                  ...current,
                                  current_password: event.target.value,
                                }))
                              }}
                            />
                          </label>
                        )}
                        {isEwalletPayout && (
                          <small>Gunakan nomor HP yang terdaftar di e-wallet, diawali 08 atau 62.</small>
                        )}
                        <small>
                          {payoutAccount
                            ? 'Isi rekening baru dan password akun. Perubahan akan tersimpan otomatis setelah semua data valid.'
                            : 'Rekening akan tersimpan otomatis setelah semua data lengkap dan valid.'}
                        </small>
                        {payoutMessage && <p role="status">{payoutMessage}</p>}
                        {editingPayoutAccount && (
                          <button
                            className="seller-submit"
                            type="button"
                            disabled={savingPayoutAccount}
                            onClick={() => {
                              setEditingPayoutAccount(false)
                              setPayoutMessage('')
                              setPayoutForm((current) => ({
                                ...current,
                                bank_code: payoutAccount.bank_code,
                                account_holder: payoutAccount.account_holder,
                                account_number: '',
                                current_password: '',
                              }))
                            }}
                          >
                            Batalkan perubahan
                          </button>
                        )}
                      </>
                    )}
                    {payoutAccount && !editingPayoutAccount && payoutMessage && (
                      <p role="status">{payoutMessage}</p>
                    )}
                  </form>
                </div>
              </div>
            )}

            <SellerVoucherPanel shop={shop} disabled={isShopSuspended} />

            <SellerInventoryPanel
              shop={shop}
              onOrderCompleted={() => {
                refreshInsights()
                refreshPayoutRequests()
              }}
            />
              </>
            )}
          </>
        )}
      </section>
    </main>
  )
}

export default SellerDashboardPage
