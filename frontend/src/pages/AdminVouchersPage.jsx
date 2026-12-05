import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import {
  ArrowLeft,
  CheckCircle2,
  Pencil,
  Plus,
  RefreshCw,
  ShieldCheck,
  Store,
  Tag,
  Ticket,
  Trash2,
  XCircle,
} from 'lucide-react'
import api from '../lib/api'
import './AdminVouchersPage.css'

const CATEGORY_OPTIONS = [
  {
    key: 'shipping',
    label: 'Potongan Ongkos Kirim',
    description: 'Memotong otomatis biaya ongkos kirim ekspedisi (JNE/JNT/TIKI).',
  },
  {
    key: 'product',
    label: 'Potongan Harga Produk',
    description: 'Memotong otomatis harga produk fisik yang dibeli.',
  },
  {
    key: 'service',
    label: 'Potongan Harga Layanan',
    description: 'Memotong otomatis biaya / DP layanan penjual.',
  },
  {
    key: 'service_fee',
    label: 'Potongan Biaya Layanan Platform',
    description: 'Memotong otomatis biaya layanan platform (5%).',
  },
  {
    key: 'all',
    label: 'Potongan Total Pesanan',
    description: 'Memotong otomatis gabungan produk, layanan, biaya layanan, dan ongkir.',
  },
]

const formatMoney = (value) => new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
}).format(Number(value) || 0)

const toDatetimeLocal = (isoString) => {
  if (!isoString) return ''
  const date = new Date(isoString)
  if (Number.isNaN(date.getTime())) return ''
  const pad = (value) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

const createEmptyForm = () => {
  const now = new Date()
  const nextMonth = new Date(now.getTime() + 30 * 86400000)

  return {
    code: '',
    name: '',
    description: '',
    category: 'product',
    category_label: '',
    discount_mode: 'percent',
    discount_value: '20',
    max_discount_amount: '25000',
    min_order_amount: '0',
    max_claims: '100',
    shop_id: '',
    starts_at: toDatetimeLocal(now.toISOString()),
    ends_at: toDatetimeLocal(nextMonth.toISOString()),
    new_user_only: false,
    is_active: true,
  }
}

export default function AdminVouchersPage() {
  const navigate = useNavigate()
  const [vouchers, setVouchers] = useState([])
  const [shops, setShops] = useState([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [busyId, setBusyId] = useState(null)
  const [showForm, setShowForm] = useState(false)
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState(createEmptyForm)
  const [categoryFilter, setCategoryFilter] = useState('')
  const [scopeFilter, setScopeFilter] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [searchQuery, setSearchQuery] = useState('')
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = {}
      if (categoryFilter) params.category = categoryFilter
      if (scopeFilter) params.scope = scopeFilter
      if (statusFilter) params.status = statusFilter
      if (searchQuery.trim()) params.search = searchQuery.trim()

      const { data } = await api.get('/admin/vouchers', { params })
      setVouchers(data.data || [])
      setShops(data.shops || [])
    } catch (requestError) {
      if (requestError.response?.status === 401) {
        sessionStorage.removeItem('tokoku_token')
        navigate('/auth?redirect=/admin/vouchers', { replace: true })
        return
      }
      setError(requestError.response?.data?.message || 'Daftar voucher gagal dimuat.')
    } finally {
      setLoading(false)
    }
  }, [categoryFilter, scopeFilter, statusFilter, searchQuery, navigate])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/admin/vouchers', { replace: true })
      return undefined
    }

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
          navigate('/auth?redirect=/admin/vouchers', { replace: true })
        } else {
          setError(requestError.response?.data?.message || 'Hak akses administrator gagal diperiksa.')
          setLoading(false)
        }
      })

    return () => {
      active = false
    }
  }, [loadData, navigate])

  const openCreate = () => {
    setEditing(null)
    setForm(createEmptyForm())
    setShowForm(true)
    setNotice('')
    setError('')
  }

  const openEdit = (voucher) => {
    const inferredMode = String(voucher.discount_type || '').endsWith('_fixed') ? 'fixed' : 'percent'
    const inferredCategory = voucher.category
      || String(voucher.discount_type || '').replace(/_(percent|fixed)$/, '')
      || 'shipping'

    setEditing(voucher)
    setForm({
      code: voucher.code || '',
      name: voucher.name || '',
      description: voucher.description || '',
      category: inferredCategory,
      category_label: voucher.category_label || '',
      discount_mode: inferredMode,
      discount_value: String(Number(voucher.discount_value || 0)),
      max_discount_amount: voucher.max_discount_amount != null
        ? String(Number(voucher.max_discount_amount))
        : '',
      min_order_amount: voucher.min_order_amount != null
        ? String(Number(voucher.min_order_amount))
        : '0',
      max_claims: voucher.max_claims != null ? String(voucher.max_claims) : '',
      shop_id: voucher.shop_id ? String(voucher.shop_id) : '',
      starts_at: toDatetimeLocal(voucher.starts_at),
      ends_at: toDatetimeLocal(voucher.ends_at),
      new_user_only: Boolean(voucher.new_user_only),
      is_active: Boolean(voucher.is_active),
    })
    setShowForm(true)
    setNotice('')
    setError('')
  }

  const submitForm = async (event) => {
    event.preventDefault()
    setSaving(true)
    setNotice('')
    setError('')

    try {
      const payload = {
        code: form.code.trim().toUpperCase(),
        name: form.name.trim(),
        description: form.description.trim() || null,
        category: form.category,
        category_label: form.category_label.trim() || null,
        discount_mode: form.discount_mode,
        discount_value: Number(form.discount_value),
        max_discount_amount: form.max_discount_amount !== ''
          ? Number(form.max_discount_amount)
          : null,
        min_order_amount: form.min_order_amount !== ''
          ? Number(form.min_order_amount)
          : 0,
        max_claims: form.max_claims !== '' ? Number(form.max_claims) : null,
        shop_id: form.shop_id !== '' ? Number(form.shop_id) : null,
        starts_at: form.starts_at ? new Date(form.starts_at).toISOString() : null,
        ends_at: form.ends_at ? new Date(form.ends_at).toISOString() : null,
        new_user_only: Boolean(form.new_user_only),
        is_active: Boolean(form.is_active),
      }

      if (editing) {
        const { data } = await api.put(`/admin/vouchers/${editing.id}`, payload)
        setNotice(data.message || 'Voucher berhasil diperbarui.')
      } else {
        const { data } = await api.post('/admin/vouchers', payload)
        setNotice(data.message || 'Ticket/voucher berhasil dibuat.')
      }

      setShowForm(false)
      setEditing(null)
      await loadData()
    } catch (requestError) {
      const validationMessages = Object.values(requestError.response?.data?.errors || {}).flat()
      setError(validationMessages[0] || requestError.response?.data?.message || 'Voucher gagal disimpan.')
    } finally {
      setSaving(false)
    }
  }

  const toggleActive = async (voucher) => {
    setBusyId(voucher.id)
    setNotice('')
    setError('')
    try {
      const { data } = await api.put(`/admin/vouchers/${voucher.id}`, {
        is_active: !voucher.is_active,
      })
      setNotice(data.message || 'Status voucher diperbarui.')
      await loadData()
    } catch (requestError) {
      const validationMessages = Object.values(requestError.response?.data?.errors || {}).flat()
      setError(validationMessages[0] || requestError.response?.data?.message || 'Status voucher gagal diubah.')
    } finally {
      setBusyId(null)
    }
  }

  const deleteVoucher = async (voucher) => {
    setBusyId(voucher.id)
    setNotice('')
    setError('')
    try {
      const { data } = await api.delete(`/admin/vouchers/${voucher.id}`)
      setNotice(data.message || 'Voucher berhasil dihapus.')
      await loadData()
    } catch (requestError) {
      const validationMessages = Object.values(requestError.response?.data?.errors || {}).flat()
      setError(validationMessages[0] || requestError.response?.data?.message || 'Voucher gagal dihapus.')
    } finally {
      setBusyId(null)
    }
  }

  const categoryLabelFor = (voucher) => {
    if (voucher.category_label) return voucher.category_label
    const key = voucher.category || String(voucher.discount_type || '').replace(/_(percent|fixed)$/, '')
    return CATEGORY_OPTIONS.find((item) => item.key === key)?.label || 'Voucher Potongan'
  }

  const activeCategoryMeta = CATEGORY_OPTIONS.find((item) => item.key === form.category)
  const totalActive = vouchers.filter((item) => item.is_active).length
  const totalAdminIssued = vouchers.filter((item) => !item.shop_id).length
  const totalShopIssued = vouchers.filter((item) => Boolean(item.shop_id)).length

  return (
    <main className="voucher-admin-page">
      <div className="voucher-admin-top">
        <Link to="/"><ArrowLeft size={18} /> Kembali ke marketplace</Link>
        <strong><ShieldCheck size={18} /> Admin Ticket & Voucher SiTOKO</strong>
      </div>

      <section className="voucher-admin-content">
        <div className="voucher-admin-heading">
          <div>
            <span>PENGELOLAAN TICKET & VOUCHER</span>
            <h1>Pengaturan Ticket & Voucher Potongan</h1>
            <p>
              Buat dan atur ticket/voucher potongan ongkir, harga produk, layanan, biaya layanan, atau total pesanan secara bebas untuk Admin SiToko maupun toko spesifik.
            </p>
          </div>
          <div className="voucher-admin-heading-actions">
            <button type="button" className="voucher-refresh-btn" onClick={loadData} disabled={loading}>
              <RefreshCw size={15} /> Muat ulang
            </button>
            <button type="button" className="voucher-primary-btn" onClick={openCreate}>
              <Plus size={16} /> Buat Voucher Baru
            </button>
          </div>
        </div>

        <div className="voucher-stats-grid">
          <div className="voucher-stat-card">
            <small>Total Ditampilkan</small>
            <strong>{vouchers.length}</strong>
          </div>
          <div className="voucher-stat-card">
            <small>Voucher Aktif</small>
            <strong>{totalActive}</strong>
          </div>
          <div className="voucher-stat-card">
            <small>Admin SiToko</small>
            <strong>{totalAdminIssued}</strong>
          </div>
          <div className="voucher-stat-card">
            <small>Khusus Toko</small>
            <strong>{totalShopIssued}</strong>
          </div>
        </div>

        {notice && <p className="voucher-notice" role="status"><CheckCircle2 size={16} /> {notice}</p>}
        {error && <p className="voucher-error" role="alert"><XCircle size={16} /> {error}</p>}

        {showForm && (
          <section className="voucher-form-card">
            <div className="voucher-form-header">
              <div>
                <span>{editing ? 'EDIT TICKET VOUCHER' : 'BUAT TICKET VOUCHER BARU'}</span>
                <h2>{editing ? `Edit Voucher ${editing.code}` : 'Input Voucher Baru'}</h2>
              </div>
              <button type="button" className="voucher-secondary-btn" onClick={() => setShowForm(false)}>
                Tutup
              </button>
            </div>

            <form className="voucher-form-grid" onSubmit={submitForm}>
              <label>
                <span>Kode Voucher *</span>
                <input
                  required
                  maxLength={40}
                  value={form.code}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    code: event.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''),
                  }))}
                  placeholder="Contoh: HEMAT20, LAYANAN50K"
                />
                <small>Huruf besar, angka, tanda hubung (-), atau garis bawah (_).</small>
              </label>

              <label>
                <span>Nama Ticket / Promo *</span>
                <input
                  required
                  maxLength={120}
                  value={form.name}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    name: event.target.value,
                  }))}
                  placeholder="Contoh: Potongan Layanan Edukasi 25%"
                />
              </label>

              <label>
                <span>Kategori Voucher *</span>
                <select
                  value={form.category}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    category: event.target.value,
                  }))}
                >
                  {CATEGORY_OPTIONS.map((option) => (
                    <option key={option.key} value={option.key}>
                      {option.label}
                    </option>
                  ))}
                </select>
                {activeCategoryMeta && <small>{activeCategoryMeta.description}</small>}
              </label>

              <label>
                <span>Label Kategori Kustom (Opsional)</span>
                <input
                  maxLength={60}
                  value={form.category_label}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    category_label: event.target.value,
                  }))}
                  placeholder="Contoh: Ticket Layanan VIP, Flash Sale"
                />
                <small>Kosongkan untuk memakai nama kategori bawaan.</small>
              </label>

              <label>
                <span>Penerbit / Berlaku Untuk</span>
                <select
                  value={form.shop_id}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    shop_id: event.target.value,
                  }))}
                >
                  <option value="">Admin SiToko (Berlaku di Semua Toko)</option>
                  {shops.map((shop) => (
                    <option key={shop.id} value={shop.id}>
                      Toko: {shop.name}
                    </option>
                  ))}
                </select>
              </label>

              <label>
                <span>Jenis Nilai Potongan *</span>
                <select
                  value={form.discount_mode}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    discount_mode: event.target.value,
                  }))}
                >
                  <option value="percent">Persentase (%)</option>
                  <option value="fixed">Nominal Tetap (Rupiah)</option>
                </select>
              </label>

              <label>
                <span>
                  {form.discount_mode === 'percent' ? 'Besar Potongan (%) *' : 'Nominal Potongan (Rp) *'}
                </span>
                <input
                  type="number"
                  required
                  min={1}
                  max={form.discount_mode === 'percent' ? 100 : undefined}
                  step="any"
                  value={form.discount_value}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    discount_value: event.target.value,
                  }))}
                  placeholder={form.discount_mode === 'percent' ? '1 - 100' : 'Contoh: 15000'}
                />
              </label>

              <label>
                <span>
                  Maksimal Potongan (Rp) {form.discount_mode === 'percent' && form.is_active ? '*' : '(Opsional)'}
                </span>
                <input
                  type="number"
                  min={1}
                  required={form.discount_mode === 'percent' && form.is_active}
                  value={form.max_discount_amount}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    max_discount_amount: event.target.value,
                  }))}
                  placeholder="Contoh: 25000"
                />
              </label>

              <label>
                <span>Minimal Belanja (Rp)</span>
                <input
                  type="number"
                  min={0}
                  value={form.min_order_amount}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    min_order_amount: event.target.value,
                  }))}
                  placeholder="0 jika tanpa minimal"
                />
              </label>

              <label>
                <span>Kuota Klaim Maksimal {form.is_active ? '*' : ''}</span>
                <input
                  type="number"
                  min={1}
                  required={form.is_active}
                  value={form.max_claims}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    max_claims: event.target.value,
                  }))}
                  placeholder="Contoh: 100"
                />
              </label>

              <label>
                <span>Mulai Berlaku</span>
                <input
                  type="datetime-local"
                  value={form.starts_at}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    starts_at: event.target.value,
                  }))}
                />
              </label>

              <label>
                <span>Berakhir Pada {form.is_active ? '*' : ''}</span>
                <input
                  type="datetime-local"
                  required={form.is_active}
                  value={form.ends_at}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    ends_at: event.target.value,
                  }))}
                />
              </label>

              <label className="voucher-form-full">
                <span>Deskripsi / Ketentuan</span>
                <textarea
                  rows={2}
                  maxLength={1000}
                  value={form.description}
                  onChange={(event) => setForm((current) => ({
                    ...current,
                    description: event.target.value,
                  }))}
                  placeholder="Keterangan singkat yang dilihat pembeli saat memilih voucher..."
                />
              </label>

              <div className="voucher-checkboxes voucher-form-full">
                <label className="voucher-check-label">
                  <input
                    type="checkbox"
                    checked={form.new_user_only}
                    onChange={(event) => setForm((current) => ({
                      ...current,
                      new_user_only: event.target.checked,
                    }))}
                  />
                  <span>Khusus pengguna baru (belum pernah menyelesaikan pembayaran)</span>
                </label>

                <label className="voucher-check-label">
                  <input
                    type="checkbox"
                    checked={form.is_active}
                    onChange={(event) => setForm((current) => ({
                      ...current,
                      is_active: event.target.checked,
                    }))}
                  />
                  <span>Aktifkan voucher agar dapat diklaim pembeli sekarang</span>
                </label>
              </div>

              <div className="voucher-form-actions voucher-form-full">
                <button type="button" className="voucher-secondary-btn" onClick={() => setShowForm(false)}>
                  Batal
                </button>
                <button type="submit" className="voucher-primary-btn" disabled={saving}>
                  {saving ? 'Menyimpan...' : editing ? 'Simpan Perubahan' : 'Terbitkan Voucher'}
                </button>
              </div>
            </form>
          </section>
        )}

        <section className="voucher-list-section">
          <div className="voucher-filters-bar">
            <div className="voucher-category-pills">
              <button
                type="button"
                className={categoryFilter === '' ? 'active' : ''}
                onClick={() => setCategoryFilter('')}
              >
                Semua Kategori
              </button>
              {CATEGORY_OPTIONS.map((option) => (
                <button
                  type="button"
                  key={option.key}
                  className={categoryFilter === option.key ? 'active' : ''}
                  onClick={() => setCategoryFilter(option.key)}
                >
                  {option.label}
                </button>
              ))}
            </div>

            <div className="voucher-secondary-filters">
              <select value={scopeFilter} onChange={(event) => setScopeFilter(event.target.value)}>
                <option value="">Semua Penerbit</option>
                <option value="admin">Admin SiToko</option>
                <option value="shop">Voucher Toko</option>
              </select>

              <select value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}>
                <option value="">Semua Status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
              </select>

              <input
                type="search"
                value={searchQuery}
                onChange={(event) => setSearchQuery(event.target.value)}
                placeholder="Cari kode atau nama voucher..."
              />
            </div>
          </div>

          {loading ? (
            <p className="voucher-empty-state">Memuat daftar voucher...</p>
          ) : vouchers.length === 0 ? (
            <div className="voucher-empty-state">
              <Ticket size={32} />
              <p>Belum ada voucher untuk filter ini. Klik &quot;Buat Voucher Baru&quot; untuk menambahkan.</p>
            </div>
          ) : (
            <div className="voucher-cards-list">
              {vouchers.map((voucher) => {
                const isFixed = String(voucher.discount_type || '').endsWith('_fixed')
                return (
                  <article className="voucher-admin-card" key={voucher.id}>
                    <div className="voucher-card-main">
                      <div className="voucher-card-badges">
                        <span className="voucher-code-badge"><Ticket size={13} /> {voucher.code}</span>
                        <span className="voucher-cat-badge"><Tag size={12} /> {categoryLabelFor(voucher)}</span>
                        <span className={`voucher-source-badge ${voucher.shop_id ? 'shop' : 'admin'}`}>
                          {voucher.shop_id ? <Store size={12} /> : <ShieldCheck size={12} />}
                          {voucher.shop?.name ? `Toko: ${voucher.shop.name}` : 'Admin SiToko'}
                        </span>
                        <span className={`voucher-status-pill ${voucher.is_active ? 'active' : 'inactive'}`}>
                          {voucher.is_active ? 'Aktif' : 'Nonaktif'}
                        </span>
                      </div>

                      <h3>{voucher.name}</h3>
                      {voucher.description && <p className="voucher-card-desc">{voucher.description}</p>}

                      <div className="voucher-card-meta">
                        <span>
                          Potongan:{' '}
                          <strong>
                            {isFixed
                              ? formatMoney(voucher.discount_value)
                              : `${Number(voucher.discount_value)}%`}
                          </strong>
                          {!isFixed && voucher.max_discount_amount
                            ? ` (Maks. ${formatMoney(voucher.max_discount_amount)})`
                            : ''}
                        </span>
                        {Number(voucher.min_order_amount) > 0 && (
                          <span>Min. belanja: <strong>{formatMoney(voucher.min_order_amount)}</strong></span>
                        )}
                        <span>
                          Klaim: <strong>{voucher.claims_count || 0} / {voucher.max_claims ?? '∞'}</strong>
                        </span>
                        <span>
                          {voucher.new_user_only ? 'Khusus pengguna baru' : 'Untuk semua pembeli'}
                        </span>
                        {voucher.ends_at && (
                          <span>Berakhir: {new Date(voucher.ends_at).toLocaleString('id-ID')}</span>
                        )}
                      </div>
                    </div>

                    <div className="voucher-card-actions">
                      <button
                        type="button"
                        onClick={() => openEdit(voucher)}
                        disabled={busyId === voucher.id}
                      >
                        <Pencil size={14} /> Edit
                      </button>
                      <button
                        type="button"
                        onClick={() => toggleActive(voucher)}
                        disabled={busyId === voucher.id}
                      >
                        {voucher.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
                      {(voucher.claims_count || 0) === 0 && (
                        <button
                          type="button"
                          className="danger"
                          onClick={() => deleteVoucher(voucher)}
                          disabled={busyId === voucher.id}
                        >
                          <Trash2 size={14} /> Hapus
                        </button>
                      )}
                    </div>
                  </article>
                )
              })}
            </div>
          )}
        </section>
      </section>
    </main>
  )
}
