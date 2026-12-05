import { useCallback, useEffect, useState } from 'react'
import { Plus, Ticket } from 'lucide-react'
import api from '../lib/api'

const SELLER_CATEGORY_OPTIONS = [
  { key: 'product', label: 'Potongan Harga Produk' },
  { key: 'service', label: 'Potongan Harga Layanan' },
  { key: 'shipping', label: 'Potongan Ongkos Kirim' },
  { key: 'all', label: 'Potongan Total Pesanan Toko' },
]

const formatMoney = (value) => new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
}).format(Number(value) || 0)

export default function SellerVoucherPanel({ shop, disabled = false }) {
  const [vouchers, setVouchers] = useState([])
  const [loading, setLoading] = useState(() => Boolean(shop?.id))
  const [showForm, setShowForm] = useState(false)
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [form, setForm] = useState(() => ({
    code: '',
    name: '',
    category: 'product',
    discount_mode: 'percent',
    discount_value: '10',
    max_discount_amount: '20000',
    min_order_amount: '0',
    max_claims: '50',
    ends_at: new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 16),
    description: '',
  }))

  const loadVouchers = useCallback(async () => {
    if (!shop?.id) return
    try {
      const { data } = await api.get('/seller/vouchers')
      setVouchers(data.vouchers || [])
    } catch {
      setError('Voucher toko gagal dimuat.')
    } finally {
      setLoading(false)
    }
  }, [shop?.id])

  useEffect(() => {
    if (!shop?.id) return undefined

    let active = true
    api.get('/seller/vouchers')
      .then(({ data }) => {
        if (active) setVouchers(data.vouchers || [])
      })
      .catch(() => {
        if (active) setError('Voucher toko gagal dimuat.')
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [shop?.id])

  const submitVoucher = async (event) => {
    event.preventDefault()
    if (disabled) return
    setSaving(true)
    setMessage('')
    setError('')
    try {
      const { data } = await api.post('/seller/vouchers', {
        code: form.code.trim().toUpperCase(),
        name: form.name.trim(),
        category: form.category,
        discount_mode: form.discount_mode,
        discount_value: Number(form.discount_value),
        max_discount_amount: form.max_discount_amount ? Number(form.max_discount_amount) : null,
        min_order_amount: form.min_order_amount ? Number(form.min_order_amount) : 0,
        max_claims: Number(form.max_claims),
        ends_at: new Date(form.ends_at).toISOString(),
        description: form.description.trim() || null,
        is_active: true,
      })
      setMessage(data.message || 'Voucher toko berhasil dibuat.')
      setShowForm(false)
      setForm((current) => ({ ...current, code: '', name: '', description: '' }))
      await loadVouchers()
    } catch (requestError) {
      const validationMessages = Object.values(requestError.response?.data?.errors || {}).flat()
      setError(validationMessages[0] || requestError.response?.data?.message || 'Voucher toko gagal dibuat.')
    } finally {
      setSaving(false)
    }
  }

  const toggleStatus = async (voucher) => {
    if (disabled) return
    setMessage('')
    setError('')
    try {
      const { data } = await api.put(`/seller/vouchers/${voucher.id}`, {
        is_active: !voucher.is_active,
      })
      setMessage(data.message || 'Status voucher diperbarui.')
      await loadVouchers()
    } catch (requestError) {
      setError(requestError.response?.data?.message || 'Status voucher gagal diperbarui.')
    }
  }

  if (!shop || shop.status !== 'active') return null

  return (
    <div className="seller-details-box" style={{ marginTop: 22 }}>
      <div className="seller-details-header">
        <div>
          <strong><Ticket size={16} style={{ verticalAlign: 'text-bottom', marginRight: 6 }} />Voucher & Ticket Toko</strong>
          <p>Buat kode voucher khusus toko agar pembeli dapat memilih dan mengklaimnya saat checkout.</p>
        </div>
        {!disabled && (
          <button
            type="button"
            className="seller-edit-button"
            onClick={() => setShowForm((open) => !open)}
          >
            <Plus size={14} /> {showForm ? 'Tutup Form' : 'Buat Voucher Toko'}
          </button>
        )}
      </div>

      {message && <p className="seller-inline-message" role="status">{message}</p>}
      {error && <p className="seller-error" role="alert">{error}</p>}

      {showForm && !disabled && (
        <form className="seller-form" style={{ marginTop: 14 }} onSubmit={submitVoucher}>
          <label>
            Kode Voucher *
            <input
              required
              maxLength={40}
              value={form.code}
              onChange={(event) => setForm((current) => ({
                ...current,
                code: event.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''),
              }))}
              placeholder="Contoh: TOKOHEMAT10"
            />
          </label>
          <label>
            Nama Voucher *
            <input
              required
              maxLength={120}
              value={form.name}
              onChange={(event) => setForm((current) => ({ ...current, name: event.target.value }))}
              placeholder="Contoh: Diskon Produk Toko 10%"
            />
          </label>
          <label>
            Kategori Potongan
            <select
              value={form.category}
              onChange={(event) => setForm((current) => ({ ...current, category: event.target.value }))}
            >
              {SELLER_CATEGORY_OPTIONS.map((option) => (
                <option key={option.key} value={option.key}>{option.label}</option>
              ))}
            </select>
          </label>
          <label>
            Jenis Potongan
            <select
              value={form.discount_mode}
              onChange={(event) => setForm((current) => ({ ...current, discount_mode: event.target.value }))}
            >
              <option value="percent">Persentase (%)</option>
              <option value="fixed">Nominal Tetap (Rp)</option>
            </select>
          </label>
          <label>
            {form.discount_mode === 'percent' ? 'Besar Diskon (%)' : 'Nominal Diskon (Rp)'}
            <input
              type="number"
              required
              min={1}
              max={form.discount_mode === 'percent' ? 100 : undefined}
              value={form.discount_value}
              onChange={(event) => setForm((current) => ({ ...current, discount_value: event.target.value }))}
            />
          </label>
          <label>
            {form.discount_mode === 'percent' ? 'Maksimal Potongan (Rp) *' : 'Maksimal Potongan (Opsional)'}
            <input
              type="number"
              min={1}
              required={form.discount_mode === 'percent'}
              value={form.max_discount_amount}
              onChange={(event) => setForm((current) => ({ ...current, max_discount_amount: event.target.value }))}
            />
          </label>
          <label>
            Minimal Belanja Toko (Rp)
            <input
              type="number"
              min={0}
              value={form.min_order_amount}
              onChange={(event) => setForm((current) => ({ ...current, min_order_amount: event.target.value }))}
            />
          </label>
          <label>
            Kuota Klaim *
            <input
              type="number"
              required
              min={1}
              value={form.max_claims}
              onChange={(event) => setForm((current) => ({ ...current, max_claims: event.target.value }))}
            />
          </label>
          <label>
            Berlaku Sampai *
            <input
              type="datetime-local"
              required
              value={form.ends_at}
              onChange={(event) => setForm((current) => ({ ...current, ends_at: event.target.value }))}
            />
          </label>
          <button className="seller-submit" type="submit" disabled={saving}>
            {saving ? 'Menyimpan...' : 'Terbitkan Voucher Toko'}
          </button>
        </form>
      )}

      {loading ? (
        <p style={{ marginTop: 12, fontSize: 13 }}>Memuat voucher toko...</p>
      ) : vouchers.length === 0 ? (
        <p style={{ marginTop: 12, fontSize: 13, opacity: 0.75 }}>
          Belum ada voucher khusus toko.
        </p>
      ) : (
        <div style={{ display: 'grid', gap: 10, marginTop: 14 }}>
          {vouchers.map((voucher) => {
            const isFixed = String(voucher.discount_type || '').endsWith('_fixed')
            const catLabel = SELLER_CATEGORY_OPTIONS.find((item) => item.key === voucher.category)?.label || 'Voucher Toko'
            return (
              <div
                key={voucher.id}
                style={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  gap: 12,
                  padding: '12px 14px',
                  border: '1px solid #e4eaf3',
                  borderRadius: 10,
                  background: '#fafcff',
                }}
              >
                <div style={{ display: 'grid', gap: 3 }}>
                  <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                    <strong>{voucher.code}</strong>
                    <small style={{ color: '#285bd3', fontWeight: 700 }}>{catLabel}</small>
                    <small style={{ color: voucher.is_active ? '#15803d' : '#64748b' }}>
                      {voucher.is_active ? 'Aktif' : 'Nonaktif'}
                    </small>
                  </div>
                  <span style={{ fontSize: 13 }}>{voucher.name}</span>
                  <small style={{ color: '#5b687f' }}>
                    Potongan {isFixed ? formatMoney(voucher.discount_value) : `${Number(voucher.discount_value)}%`}
                    {!isFixed && voucher.max_discount_amount ? ` (Maks. ${formatMoney(voucher.max_discount_amount)})` : ''}
                    {' · '}Klaim: {voucher.claims_count || 0}/{voucher.max_claims ?? '∞'}
                  </small>
                </div>
                {!disabled && (
                  <button
                    type="button"
                    className="seller-edit-button"
                    onClick={() => toggleStatus(voucher)}
                  >
                    {voucher.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                  </button>
                )}
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
