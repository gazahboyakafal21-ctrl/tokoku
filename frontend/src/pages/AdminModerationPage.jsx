import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  ArrowLeft, Ban, CheckCircle, FileText, RefreshCw, ShieldCheck, Store, UserRound,
} from 'lucide-react'
import api from '../lib/api'
import './AdminModerationPage.css'
import AdminApprovalsPanel from './AdminApprovalsPanel.jsx'

export default function AdminModerationPage() {
  const navigate = useNavigate()
  const [tab, setTab] = useState('users')
  const [users, setUsers] = useState([])
  const [shops, setShops] = useState([])
  const [appeals, setAppeals] = useState([])
  const [appealPage, setAppealPage] = useState(1)
  const [appealPagination, setAppealPagination] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [reasonTemplates, setReasonTemplates] = useState({ users: {}, shops: {} })
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [suspensionDialog, setSuspensionDialog] = useState(null)
  const [reasonCode, setReasonCode] = useState('')
  const [reasonDetail, setReasonDetail] = useState('')

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const [u, s, a, r] = await Promise.all([
        api.get('/admin/moderation/users'),
        api.get('/admin/moderation/shops'),
        api.get('/admin/moderation/appeals', { params: { page: appealPage } }),
        api.get('/admin/moderation/reason-templates'),
      ])
      setUsers(u.data.data || [])
      setShops(s.data.data || [])
      setAppeals(a.data.data || [])
      setAppealPagination({
        current_page: a.data.current_page || appealPage,
        last_page: a.data.last_page || 1,
        total: a.data.total || 0,
      })
      setReasonTemplates(r.data || { users: {}, shops: {} })
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal memuat data moderasi.')
    } finally {
      setLoading(false)
    }
  }, [appealPage])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/admin/moderation')
      return
    }
    api.get('/user').then(({ data }) => {
      if ((data.user ?? data).role !== 'admin') navigate('/')
      else loadData()
    }).catch((err) => {
      if (err.response?.status === 401) {
        sessionStorage.removeItem('tokoku_token')
        navigate('/auth?redirect=/admin/moderation', { replace: true })
      } else {
        setError(err.response?.data?.message || 'Gagal memeriksa hak akses administrator.')
        setLoading(false)
      }
    })
  }, [loadData, navigate])

  const moderate = async (type, item, action, reason = null) => {
    if (action === 'suspend' && !reason) {
      setError('')
      setReasonCode('')
      setReasonDetail('')
      setSuspensionDialog({ type, item })
      return
    }

    const targetName = type === 'users' ? 'akun' : 'toko'
    if (!window.confirm(`${action === 'suspend' ? 'Tangguhkan' : 'Pulihkan'} ${targetName} "${item.name}"?`)) return

    const key = `${type}-${item.id}`
    setBusy(key)
    setNotice('')
    setError('')

    try {
      const url = `/admin/moderation/${type}/${item.id}/${action}`
      const { data } = await api.post(url, action === 'suspend' ? reason : {})
      setSuspensionDialog(null)
      setNotice(data.message)
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Tindakan gagal diproses.')
    } finally {
      setBusy(null)
    }
  }

  const submitSuspension = (event) => {
    event.preventDefault()
    if (!suspensionDialog || !reasonCode) return

    if (reasonCode === 'other' && reasonDetail.trim().length < 10) {
      setError('Tambahkan rincian minimal 10 karakter untuk alasan lainnya.')
      return
    }

    const reason = {
      reason_code: reasonCode,
      reason_detail: reasonDetail.trim() || null,
    }
    moderate(suspensionDialog.type, suspensionDialog.item, 'suspend', reason)
  }

  const items = tab === 'users' ? users : shops

  return (
    <main className="moderation-page">
      <header className="moderation-top">
        <Link to="/"><ArrowLeft size={17} /> Beranda</Link>
        <strong><ShieldCheck size={20} /> SiTOKO - Serba Ada Admin</strong>
      </header>

      <section className="moderation-content">
        <div className="moderation-heading">
          <div>
            <span>PANEL ADMINISTRATOR</span>
            <h1>Manajemen Pengguna & Toko</h1>
            <p>Kelola akun dan aktivitas toko di SiTOKO - Serba Ada.</p>
          </div>
          <button onClick={loadData} disabled={loading}><RefreshCw size={16} /> Perbarui</button>
        </div>

        <div className="moderation-tabs">
          <button className={tab === 'users' ? 'active' : ''} onClick={() => setTab('users')}>
            <UserRound size={17} /> Pengguna ({users.length})
          </button>
          <button className={tab === 'shops' ? 'active' : ''} onClick={() => setTab('shops')}>
            <Store size={17} /> Toko ({shops.length})
          </button>
          <button className={tab === 'approvals' ? 'active' : ''} onClick={() => setTab('approvals')}>
            <ShieldCheck size={17} /> Persetujuan
          </button>
          <button className={tab === 'appeals' ? 'active' : ''} onClick={() => setTab('appeals')}>
            <FileText size={17} /> Sanggahan ({appealPagination.total})
          </button>
        </div>

        {notice && <div className="moderation-notice">{notice}</div>}
        {error && <div className="moderation-error">{error}</div>}

        {tab === 'approvals' ? (
          <AdminApprovalsPanel />
        ) : tab === 'appeals' ? (
          loading ? <p className="moderation-empty">Memuat sanggahan...</p> :
            appeals.length === 0 ? <p className="moderation-empty">Belum ada sanggahan.</p> :
              <>
              <div className="moderation-list">
                {appeals.map((appeal) => (
                  <article className="moderation-card appeal-card" key={appeal.id}>
                    <div className="moderation-card-top">
                      <div className="moderation-avatar">
                        {appeal.target_type === 'shop' ? <Store /> : <UserRound />}
                      </div>
                      <div className="moderation-info">
                        <h3>Permintaan pembukaan {appeal.target_type === 'shop' ? 'toko' : 'akun'}</h3>
                        <p>{appeal.user?.name || 'Pengguna'} · {appeal.user?.email || '-'}</p>
                        {appeal.shop && <small>Toko: {appeal.shop.name} · sitoko.id/{appeal.shop.slug}</small>}
                      </div>
                      <span className={`moderation-status ${appeal.status === 'submitted' ? 'pending' : ''}`}>
                        {appeal.status === 'submitted'
                          ? 'Menunggu tindak lanjut'
                          : appeal.status === 'resolved'
                            ? appeal.target_type === 'shop' ? 'Toko dipulihkan' : 'Akun dipulihkan'
                            : `Status: ${appeal.status}`}
                      </span>
                    </div>
                    <div className="moderation-reason">
                      <strong>Alasan penangguhan</strong>
                      <p>{appeal.suspension_reason || 'Alasan tidak dicantumkan.'}</p>
                    </div>
                    <div className="appeal-message">
                      <strong>Isi sanggahan</strong>
                      <p>{appeal.message}</p>
                    </div>
                    <small className="appeal-submitted-at">
                      Dikirim {new Date(appeal.created_at).toLocaleString('id-ID')}
                    </small>
                    <p className="appeal-manual-follow-up">
                      {appeal.status === 'submitted'
                        ? 'Permohonan tercatat. Tindak lanjut dilakukan manual oleh administrator.'
                        : appeal.status === 'resolved'
                          ? 'Permohonan selesai karena status penangguhan telah dipulihkan.'
                          : 'Status permohonan telah diperbarui administrator.'}
                    </p>
                  </article>
                ))}
              </div>
              {appealPagination.last_page > 1 && (
                <nav className="appeal-pagination" aria-label="Halaman daftar sanggahan">
                  <span>{appealPagination.total} permohonan tercatat</span>
                  <div>
                    <button
                      type="button"
                      disabled={appealPagination.current_page <= 1}
                      onClick={() => setAppealPage((current) => Math.max(1, current - 1))}
                    >
                      Sebelumnya
                    </button>
                    <strong>{appealPagination.current_page} / {appealPagination.last_page}</strong>
                    <button
                      type="button"
                      disabled={appealPagination.current_page >= appealPagination.last_page}
                      onClick={() => setAppealPage((current) => Math.min(appealPagination.last_page, current + 1))}
                    >
                      Berikutnya
                    </button>
                  </div>
                </nav>
              )}
              </>
        ) : loading ? (
          <p className="moderation-empty">Memuat data...</p>
        ) : items.length === 0 ? (
          <p className="moderation-empty">Belum ada data.</p>
        ) : (
          <div className="moderation-list">
            {items.map(item => {
              const suspended = Boolean(item.suspended_at)
              const status = item.status
              const key = `${tab}-${item.id}`

              return (
                <article className="moderation-card" key={item.id}>
                  <div className="moderation-card-top">
                    <div className="moderation-avatar">
                      {tab === 'users' ? <UserRound /> : <Store />}
                    </div>
                    <div className="moderation-info">
                      <h3>{item.name}</h3>
                      <p>{tab === 'users' ? item.email : `sitoko.id/${item.slug}`}</p>
                      <small>{tab === 'users' ? `Peran: ${item.role}` : `Pemilik: ${item.user?.name || '-'}`}</small>
                    </div>
                    <span className={`moderation-status ${suspended ? 'suspended' : status}`}>
                      {suspended ? 'Ditangguhkan' : status === 'active' ? 'Aktif' : status === 'pending' ? 'Menunggu' : status}
                    </span>
                  </div>

                  {suspended && item.suspension_reason && (
                    <div className="moderation-reason">
                      <strong>Alasan penangguhan</strong>
                      <p>{item.suspension_reason}</p>
                    </div>
                  )}

                  {tab === 'users' && item.shop && (
                    <p className="moderation-shop">Toko: {item.shop.name} · {item.shop.status}</p>
                  )}

                  {tab === 'shops' && item.suspended_due_to_user && (
                    <p className="moderation-shop">Penangguhan mengikuti akun pemilik.</p>
                  )}

                  <div className="moderation-actions">
                    {suspended ? (
                      <button
                        className="restore"
                        disabled={busy === key || (tab === 'shops' && item.suspended_due_to_user)}
                        title={tab === 'shops' && item.suspended_due_to_user
                          ? 'Pulihkan akun pemilik terlebih dahulu.'
                          : undefined}
                        onClick={() => moderate(tab, item, 'restore')}>
                        <CheckCircle size={16} />
                        {tab === 'shops' && item.suspended_due_to_user
                          ? 'Pulihkan akun pemilik'
                          : 'Pulihkan'}
                      </button>
                    ) : (
                      <button className="suspend" disabled={busy === key || (tab === 'users' && item.role !== 'member') || (tab === 'shops' && item.status !== 'active')}
                        onClick={() => moderate(tab, item, 'suspend')}>
                        <Ban size={16} /> Tangguhkan
                      </button>
                    )}
                  </div>
                </article>
              )
            })}
          </div>
        )}

        {suspensionDialog && (
          <div className="moderation-modal-backdrop">
            <section
              className="moderation-modal"
              role="dialog"
              aria-modal="true"
              aria-labelledby="suspension-dialog-title"
            >
              <div className="moderation-modal-heading">
                <div>
                  <span>PILIH ALASAN</span>
                  <h2 id="suspension-dialog-title">
                    Tangguhkan {suspensionDialog.type === 'users' ? 'akun' : 'toko'}
                  </h2>
                </div>
                <button
                  type="button"
                  className="moderation-modal-close"
                  onClick={() => setSuspensionDialog(null)}
                  aria-label="Tutup formulir penangguhan"
                >
                  ×
                </button>
              </div>
              <p className="moderation-modal-target">{suspensionDialog.item.name}</p>
              <form onSubmit={submitSuspension}>
                <label>
                  Alasan penangguhan
                  <select
                    value={reasonCode}
                    onChange={(event) => setReasonCode(event.target.value)}
                    required
                  >
                    <option value="">Pilih alasan yang paling sesuai</option>
                    {Object.entries(reasonTemplates[suspensionDialog.type] || {}).map(([code, label]) => (
                      <option key={code} value={code}>{label}</option>
                    ))}
                  </select>
                </label>
                <label>
                  Rincian admin {reasonCode === 'other' ? '(wajib)' : '(opsional)'}
                  <textarea
                    value={reasonDetail}
                    onChange={(event) => setReasonDetail(event.target.value)}
                    minLength={reasonDetail ? 10 : undefined}
                    maxLength={1000}
                    rows={4}
                    required={reasonCode === 'other'}
                    placeholder="Tambahkan konteks atau bukti spesifik (minimal 10 karakter jika diisi)."
                  />
                </label>
                <div className="moderation-modal-actions">
                  <button type="button" onClick={() => setSuspensionDialog(null)}>Batal</button>
                  <button type="submit" className="suspend" disabled={busy === `${suspensionDialog.type}-${suspensionDialog.item.id}`}>
                    Tangguhkan
                  </button>
                </div>
              </form>
            </section>
          </div>
        )}
      </section>
    </main>
  )
}
