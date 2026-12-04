import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  ArrowLeft, CreditCard, Plus, RefreshCw, ShieldCheck,
  CheckCircle, XCircle, Clock, Eye, EyeOff, Trash2
} from 'lucide-react'
import api from '../lib/api'
import './AdminPaymentSettingsPage.css'

const emptyForm = {
  provider: '',
  display_name: '',
  environment: 'sandbox',
  credentials: [
    { key: 'server_key', value: '' },
    { key: 'client_key', value: '' },
  ],
  payment_methods: [],
}

const methodOptions = [
  'virtual_account',
  'ewallet',
  'qris',
  'credit_card',
  'retail_outlet',
]

export default function AdminPaymentSettingsPage() {
  const navigate = useNavigate()
  const [gateways, setGateways] = useState([])
  const [audits, setAudits] = useState([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState(emptyForm)
  const [editing, setEditing] = useState(null)
  const [visibleSecrets, setVisibleSecrets] = useState({})
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const [gatewayResponse, auditResponse] = await Promise.all([
        api.get('/admin/payment-gateways'),
        api.get('/admin/payment-gateways/audits'),
      ])

      setGateways(gatewayResponse.data.gateways || [])
      setAudits(auditResponse.data.data || [])
    } catch (err) {
      setError(err.response?.data?.message || 'Gagal memuat pengaturan pembayaran.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/admin/payments', { replace: true })
      return
    }

    api.get('/user')
      .then(({ data }) => {
        if ((data.user ?? data).role !== 'admin') {
          navigate('/')
          return
        }
        loadData()
      })
      .catch((err) => {
        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/admin/payments', { replace: true })
        } else {
          setError(err.response?.data?.message || 'Gagal memeriksa hak akses administrator.')
          setLoading(false)
        }
      })
  }, [navigate, loadData])

  const openCreate = () => {
    setEditing(null)
    setForm(emptyForm)
    setShowForm(true)
    setNotice('')
    setError('')
  }

  const openEdit = (gateway) => {
    setEditing(gateway)
    setForm({
      ...emptyForm,
      provider: gateway.provider,
      display_name: gateway.display_name,
      environment: gateway.environment,
      payment_methods: gateway.payment_methods || [],
      credentials: gateway.provider === 'midtrans'
        ? [
          { key: 'server_key', value: '' },
          { key: 'client_key', value: '' },
        ]
        : [{ key: '', value: '' }],
    })
    setShowForm(true)
    setNotice('')
    setError('')
  }

  const updateCredential = (index, field, value) => {
    setForm(current => ({
      ...current,
      credentials: current.credentials.map((item, i) =>
        i === index ? { ...item, [field]: value } : item
      ),
    }))
  }

  const updateProvider = (value) => {
    const isMidtrans = value.trim().toLowerCase() === 'midtrans'
    setForm(current => ({
      ...current,
      provider: value,
      credentials: isMidtrans
        ? [
          { key: 'server_key', value: '' },
          { key: 'client_key', value: '' },
        ]
        : [{ key: '', value: '' }],
    }))
  }

  const toggleMethod = (method) => {
    setForm(current => ({
      ...current,
      payment_methods: current.payment_methods.includes(method)
        ? current.payment_methods.filter(item => item !== method)
        : [...current.payment_methods, method],
    }))
  }

  const saveGateway = async (event) => {
    event.preventDefault()
    setError('')
    setNotice('')

    const isMidtrans = form.provider.trim().toLowerCase() === 'midtrans'
    const credentials = Object.fromEntries(
      form.credentials
        .map((item, index) => ({
          key: isMidtrans && index === 0 ? 'server_key' : item.key.trim(),
          value: item.value.trim(),
        }))
        .filter(item => item.key && item.value)
        .map(item => [item.key, item.value])
    )

    if (isMidtrans && (!credentials.server_key || !credentials.client_key) && (
      !editing
      || (!editing.server_key_configured && !credentials.server_key)
      || (!editing.client_key_configured && !credentials.client_key)
    )) {
      setError('Isi Server Key dan Client Key Midtrans agar pembayaran dapat dilakukan di halaman SiTOKO.')
      return
    }

    setSaving(true)

    try {
      const payload = {
        display_name: form.display_name,
        environment: form.environment,
        payment_methods: form.payment_methods,
        credentials,
      }

      if (editing) {
        await api.put(`/admin/payment-gateways/${editing.id}`, payload)
        setNotice(credentials.server_key || credentials.client_key
          ? 'Konfigurasi gateway berhasil diperbarui. Aktifkan kembali gateway setelah kredensial diubah.'
          : 'Konfigurasi gateway berhasil diperbarui.')
      } else {
        await api.post('/admin/payment-gateways', {
          ...payload,
          provider: form.provider.trim().toLowerCase(),
        })
        setNotice('Gateway berhasil ditambahkan.')
      }

      setShowForm(false)
      setForm(emptyForm)
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Konfigurasi gagal disimpan.')
    } finally {
      setSaving(false)
    }
  }

  const toggleGateway = async (gateway) => {
    const nextActive = !gateway.is_active

    if (!window.confirm(
      `${nextActive ? 'Aktifkan' : 'Nonaktifkan'} gateway ${gateway.display_name}?`
    )) return

    setError('')
    setNotice('')

    try {
      const { data } = await api.put(`/admin/payment-gateways/${gateway.id}`, {
        is_active: nextActive,
      })
      setNotice(data.message || 'Status gateway berhasil diperbarui.')
      await loadData()
    } catch (err) {
      setError(err.response?.data?.message || 'Status gateway gagal diperbarui.')
    }
  }

  const formatDate = (value) => {
    if (!value) return '-'
    return new Date(value).toLocaleString('id-ID', {
      dateStyle: 'medium',
      timeStyle: 'short',
    })
  }

  const isMidtrans = form.provider.trim().toLowerCase() === 'midtrans'

  return (
    <main className="payment-admin-page">
      <header className="payment-admin-top">
        <Link to="/"><ArrowLeft size={17} /> Kembali</Link>
        <strong><ShieldCheck size={20} /> SiTOKO - Serba Ada Admin</strong>
        <Link className="payment-manual-admin-link" to="/admin/payments/manual">
          <Clock size={16} /> Persetujuan Transfer
        </Link>
      </header>

      <section className="payment-admin-content">
        <div className="payment-admin-heading">
          <div>
            <span>PANEL ADMINISTRATOR</span>
            <h1>Pengaturan Pembayaran</h1>
            <p>Kelola penyedia pembayaran dan konfigurasi gateway SiTOKO - Serba Ada.</p>
          </div>
          <button className="payment-refresh" onClick={loadData} disabled={loading}>
            <RefreshCw size={16} /> Perbarui
          </button>
        </div>

        {notice && <div className="payment-notice"><CheckCircle size={17} /> {notice}</div>}
        {error && <div className="payment-error"><XCircle size={17} /> {error}</div>}

        <section className="payment-section">
          <div className="payment-section-heading">
            <div>
              <h2>Payment Gateway</h2>
              <p>{gateways.length} konfigurasi terdaftar</p>
            </div>
            <button className="payment-primary-button" onClick={openCreate}>
              <Plus size={17} /> Tambah Gateway
            </button>
          </div>

          {loading ? (
            <div className="payment-empty">Memuat konfigurasi...</div>
          ) : gateways.length === 0 ? (
            <div className="payment-empty">
              <CreditCard size={30} />
              <strong>Belum ada payment gateway</strong>
              <span>Tambahkan penyedia pembayaran untuk mulai mengatur integrasi.</span>
            </div>
          ) : (
            <div className="payment-gateway-list">
              {gateways.map(gateway => (
                <article className="payment-gateway-card" key={gateway.id}>
                  <div className="payment-gateway-icon"><CreditCard size={23} /></div>
                  <div className="payment-gateway-info">
                    <div className="payment-gateway-title">
                      <h3>{gateway.display_name}</h3>
                      <span className={`payment-status ${gateway.is_active ? 'active' : 'inactive'}`}>
                        {gateway.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </div>
                    <p>{gateway.provider}</p>
                    <div className="payment-meta">
                      <span>{gateway.environment === 'production' ? 'Production' : 'Sandbox'}</span>
                      <span>•</span>
                      <span>{gateway.provider === 'midtrans'
                        ? gateway.server_key_configured
                          ? 'Server Key tersimpan'
                          : 'Server Key belum diisi'
                        : gateway.credentials_configured
                          ? 'Kredensial tersimpan'
                          : 'Kredensial belum diisi'}</span>
                      <span>•</span>
                      <span>Koneksi: {gateway.connection_status || 'Belum diuji'}</span>
                    </div>
                  </div>
                  <div className="payment-gateway-actions">
                    <button onClick={() => openEdit(gateway)}>Atur</button>
                    <button
                      className={gateway.is_active ? 'deactivate' : 'activate'}
                      onClick={() => toggleGateway(gateway)}
                    >
                      {gateway.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                    </button>
                  </div>
                </article>
              ))}
            </div>
          )}
        </section>

        <section className="payment-section">
          <div className="payment-section-heading">
            <div>
              <h2>Riwayat Aktivitas</h2>
              <p>Catatan perubahan konfigurasi oleh administrator.</p>
            </div>
          </div>

          {loading ? (
            <div className="payment-empty">Memuat riwayat...</div>
          ) : audits.length === 0 ? (
            <div className="payment-empty">Belum ada aktivitas konfigurasi.</div>
          ) : (
            <div className="payment-audit-list">
              {audits.map(audit => (
                <div className="payment-audit-item" key={audit.id}>
                  <div className="payment-audit-icon"><Clock size={17} /></div>
                  <div>
                    <strong>{audit.action}</strong>
                    <p>{audit.provider} · {audit.admin?.name || 'Administrator'}</p>
                    <small>{formatDate(audit.created_at)}</small>
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      </section>

      {showForm && (
        <div className="payment-modal-backdrop" onMouseDown={(event) => {
          if (event.target === event.currentTarget) setShowForm(false)
        }}>
          <form className="payment-modal" onSubmit={saveGateway}>
            <div className="payment-modal-heading">
              <div>
                <span>KONFIGURASI GATEWAY</span>
                <h2>{editing ? 'Edit Gateway' : 'Tambah Gateway'}</h2>
              </div>
              <button type="button" onClick={() => setShowForm(false)}>×</button>
            </div>

            {!editing && (
              <label>
                Kode Provider
                <input
                  required
                  value={form.provider}
                  onChange={event => updateProvider(event.target.value)}
                  placeholder="midtrans"
                  pattern="[a-z0-9_-]+"
                />
                <small>Isi midtrans untuk pembayaran Midtrans. Gunakan huruf kecil tanpa spasi.</small>
              </label>
            )}

            <label>
              Nama Tampilan
              <input
                required
                maxLength={100}
                value={form.display_name}
                onChange={event => setForm({ ...form, display_name: event.target.value })}
                placeholder="Contoh: Midtrans"
              />
              <small>Nama ini hanya ditampilkan di panel admin.</small>
            </label>

            <label>
              Lingkungan
              <select
                value={form.environment}
                onChange={event => setForm({ ...form, environment: event.target.value })}
              >
                <option value="sandbox">Sandbox (Pengujian)</option>
                <option value="production">Production (Live)</option>
              </select>
              <small>Pilih Sandbox untuk uji coba. Key yang dimasukkan harus berasal dari lingkungan yang sama.</small>
            </label>

            <div className="payment-form-group">
              <div className="payment-form-group-heading">
                <strong>Kredensial API</strong>
                <span>Disimpan terenkripsi di backend.</span>
              </div>
              {isMidtrans && (
                <div className="payment-instructions">
                  <strong>Langkah konfigurasi Midtrans Snap</strong>
                  <ol>
                    <li>Pilih Sandbox di atas untuk key uji coba.</li>
                    <li>Masukkan Server Key dan Client Key dari lingkungan yang sama pada dashboard Midtrans.</li>
                    <li>Server Key dipakai backend untuk membuat transaksi; Client Key memuat popup Snap di halaman SiTOKO.</li>
                    <li>Simpan. Jika salah satu key berubah, aktifkan kembali gateway dari kartu Midtrans.</li>
                  </ol>
                </div>
              )}
              {editing && (
                <small>Kosongkan nilai yang tidak ingin diubah. Kredensial lama tetap tersimpan.</small>
              )}
              {form.credentials.map((credential, index) => (
                <div className="payment-credential-row" key={index}>
                  <input
                    aria-label={isMidtrans ? `Nama field kredensial Midtrans ${index + 1}` : 'Nama field kredensial'}
                    placeholder={isMidtrans && index === 0 ? 'server_key' : isMidtrans && index === 1 ? 'client_key' : 'Nama field kredensial'}
                    value={credential.key}
                    onChange={event => updateCredential(index, 'key', event.target.value)}
                  />
                  <div className="payment-secret-input">
                    <input
                      aria-label={isMidtrans && index === 0 ? 'Nilai Server Key Midtrans' : isMidtrans && index === 1 ? 'Nilai Client Key Midtrans' : 'Nilai kredensial'}
                      type={visibleSecrets[index] ? 'text' : 'password'}
                      autoComplete="new-password"
                      placeholder={isMidtrans && index === 0
                        ? 'Tempel Server Key dari dashboard Midtrans'
                        : isMidtrans && index === 1
                          ? 'Tempel Client Key dari dashboard Midtrans'
                          : 'Tempel nilai kredensial'}
                      value={credential.value}
                      required={isMidtrans && (!editing
                        || (index === 0 && !editing.server_key_configured)
                        || (index === 1 && !editing.client_key_configured))}
                      onChange={event => updateCredential(index, 'value', event.target.value)}
                    />
                    <button
                      type="button"
                      onClick={() => setVisibleSecrets(current => ({
                        ...current,
                        [index]: !current[index],
                      }))}
                      aria-label="Tampilkan atau sembunyikan kredensial"
                    >
                      {visibleSecrets[index] ? <EyeOff size={16} /> : <Eye size={16} />}
                    </button>
                  </div>
                  {form.credentials.length > 1 && (
                    <button
                      type="button"
                      className="payment-remove-field"
                      onClick={() => setForm(current => ({
                        ...current,
                        credentials: current.credentials.filter((_, i) => i !== index),
                      }))}
                      aria-label="Hapus field"
                    >
                      <Trash2 size={16} />
                    </button>
                  )}
                </div>
              ))}
              <button
                type="button"
                className="payment-add-field"
                onClick={() => setForm(current => ({
                  ...current,
                  credentials: [...current.credentials, { key: '', value: '' }],
                }))}
              >
                <Plus size={15} /> Tambah field kredensial
              </button>
            </div>

            <div className="payment-form-group">
              <strong>Metode Pembayaran</strong>
              <small className="payment-method-help">Pilih metode yang tersedia pada akun provider. Metode checkout mengikuti pengaturan akun provider.</small>
              <div className="payment-method-options">
                {methodOptions.map(method => (
                  <label key={method}>
                    <input
                      type="checkbox"
                      checked={form.payment_methods.includes(method)}
                      onChange={() => toggleMethod(method)}
                    />
                    {method.replaceAll('_', ' ')}
                  </label>
                ))}
              </div>
            </div>

            <div className="payment-modal-actions">
              <button type="button" className="payment-cancel" onClick={() => setShowForm(false)}>
                Batal
              </button>
              <button type="submit" className="payment-primary-button" disabled={saving}>
                {saving ? 'Menyimpan...' : 'Simpan Konfigurasi'}
              </button>
            </div>
          </form>
        </div>
      )}
    </main>
  )
}
