import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  Store, ArrowLeft, RefreshCw, CheckCircle2, XCircle,
  Clock3, LoaderCircle, ShieldCheck, ChevronLeft, ChevronRight
} from 'lucide-react'
import api from '../lib/api'
import './AdminShopsPage.css'

const tabs = [
  { value: 'pending', label: 'Menunggu', icon: Clock3 },
  { value: 'active', label: 'Disetujui', icon: CheckCircle2 },
  { value: 'rejected', label: 'Ditolak', icon: XCircle },
]

function AdminShopsPage() {
  const navigate = useNavigate()
  const [loading, setLoading] = useState(true)
  const [processing, setProcessing] = useState(null)
  const [shops, setShops] = useState([])
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [reasons, setReasons] = useState({})
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const loadShops = useCallback(async (selectedStatus = status, selectedPage = page) => {
    setLoading(true)
    setError('')

    try {
      const { data } = await api.get('/admin/shops', {
        params: { status: selectedStatus, page: selectedPage },
      })

      setShops(data.data || [])
      setPagination({
        current_page: data.current_page || 1,
        last_page: data.last_page || 1,
        total: data.total || 0,
      })
    } catch (err) {
      if (err.response?.status === 401) {
        sessionStorage.removeItem('tokoku_token')
        navigate('/auth?redirect=/admin/shops', { replace: true })
        return
      }

      setError(
        err.response?.status === 403
          ? 'Akun ini tidak memiliki akses administrator.'
          : err.response?.data?.message || 'Gagal memuat daftar toko.'
      )
    } finally {
      setLoading(false)
    }
  }, [navigate, page, status])

  useEffect(() => {
    let mounted = true

    const checkAdmin = async () => {
      try {
        const { data } = await api.get('/user')
        const user = data.user ?? data

        if (!mounted) return

        if (user.role !== 'admin') {
          setError('Akses ditolak. Halaman ini hanya untuk administrator.')
          setLoading(false)
          return
        }

        await loadShops(status, page)
      } catch (err) {
        if (!mounted) return

        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/admin/shops', { replace: true })
        } else {
          setError('Gagal memeriksa hak akses administrator.')
          setLoading(false)
        }
      }
    }

    checkAdmin()

    return () => {
      mounted = false
    }
  }, [navigate, loadShops, status, page])

  const changeTab = (nextStatus) => {
    setStatus(nextStatus)
    setPage(1)
    setNotice('')
    setError('')
  }

  const approveShop = async (shop) => {
    if (!window.confirm(`Setujui toko "${shop.name}"?`)) return

    setProcessing(shop.id)
    setError('')
    setNotice('')

    try {
      const { data } = await api.post(`/admin/shops/${shop.id}/approve`)
      setNotice(data.message || 'Toko berhasil disetujui.')
      await loadShops(status, page)
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menyetujui toko.')
    } finally {
      setProcessing(null)
    }
  }

  const rejectShop = async (shop) => {
    const reason = (reasons[shop.id] || '').trim()

    if (reason.length < 10) {
      setError(`Alasan penolakan toko "${shop.name}" minimal 10 karakter.`)
      return
    }

    if (!window.confirm(`Tolak pengajuan toko "${shop.name}"?`)) return

    setProcessing(shop.id)
    setError('')
    setNotice('')

    try {
      const { data } = await api.post(`/admin/shops/${shop.id}/reject`, { reason })
      setNotice(data.message || 'Pengajuan toko ditolak.')
      setReasons((current) => ({ ...current, [shop.id]: '' }))
      await loadShops(status, page)
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menolak pengajuan toko.')
    } finally {
      setProcessing(null)
    }
  }

  const storageBase = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/api\/?$/, '')

  return (
    <main className="admin-page">
      <header className="admin-topbar">
        <Link to="/" className="admin-back"><ArrowLeft size={17} /> Beranda</Link>
        <div className="admin-brand"><ShieldCheck size={20} /> SiTOKO - Serba Ada Admin</div>
      </header>

      <section className="admin-content">
        <div className="admin-heading">
          <div>
            <span className="admin-eyebrow">PANEL ADMINISTRATOR</span>
            <h1>Persetujuan Toko</h1>
            <p>Periksa pengajuan toko sebelum penjual mulai berjualan di SiTOKO - Serba Ada.</p>
          </div>
          <button
            className="admin-refresh"
            onClick={() => loadShops(status, page)}
            disabled={loading}
          >
            <RefreshCw size={16} /> Perbarui
          </button>
        </div>

        <div className="admin-tabs">
          {tabs.map(({ value, label, icon: Icon }) => (
            <button
              key={value}
              className={`admin-tab ${status === value ? 'selected' : ''}`}
              onClick={() => changeTab(value)}
            >
              <Icon size={17} /> {label}
            </button>
          ))}
        </div>

        {notice && <div className="admin-notice">{notice}</div>}
        {error && <div className="admin-error">{error}</div>}

        {loading ? (
          <div className="admin-loading">
            <LoaderCircle size={30} className="admin-spinner" />
            <p>Memuat pengajuan toko...</p>
          </div>
        ) : shops.length === 0 ? (
          <div className="admin-empty">
            <Store size={35} />
            <h3>Belum ada pengajuan toko</h3>
            <p>Daftar toko pada kategori ini akan muncul di sini.</p>
          </div>
        ) : (
          <div className="admin-shop-list">
            {shops.map((shop) => (
              <article className="admin-shop-card" key={shop.id}>
                <div className="admin-shop-header">
                  <div className="admin-shop-logo">
                    {shop.logo
                      ? <img src={`${storageBase}/storage/${shop.logo}`} alt={`Logo ${shop.name}`} />
                      : <Store size={27} />}
                  </div>
                  <div className="admin-shop-title">
                    <h2>{shop.name}</h2>
                    <span>sitoko.id/{shop.slug}</span>
                  </div>
                  <span className={`admin-status status-${shop.status}`}>
                    {shop.suspended_at || shop.status === 'suspended'
                      ? 'Ditangguhkan'
                      : shop.status === 'pending'
                        ? 'Menunggu'
                        : shop.status === 'active'
                          ? 'Disetujui'
                          : 'Ditolak'}
                  </span>
                </div>

                <div className="admin-shop-info">
                  <div>
                    <span className="admin-info-label">Pemilik toko</span>
                    <strong>{shop.user?.name || 'Tidak diketahui'}</strong>
                    <span>{shop.user?.email || '-'}</span>
                  </div>
                  <div>
                    <span className="admin-info-label">Tanggal pengajuan</span>
                    <strong>
                      {shop.created_at
                        ? new Date(shop.created_at).toLocaleString('id-ID')
                        : '-'}
                    </strong>
                  </div>
                </div>

                {shop.description && (
                  <div className="admin-shop-description">
                    <span className="admin-info-label">Deskripsi toko</span>
                    <p>{shop.description}</p>
                  </div>
                )}

                {shop.status === 'rejected' && shop.rejection_reason && (
                  <div className="admin-rejection-note">
                    <strong>Alasan penolakan</strong>
                    <p>{shop.rejection_reason}</p>
                  </div>
                )}

                {shop.status === 'pending' && (
                  <div className="admin-review-actions">
                    <label>
                      Alasan penolakan
                      <textarea
                        rows="2"
                        value={reasons[shop.id] || ''}
                        onChange={(event) => setReasons((current) => ({
                          ...current,
                          [shop.id]: event.target.value,
                        }))}
                        placeholder="Isi alasan jika pengajuan toko ditolak (minimal 10 karakter)..."
                      />
                    </label>

                    <div className="admin-action-buttons">
                      <button
                        className="admin-reject-button"
                        onClick={() => rejectShop(shop)}
                        disabled={processing === shop.id}
                      >
                        <XCircle size={16} /> Tolak
                      </button>
                      <button
                        className="admin-approve-button"
                        onClick={() => approveShop(shop)}
                        disabled={processing === shop.id}
                      >
                        {processing === shop.id
                          ? <LoaderCircle size={16} className="admin-spinner" />
                          : <CheckCircle2 size={16} />}
                        Setujui toko
                      </button>
                    </div>
                  </div>
                )}
              </article>
            ))}
          </div>
        )}

        {!loading && pagination.last_page > 1 && (
          <div className="admin-pagination">
            <button
              disabled={page <= 1}
              onClick={() => setPage((current) => current - 1)}
            >
              <ChevronLeft size={17} /> Sebelumnya
            </button>
            <span>Halaman {pagination.current_page} dari {pagination.last_page}</span>
            <button
              disabled={page >= pagination.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              Berikutnya <ChevronRight size={17} />
            </button>
          </div>
        )}

        <p className="admin-total">Total toko dalam kategori ini: {pagination.total}</p>
      </section>
    </main>
  )
}

export default AdminShopsPage
