import { useEffect, useState } from 'react'
import {
  Store, RefreshCw, CheckCircle2, XCircle,
  Clock3, ChevronLeft, ChevronRight, LoaderCircle
} from 'lucide-react'
import api from '../lib/api'
import './AdminApprovalsPanel.css'

const filters = [
  { value: 'all', label: 'Semua' },
  { value: 'pending', label: 'Menunggu', icon: Clock3 },
  { value: 'active', label: 'Disetujui', icon: CheckCircle2 },
  { value: 'rejected', label: 'Ditolak', icon: XCircle },
]

export default function AdminApprovalsPanel() {
  const [status, setStatus] = useState('pending')
  const [shops, setShops] = useState([])
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [processing, setProcessing] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const loadShops = async () => {
    setLoading(true)
    setError('')
    try {
      const { data } = await api.get('/admin/shops', {
        params: { status, page },
      })
      setShops(data.data || [])
      setPagination({
        current_page: data.current_page || 1,
        last_page: data.last_page || 1,
        total: data.total || 0,
      })
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal memuat pengajuan toko.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    let active = true

    api.get('/admin/shops', {
      params: { status, page },
    }).then(({ data }) => {
      if (!active) return
      setShops(data.data || [])
      setPagination({
        current_page: data.current_page || 1,
        last_page: data.last_page || 1,
        total: data.total || 0,
      })
      setLoading(false)
    }).catch((err) => {
      if (!active) return
      setError(err.response?.data?.message || 'Gagal memuat pengajuan toko.')
      setLoading(false)
    })

    return () => {
      active = false
    }
  }, [status, page])

  const changeStatus = (value) => {
    setLoading(true)
    setStatus(value)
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
      await loadShops()
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menyetujui toko.')
    } finally {
      setProcessing(null)
    }
  }

  const rejectShop = async (shop) => {
    const reason = window.prompt(
      `Alasan penolakan toko "${shop.name}" (minimal 10 karakter):`
    )
    if (reason === null) return
    if (reason.trim().length < 10) {
      setError('Alasan penolakan minimal 10 karakter.')
      return
    }
    if (!window.confirm(`Tolak pengajuan toko "${shop.name}"?`)) return

    setProcessing(shop.id)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post(`/admin/shops/${shop.id}/reject`, {
        reason: reason.trim(),
      })
      setNotice(data.message || 'Pengajuan toko ditolak.')
      await loadShops()
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menolak toko.')
    } finally {
      setProcessing(null)
    }
  }

  const storageBase = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/api\/?$/, '')

  return (
    <div className="approval-panel">
      <div className="approval-toolbar">
        <div className="approval-filters">
          {filters.map(({ value, label, icon: Icon }) => (
            <button
              key={value}
              className={status === value ? 'selected' : ''}
              onClick={() => changeStatus(value)}
            >
              {Icon && <Icon size={15} />}
              {label}
            </button>
          ))}
        </div>
        <button className="approval-refresh" onClick={loadShops} disabled={loading}>
          <RefreshCw size={15} /> Perbarui
        </button>
      </div>

      {notice && <div className="approval-notice">{notice}</div>}
      {error && <div className="approval-error">{error}</div>}

      {loading ? (
        <div className="approval-empty">
          <LoaderCircle className="approval-spinner" size={24} />
          Memuat data toko...
        </div>
      ) : shops.length === 0 ? (
        <div className="approval-empty">
          <Store size={25} />
          Belum ada toko pada kategori ini.
        </div>
      ) : (
        <div className="approval-list">
          {shops.map(shop => (
            <article className="approval-row" key={shop.id}>
              <div className="approval-shop-icon">
                {shop.logo
                  ? <img src={`${storageBase}/storage/${shop.logo}`} alt="" />
                  : <Store size={20} />}
              </div>

              <div className="approval-shop-info">
                <strong>{shop.name}</strong>
                <span>{shop.user?.name || 'Pemilik tidak diketahui'} · {shop.user?.email || '-'}</span>
                <small>
                  Diajukan: {shop.created_at
                    ? new Date(shop.created_at).toLocaleDateString('id-ID')
                    : '-'}
                </small>
                {shop.status === 'rejected' && shop.rejection_reason && (
                  <small className="approval-reason">Alasan: {shop.rejection_reason}</small>
                )}
              </div>

              <div className="approval-row-side">
                <span className={`approval-status ${shop.status}`}>
                  {shop.status === 'pending' ? 'Menunggu'
                    : shop.status === 'active' ? 'Disetujui'
                      : shop.status === 'suspended' ? 'Ditangguhkan' : 'Ditolak'}
                </span>

                {shop.status === 'pending' && (
                  <div className="approval-actions">
                    <button
                      className="reject"
                      disabled={processing === shop.id}
                      onClick={() => rejectShop(shop)}
                    >
                      Tolak
                    </button>
                    <button
                      className="approve"
                      disabled={processing === shop.id}
                      onClick={() => approveShop(shop)}
                    >
                      {processing === shop.id
                        ? <LoaderCircle size={14} className="approval-spinner" />
                        : <CheckCircle2 size={14} />}
                      Setujui
                    </button>
                  </div>
                )}
              </div>
            </article>
          ))}
        </div>
      )}

      {!loading && pagination.last_page > 1 && (
        <div className="approval-pagination">
          <button disabled={page <= 1} onClick={() => {
            setLoading(true)
            setPage(p => p - 1)
          }}>
            <ChevronLeft size={16} /> Sebelumnya
          </button>
          <span>{pagination.current_page} / {pagination.last_page}</span>
          <button disabled={page >= pagination.last_page} onClick={() => {
            setLoading(true)
            setPage(p => p + 1)
          }}>
            Berikutnya <ChevronRight size={16} />
          </button>
        </div>
      )}

      <small className="approval-total">Total toko: {pagination.total}</small>
    </div>
  )
}
