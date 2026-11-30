import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  ArrowLeft, Landmark, Save, RefreshCw, FileImage,
  CheckCircle2, XCircle, Clock, Eye, Download,
  ShieldCheck, AlertCircle,
} from 'lucide-react'
import api from '../lib/api'
import './AdminManualPaymentsPage.css'

const emptyAccount = {
  bank_name: '',
  account_number: '',
  account_holder: '',
}

function formatPrice(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

function formatDate(value) {
  return value
    ? new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(new Date(value))
    : '-'
}

function AdminManualPaymentsPage() {
  const navigate = useNavigate()
  const [account, setAccount] = useState(emptyAccount)
  const [proofs, setProofs] = useState([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [busyProofId, setBusyProofId] = useState(null)
  const [rejectingId, setRejectingId] = useState(null)
  const [rejectReasons, setRejectReasons] = useState({})
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [preview, setPreview] = useState(null)
  const previewUrlRef = useRef(null)

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const [accountResponse, proofResponse] = await Promise.all([
        api.get('/admin/manual-transfers/account'),
        api.get('/admin/manual-transfers/proofs'),
      ])

      setAccount({
        ...emptyAccount,
        ...(accountResponse.data.account || {}),
      })
      setProofs(proofResponse.data.data || [])
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal memuat data transfer manual.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    let active = true

    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/admin/payments/manual', { replace: true })
      return () => { active = false }
    }

    api.get('/user')
      .then(({ data }) => {
        if (!active) return

        if ((data.user ?? data).role !== 'admin') {
          navigate('/')
          return
        }

        loadData()
      })
      .catch((err) => {
        if (!active) return

        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/admin/payments/manual', { replace: true })
        } else {
          setError(err.response?.data?.message || 'Gagal memeriksa hak akses admin.')
          setLoading(false)
        }
      })

    return () => { active = false }
  }, [navigate, loadData])

  useEffect(() => () => {
    if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current)
  }, [])

  const updateAccount = (field, value) => {
    setAccount((current) => ({ ...current, [field]: value }))
  }

  const saveAccount = async (event) => {
    event.preventDefault()
    setSaving(true)
    setError('')
    setNotice('')

    try {
      const { data } = await api.put('/admin/manual-transfers/account', account)
      setAccount({ ...emptyAccount, ...data.account })
      setNotice(data.message || 'Rekening SiTOKO berhasil disimpan.')
    } catch (err) {
      setError(
        err.response?.data?.message
        || Object.values(err.response?.data?.errors || {})[0]?.[0]
        || 'Gagal menyimpan rekening SiTOKO.',
      )
    } finally {
      setSaving(false)
    }
  }

  const openPreview = async (proof) => {
    setError('')
    setNotice('')

    try {
      const { data } = await api.get(
        `/admin/manual-transfers/proofs/${proof.id}/file`,
        { responseType: 'blob' },
      )

      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current)

      const url = URL.createObjectURL(data)
      previewUrlRef.current = url
      setPreview({
        url,
        type: data.type || proof.mime_type || '',
        name: `Bukti transfer #${proof.id}`,
      })
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal membuka file bukti transfer.')
    }
  }

  const closePreview = () => {
    if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current)
    previewUrlRef.current = null
    setPreview(null)
  }

  const approveProof = async (proof) => {
    const confirmed = window.confirm(
      `Setujui bukti transfer pesanan ${proof.payment?.order?.order_number || ''}? Pembayaran akan ditandai lunas.`,
    )
    if (!confirmed) return

    setBusyProofId(proof.id)
    setError('')
    setNotice('')

    try {
      const { data } = await api.post(
        `/admin/manual-transfers/proofs/${proof.id}/approve`,
      )
      setNotice(data.message || 'Bukti transfer berhasil disetujui.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menyetujui bukti transfer.')
    } finally {
      setBusyProofId(null)
    }
  }

  const rejectProof = async (proof) => {
    const reason = (rejectReasons[proof.id] || '').trim()

    if (reason.length < 5) {
      setError('Alasan penolakan minimal 5 karakter.')
      return
    }

    setBusyProofId(proof.id)
    setError('')
    setNotice('')

    try {
      const { data } = await api.post(
        `/admin/manual-transfers/proofs/${proof.id}/reject`,
        { reason },
      )
      setNotice(data.message || 'Bukti transfer berhasil ditolak.')
      setRejectingId(null)
      setRejectReasons((current) => ({ ...current, [proof.id]: '' }))
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal menolak bukti transfer.')
    } finally {
      setBusyProofId(null)
    }
  }

  return (
    <main className="manual-admin-page">
      <div className="manual-admin-shell">
        <header className="manual-admin-top">
          <Link to="/admin/payments"><ArrowLeft size={17} /> Pengaturan pembayaran</Link>
          <div><ShieldCheck size={20} /> SiTOKO <span>ADMINISTRATOR</span></div>
        </header>

        <section className="manual-admin-heading">
          <div>
            <span className="manual-admin-eyebrow">PENGELOLAAN PEMBAYARAN</span>
            <h1>Transfer Manual SiTOKO</h1>
            <p>Atur rekening penerima dan verifikasi bukti pembayaran pembeli.</p>
          </div>
          <button type="button" onClick={loadData} disabled={loading}>
            <RefreshCw size={16} /> Perbarui data
          </button>
        </section>

        {notice && <div className="manual-admin-alert success"><CheckCircle2 size={18} /> {notice}</div>}
        {error && <div className="manual-admin-alert error"><AlertCircle size={18} /> {error}</div>}

        <section className="manual-admin-account">
          <div className="manual-admin-section-title">
            <div className="manual-admin-icon"><Landmark size={22} /></div>
            <div>
              <h2>Rekening penerima SiTOKO</h2>
              <p>Rekening ini digunakan pembeli untuk membayar pesanan, terpisah dari rekening pencairan seller.</p>
            </div>
          </div>

          <form className="manual-admin-account-form" onSubmit={saveAccount}>
            <label>
              Nama bank
              <input
                value={account.bank_name}
                onChange={(event) => updateAccount('bank_name', event.target.value)}
                placeholder="Contoh: Bank BCA"
                maxLength={80}
                required
              />
            </label>
            <label>
              Nomor rekening
              <input
                value={account.account_number}
                onChange={(event) => updateAccount('account_number', event.target.value.replace(/\D/g, ''))}
                placeholder="Masukkan nomor rekening"
                inputMode="numeric"
                minLength={8}
                maxLength={30}
                required
              />
              <small>8–30 digit angka.</small>
            </label>
            <label>
              Nama pemilik rekening
              <input
                value={account.account_holder}
                onChange={(event) => updateAccount('account_holder', event.target.value)}
                placeholder="Nama sesuai rekening"
                maxLength={100}
                required
              />
            </label>
            <button className="manual-admin-save" type="submit" disabled={saving}>
              <Save size={16} /> {saving ? 'Menyimpan...' : 'Simpan rekening'}
            </button>
          </form>
        </section>

        <section className="manual-admin-queue">
          <div className="manual-admin-queue-heading">
            <div>
              <span className="manual-admin-eyebrow">PERLU TINDAKAN</span>
              <h2>Bukti transfer menunggu verifikasi</h2>
              <p>{proofs.length} bukti tampil pada halaman ini.</p>
            </div>
            <div className="manual-admin-pending-count">
              <Clock size={17} /> {proofs.length} pending
            </div>
          </div>

          {loading ? (
            <div className="manual-admin-empty">Memuat antrean pembayaran...</div>
          ) : proofs.length === 0 ? (
            <div className="manual-admin-empty">
              <CheckCircle2 size={28} />
              <strong>Tidak ada bukti yang menunggu</strong>
              <span>Semua bukti transfer yang masuk sudah diproses.</span>
            </div>
          ) : (
            <div className="manual-admin-proof-list">
              {proofs.map((proof) => {
                const payment = proof.payment
                const order = payment?.order
                const buyer = order?.user
                const isBusy = busyProofId === proof.id

                return (
                  <article className="manual-admin-proof" key={proof.id}>
                    <div className="manual-admin-proof-heading">
                      <div>
                        <span className="manual-admin-eyebrow">BUKTI #{proof.id}</span>
                        <h3>{order?.order_number || `Pesanan #${order?.id || '-'}`}</h3>
                      </div>
                      <span className="manual-admin-status pending"><Clock size={13} /> Menunggu</span>
                    </div>

                    <div className="manual-admin-proof-details">
                      <div><span>Pembeli</span><strong>{buyer?.name || proof.uploader?.name || '-'}</strong><small>{buyer?.email || proof.uploader?.email || '-'}</small></div>
                      <div><span>Nominal pembayaran</span><strong>{formatPrice(payment?.amount)}</strong></div>
                      <div><span>Dikirim pada</span><strong>{formatDate(proof.created_at)}</strong></div>
                      <div><span>File</span><strong>{proof.mime_type || 'Dokumen'}</strong><small>{Math.ceil(Number(proof.file_size || 0) / 1024)} KB</small></div>
                    </div>

                    <div className="manual-admin-proof-actions">
                      <button type="button" className="manual-admin-preview" onClick={() => openPreview(proof)}>
                        <Eye size={16} /> Lihat bukti
                      </button>
                      <button
                        type="button"
                        className="manual-admin-approve"
                        onClick={() => approveProof(proof)}
                        disabled={isBusy}
                      >
                        <CheckCircle2 size={16} /> {isBusy ? 'Memproses...' : 'Setujui pembayaran'}
                      </button>
                      <button
                        type="button"
                        className="manual-admin-reject-toggle"
                        onClick={() => setRejectingId(rejectingId === proof.id ? null : proof.id)}
                        disabled={isBusy}
                      >
                        <XCircle size={16} /> Tolak
                      </button>
                    </div>

                    {rejectingId === proof.id && (
                      <div className="manual-admin-reject-form">
                        <label htmlFor={`reject-${proof.id}`}>Alasan penolakan</label>
                        <textarea
                          id={`reject-${proof.id}`}
                          rows={3}
                          minLength={5}
                          maxLength={500}
                          value={rejectReasons[proof.id] || ''}
                          onChange={(event) => setRejectReasons((current) => ({
                            ...current,
                            [proof.id]: event.target.value,
                          }))}
                          placeholder="Contoh: Nominal transfer belum sesuai dengan total pesanan."
                        />
                        <div>
                          <button type="button" onClick={() => setRejectingId(null)}>Batal</button>
                          <button
                            type="button"
                            onClick={() => rejectProof(proof)}
                            disabled={isBusy || (rejectReasons[proof.id] || '').trim().length < 5}
                          >
                            {isBusy ? 'Memproses...' : 'Konfirmasi penolakan'}
                          </button>
                        </div>
                      </div>
                    )}
                  </article>
                )
              })}
            </div>
          )}
        </section>

        <footer className="manual-admin-footer">
          <ShieldCheck size={17} />
          Menyetujui bukti akan menandai pembayaran lunas. Periksa nominal dan rekening tujuan sebelum menyetujui.
        </footer>
      </div>

      {preview && (
        <div className="manual-admin-modal" role="dialog" aria-modal="true" aria-label="Pratinjau bukti transfer">
          <div className="manual-admin-modal-card">
            <div className="manual-admin-modal-heading">
              <strong><FileImage size={18} /> {preview.name}</strong>
              <button type="button" onClick={closePreview}><XCircle size={19} /> Tutup</button>
            </div>
            {preview.type.startsWith('image/') ? (
              <img src={preview.url} alt={preview.name} />
            ) : preview.type === 'application/pdf' ? (
              <iframe src={preview.url} title={preview.name} />
            ) : (
              <div className="manual-admin-empty">
                <Download size={25} />
                <a href={preview.url} download={preview.name}>Unduh file bukti</a>
              </div>
            )}
          </div>
        </div>
      )}
    </main>
  )
}

export default AdminManualPaymentsPage
