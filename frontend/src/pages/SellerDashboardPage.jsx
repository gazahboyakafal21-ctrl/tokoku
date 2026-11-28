import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  Store,
  ArrowLeft,
  Ban,
  Clock3,
  CheckCircle2,
  LoaderCircle,
  MessageCircle,
  Pencil,
  X,
} from 'lucide-react'
import api from '../lib/api'
import SellerInventoryPanel from '../components/SellerInventoryPanel.jsx'
import './SellerPages.css'

function SellerDashboardPage() {
  const navigate = useNavigate()
  const [shop, setShop] = useState(null)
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
  const [payoutForm, setPayoutForm] = useState({
    bank_code: 'bca',
    account_holder: '',
    account_number: '',
  })
  const [payoutMessage, setPayoutMessage] = useState('')
  const [savingPayoutAccount, setSavingPayoutAccount] = useState(false)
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
  }, [navigate])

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

  const savePayoutAccount = async (event) => {
    event.preventDefault()
    setPayoutMessage('')
    setSavingPayoutAccount(true)

    try {
      const { data } = await api.put('/seller/shop/payout-account', {
        ...payoutForm,
        account_holder: payoutForm.account_holder.trim(),
        account_number: payoutForm.account_number.trim(),
      })
      setPayoutAccount(data.payout_account)
      setPayoutForm((current) => ({ ...current, account_number: '' }))
      setPayoutMessage(data.message)
    } catch (requestError) {
      setPayoutMessage(requestError.response?.data?.message || 'Rekening pencairan gagal diperbarui.')
    } finally {
      setSavingPayoutAccount(false)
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
            <strong>SiToko.id</strong>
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
                        : 'Tim SiToko.id sedang meninjau informasi tokomu.'}
                  </p>
                </div>
              </div>
            </header>

            {isShopSuspended ? (
              <div className="seller-suspension-alert" role="alert">
                <strong>Alasan penangguhan dari administrator</strong>
                <p>{shop?.suspension_reason || 'Hubungi tim SiToko.id untuk informasi lebih lanjut.'}</p>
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

                  <form className="seller-contact-form seller-payout-account-form" onSubmit={savePayoutAccount}>
                    <label>
                      Metode pencairan
                      <select
                        required
                        value={payoutForm.bank_code}
                        onChange={(event) => setPayoutForm((current) => ({
                          ...current,
                          bank_code: event.target.value,
                        }))}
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
                    {payoutAccount && (
                      <small>
                        Tersimpan: {payoutAccount.bank_code.toUpperCase()} · {payoutAccount.account_holder} · {payoutAccount.masked_account_number}
                      </small>
                    )}
                    <label>
                      {isEwalletPayout ? 'Nama pemilik e-wallet' : 'Nama pemilik rekening'}
                      <input
                        required
                        maxLength={100}
                        value={payoutForm.account_holder}
                        onChange={(event) => setPayoutForm((current) => ({
                          ...current,
                          account_holder: event.target.value,
                        }))}
                        autoComplete="name"
                      />
                    </label>
                    <label>
                      {isEwalletPayout
                        ? 'Nomor HP e-wallet'
                        : payoutAccount
                          ? 'Nomor rekening baru'
                          : 'Nomor rekening'}
                      <input
                        required
                        inputMode="numeric"
                        pattern={isEwalletPayout ? '(?:62|08)[0-9]{7,12}' : '[0-9]{6,30}'}
                        maxLength={isEwalletPayout ? 14 : 30}
                        value={payoutForm.account_number}
                        onChange={(event) => setPayoutForm((current) => ({
                          ...current,
                          account_number: event.target.value.replace(/\D/g, '').slice(0, isEwalletPayout ? 14 : 30),
                        }))}
                        autoComplete="off"
                        placeholder={isEwalletPayout ? '08xxxxxxxxxx atau 62xxxxxxxxxx' : undefined}
                      />
                    </label>
                    {isEwalletPayout && (
                      <small>Gunakan nomor HP yang terdaftar di e-wallet, diawali 08 atau 62.</small>
                    )}
                    <small>Detail rekening atau e-wallet disimpan terenkripsi dan digunakan khusus untuk pencairan saldo seller.</small>
                    {payoutMessage && <p role="status">{payoutMessage}</p>}
                    <button className="seller-submit" type="submit" disabled={savingPayoutAccount}>
                      {savingPayoutAccount ? 'Menyimpan...' : 'Simpan rekening'}
                    </button>
                  </form>
                </div>
              </div>
            )}

            <SellerInventoryPanel shop={shop} />
              </>
            )}
          </>
        )}
      </section>
    </main>
  )
}

export default SellerDashboardPage
