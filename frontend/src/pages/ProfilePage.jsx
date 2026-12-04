import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  UserRound, Mail, Phone, AtSign, FileText, ArrowLeft, Camera,
  Save, LoaderCircle, CheckCircle2, AlertCircle, X, ShieldCheck,
  ShoppingBag, PackageCheck, Sparkles, Trash2, ArrowRight, Headset,
} from 'lucide-react'
import api from '../lib/api'
import ProfileAddressManager from '../components/ProfileAddressManager'
import ProfileSecurityPanel from '../components/ProfileSecurityPanel'
import { getOrderStatus, orderStatusLabels } from '../lib/orderStatus'
import './ProfilePage.css'

export default function ProfilePage() {
  const navigate = useNavigate()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [busy, setBusy] = useState(false)
  const [avatarBusy, setAvatarBusy] = useState(false)
  const [avatarUrl, setAvatarUrl] = useState(null)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [orders, setOrders] = useState([])
  const [ordersLoading, setOrdersLoading] = useState(true)
  const [ordersError, setOrdersError] = useState('')
  const [form, setForm] = useState({
    name: '',
    email: '',
    username: '',
    phone: '',
    bio: '',
  })

  const clearNotice = () => {
    setMessage('')
    setError('')
  }

  const showApiError = (err, fallback) => {
    const errors = err.response?.data?.errors
    setError(
      errors
        ? Object.values(errors).flat().join(' ')
        : err.response?.data?.message || fallback
    )
  }

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/profile', { replace: true })
      return
    }

    api.get('/profile')
      .then(({ data }) => {
        setForm({
          name: data.user?.name || '',
          email: data.user?.email || '',
          username: data.profile?.username || '',
          phone: data.profile?.phone || '',
          bio: data.profile?.bio || '',
        })
        setAvatarUrl(data.avatar_url || null)
      })
      .catch((err) => {
        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth')
        } else {
          setError('Gagal mengambil data profil. Silakan coba lagi.')
        }
      })
      .finally(() => setLoading(false))
  }, [navigate])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return

    api.get('/orders')
      .then(({ data }) => setOrders(data.data || []))
      .catch((err) => {
        console.error('Ringkasan pesanan profil:', err)
        setOrdersError('Ringkasan pesanan gagal dimuat.')
      })
      .finally(() => setOrdersLoading(false))
  }, [])

  const updateField = (event) => {
    setForm({ ...form, [event.target.name]: event.target.value })
    clearNotice()
  }

  const handleSubmit = (event) => {
    event.preventDefault()
    clearNotice()
    setConfirmOpen(true)
  }

  const handleConfirmUpdate = async () => {
    setSaving(true)
    clearNotice()

    try {
      const { data } = await api.put('/profile', {
        name: form.name,
        username: form.username || null,
        bio: form.bio || null,
      })

      setForm((current) => ({
        ...current,
        name: data.user?.name || current.name,
        username: data.profile?.username || '',
        bio: data.profile?.bio || '',
      }))

      setConfirmOpen(false)
      setMessage('Profil berhasil diperbarui!')
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (err) {
      setConfirmOpen(false)
      showApiError(err, 'Gagal menyimpan profil. Silakan coba lagi.')
    } finally {
      setSaving(false)
    }
  }

  const savePhone = async () => {
    setBusy(true)
    clearNotice()

    try {
      const { data } = await api.put('/profile/phone', { phone: form.phone })
      setForm((current) => ({ ...current, phone: data.phone }))
      setMessage(data.message)
    } catch (err) {
      showApiError(err, 'Gagal memperbarui nomor HP.')
    } finally {
      setBusy(false)
    }
  }

  const updateAvatar = async (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return

    setAvatarBusy(true)
    clearNotice()

    try {
      const payload = new FormData()
      payload.append('avatar', file)
      const { data } = await api.post('/profile/avatar', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      setAvatarUrl(data.avatar_url)
      setMessage(data.message)
    } catch (err) {
      showApiError(err, 'Gagal memperbarui foto profil. Silakan coba lagi.')
    } finally {
      setAvatarBusy(false)
    }
  }

  const removeAvatar = async () => {
    setAvatarBusy(true)
    clearNotice()

    try {
      const { data } = await api.delete('/profile/avatar')
      setAvatarUrl(data.avatar_url)
      setMessage(data.message)
    } catch (err) {
      showApiError(err, 'Gagal menghapus foto profil. Silakan coba lagi.')
    } finally {
      setAvatarBusy(false)
    }
  }

  const completedOrders = orders.filter((order) => (
    order.payment_status === 'paid'
    && order.seller_orders?.length
    && order.seller_orders.every((sellerOrder) => sellerOrder.status === 'completed')
  )).length

  if (loading) {
    return (
      <main className="profile-page">
        <div className="profile-loading">
          <LoaderCircle className="profile-spinner" size={34} />
          <strong>Memuat profil...</strong>
          <span>Mohon tunggu sebentar</span>
        </div>
      </main>
    )
  }

  return (
    <main className="profile-page">
      <div className="profile-container">
        <Link to="/" className="profile-back">
          <ArrowLeft size={17} /> Kembali ke beranda
        </Link>

        <section className="profile-card">
          <div className="profile-hero">
            <div className="profile-heading">
              <div className="profile-avatar">
                {avatarUrl ? <img src={avatarUrl} alt="Foto profil" /> : <UserRound size={34} />}
                <label className="profile-avatar-upload" htmlFor="profile-avatar-input" title="Ubah foto profil">
                  {avatarBusy ? <LoaderCircle size={16} className="profile-spinner" /> : <Camera size={16} />}
                  <span className="profile-visually-hidden">Ubah foto profil</span>
                </label>
                <input
                  id="profile-avatar-input"
                  className="profile-visually-hidden"
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  onChange={updateAvatar}
                  disabled={avatarBusy}
                />
              </div>
              <div className="profile-heading-copy">
                <span className="profile-kicker">AKUN SITOKO</span>
                <h1>Hai, {form.name.split(' ')[0] || 'Teman'}!</h1>
                <p>Kelola profil dan pantau aktivitas belanjamu dari sini.</p>
                <div className="profile-hero-badges">
                  <span><Sparkles size={14} /> Anggota SiTOKO - Serba Ada</span>
                  <span><PackageCheck size={14} /> {completedOrders} pesanan selesai</span>
                </div>
              </div>
            </div>
            {avatarUrl && (
              <button
                type="button"
                className="profile-avatar-remove"
                onClick={removeAvatar}
                disabled={avatarBusy}
              >
                <Trash2 size={15} /> Hapus foto
              </button>
            )}
            <div className="profile-hero-decoration" aria-hidden="true">
              <ShoppingBag size={88} />
            </div>
          </div>

          {message && (
            <div className="profile-success" role="status">
              <CheckCircle2 size={19} />
              <span>{message}</span>
              <button type="button" onClick={() => setMessage('')} aria-label="Tutup">
                <X size={17} />
              </button>
            </div>
          )}

          {error && (
            <div className="profile-error" role="alert">
              <AlertCircle size={19} />
              <span>{error}</span>
              <button type="button" onClick={() => setError('')} aria-label="Tutup">
                <X size={17} />
              </button>
            </div>
          )}

          <div className="profile-content-grid">
          <form onSubmit={handleSubmit} className="profile-form">
            <div className="profile-section-title">
              <span>INFORMASI AKUN</span>
              <strong>Data diri</strong>
            </div>
            <label>
              Nama lengkap
              <span className="profile-input">
                <UserRound size={18} />
                <input name="name" value={form.name} onChange={updateField} required maxLength={255} />
              </span>
            </label>

            <label>
              Email
              <span className="profile-input profile-disabled">
                <Mail size={18} />
                <input value={form.email} disabled />
              </span>
              <small>Email akun belum bisa diubah.</small>
            </label>

            <label>
              Username
              <span className="profile-input">
                <AtSign size={18} />
                <input name="username" value={form.username} onChange={updateField} maxLength={50} placeholder="username kamu" />
              </span>
            </label>

            <div className="profile-phone-section">
              <div className="profile-phone-heading">
                <div>
                  <strong>Nomor HP</strong>
                  <small>Nomor kontak yang dapat dihubungi penjual atau pelanggan.</small>
                </div>
              </div>

              <div className="profile-input">
                <Phone size={18} />
                <input
                  name="phone"
                  type="tel"
                  value={form.phone}
                  onChange={updateField}
                  placeholder="Contoh: 081234567890"
                  maxLength={30}
                />
              </div>
              <button
                type="button"
                className="profile-phone-button"
                onClick={savePhone}
                disabled={busy || !form.phone.trim()}
              >
                {busy ? <LoaderCircle size={16} className="profile-spinner" /> : <Phone size={16} />}
                Simpan Nomor Kontak
              </button>
            </div>

            <label>
              Bio
              <span className="profile-input profile-textarea">
                <FileText size={18} />
                <textarea name="bio" value={form.bio} onChange={updateField} maxLength={1000} placeholder="Ceritakan sedikit tentang dirimu..." rows={4} />
              </span>
            </label>

            <button className="profile-save" type="submit" disabled={saving}>
              <Save size={17} />
              Simpan Perubahan
            </button>
          </form>

          <aside className="profile-sidebar">
          <section className="profile-orders">
            <div className="profile-orders-heading">
              <div>
                <span className="profile-section-kicker">AKTIVITAS BELANJA</span>
                <strong>Pesanan Saya</strong>
              </div>
              <Link to="/orders" aria-label="Lihat semua pesanan"><ArrowRight size={18} /></Link>
            </div>
            {ordersLoading ? (
              <p>Memuat ringkasan pesanan...</p>
            ) : ordersError ? (
              <p role="status">{ordersError}</p>
            ) : orders.length === 0 ? (
              <div className="profile-empty-orders">
                <ShoppingBag size={23} />
                <strong>Belum ada pesanan</strong>
                <span>Produk pilihanmu akan muncul di sini.</span>
                <Link to="/products">Mulai belanja <ArrowRight size={14} /></Link>
              </div>
            ) : (
              orders.slice(0, 4).map((order) => (
                <article key={order.id}>
                  <div>
                    <strong>{order.order_number}</strong>
                    <span>{orderStatusLabels[getOrderStatus(order)]}</span>
                  </div>
                  <strong>Rp{Number(order.grand_total).toLocaleString('id-ID')}</strong>
                </article>
              ))
            )}
            {orders.length > 0 && (
              <Link to="/orders" className="profile-orders-link">
                Buka dashboard pesanan <ArrowRight size={15} />
              </Link>
            )}
          </section>
          <Link to="/customer-service" className="profile-support-link">
            <Headset size={18} />
            <span>
              <strong>Butuh bantuan?</strong>
              <small>Hubungi customer service SiTOKO</small>
            </span>
            <ArrowRight size={17} />
          </Link>
          <div className="profile-tip">
            <span><ShieldCheck size={18} /></span>
            <div>
              <strong>Jaga akun tetap aman</strong>
              <p>Pastikan informasi kontakmu selalu aktif agar penjual mudah menghubungimu.</p>
            </div>
          </div>
          </aside>
          <ProfileAddressManager />
          <ProfileSecurityPanel />
          </div>
        </section>
      </div>

      {confirmOpen && (
        <div
          className="profile-modal-overlay"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget && !saving) {
              setConfirmOpen(false)
            }
          }}
        >
          <section
            className="profile-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="profile-modal-title"
          >
            <button
              className="profile-modal-close"
              type="button"
              onClick={() => setConfirmOpen(false)}
              disabled={saving}
              aria-label="Tutup"
            >
              <X size={19} />
            </button>

            <div className="profile-modal-icon">
              <ShieldCheck size={30} />
            </div>

            <h2 id="profile-modal-title">Konfirmasi Perubahan</h2>
            <p>
              Apakah kamu yakin ingin memperbarui informasi profil?
              Pastikan data yang kamu masukkan sudah benar.
            </p>

            <div className="profile-modal-actions">
              <button
                type="button"
                className="profile-modal-cancel"
                onClick={() => setConfirmOpen(false)}
                disabled={saving}
              >
                Batal
              </button>

              <button
                type="button"
                className="profile-modal-confirm"
                onClick={handleConfirmUpdate}
                disabled={saving}
              >
                {saving ? (
                  <>
                    <LoaderCircle size={17} className="profile-spinner" />
                    Menyimpan...
                  </>
                ) : (
                  <>
                    <CheckCircle2 size={17} />
                    Ya, Perbarui Profil
                  </>
                )}
              </button>
            </div>
          </section>
        </div>
      )}
    </main>
  )
}
