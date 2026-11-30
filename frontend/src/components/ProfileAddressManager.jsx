import { useEffect, useState } from 'react'
import { CheckCircle2, LoaderCircle, MapPin, Plus, Star, Trash2 } from 'lucide-react'
import api from '../lib/api'
import './ProfileAddressManager.css'

const initialForm = {
  label: 'Rumah',
  recipient_name: '',
  phone: '',
  province: '',
  provinceId: '',
  city: '',
  cityId: '',
  district: '',
  districtId: '',
  subdistrict: '',
  postal_code: '',
  address_line: '',
  is_default: false,
}

export default function ProfileAddressManager() {
  const [addresses, setAddresses] = useState([])
  const [regions, setRegions] = useState({
    provinces: [], cities: [], districts: [], villages: [],
  })
  const [form, setForm] = useState(initialForm)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [regionLoading, setRegionLoading] = useState(false)
  const [showForm, setShowForm] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const loadAddresses = async () => {
    try {
      const { data } = await api.get('/addresses')
      setAddresses(data.addresses || [])
    } catch (err) {
      setError(err.response?.data?.message || 'Alamat gagal dimuat.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    let active = true

    api.get('/addresses')
      .then(({ data }) => {
        if (active) setAddresses(data.addresses || [])
      })
      .catch((err) => {
        if (active) setError(err.response?.data?.message || 'Alamat gagal dimuat.')
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => { active = false }
  }, [])

  useEffect(() => {
    if (!showForm || regions.provinces.length) return undefined

    let active = true
    api.get('/regions/provinces')
      .then(({ data }) => {
        if (active) setRegions((current) => ({
          ...current, provinces: data.regions || [],
        }))
      })
      .catch(() => {
        if (active) setError('Daftar provinsi gagal dimuat. Silakan coba lagi.')
      })

    return () => { active = false }
  }, [showForm, regions.provinces.length])

  const loadRegion = async (type, id) => {
    setRegionLoading(true)
    try {
      const { data } = await api.get(`/regions/${type}/${id}`)
      return data.regions || []
    } catch {
      setError('Data wilayah gagal dimuat. Silakan coba lagi.')
      return null
    } finally {
      setRegionLoading(false)
    }
  }

  const selectProvince = async (id) => {
    const item = regions.provinces.find((region) => region.id === id)
    setForm((current) => ({
      ...current, province: item?.name || '', provinceId: id,
      city: '', cityId: '', district: '', districtId: '', subdistrict: '',
    }))
    setRegions((current) => ({ ...current, cities: [], districts: [], villages: [] }))
    if (!id) return
    const cities = await loadRegion('regencies', id)
    if (cities) setRegions((current) => ({ ...current, cities }))
  }

  const selectCity = async (id) => {
    const item = regions.cities.find((region) => region.id === id)
    setForm((current) => ({
      ...current, city: item?.name || '', cityId: id,
      district: '', districtId: '', subdistrict: '',
    }))
    setRegions((current) => ({ ...current, districts: [], villages: [] }))
    if (!id) return
    const districts = await loadRegion('districts', id)
    if (districts) setRegions((current) => ({ ...current, districts }))
  }

  const selectDistrict = async (id) => {
    const item = regions.districts.find((region) => region.id === id)
    setForm((current) => ({
      ...current, district: item?.name || '', districtId: id, subdistrict: '',
    }))
    setRegions((current) => ({ ...current, villages: [] }))
    if (!id) return
    const villages = await loadRegion('villages', id)
    if (villages) setRegions((current) => ({ ...current, villages }))
  }

  const updateField = (event) => {
    const { name, value, checked, type } = event.target
    setForm((current) => ({
      ...current, [name]: type === 'checkbox' ? checked : value,
    }))
  }

  const saveAddress = async (event) => {
    event.preventDefault()
    setSaving(true)
    setError('')
    setNotice('')

    const payload = {
      label: form.label,
      recipient_name: form.recipient_name,
      phone: form.phone,
      province: form.province,
      city: form.city,
      district: form.district,
      subdistrict: form.subdistrict,
      postal_code: form.postal_code,
      address_line: form.address_line,
      is_default: form.is_default,
    }

    try {
      await api.post('/addresses', {
        ...payload,
        is_default: payload.is_default || addresses.length === 0,
      })
      setForm(initialForm)
      setShowForm(false)
      await loadAddresses()
      setNotice('Alamat berhasil disimpan dan tersedia saat checkout.')
    } catch (err) {
      const validation = err.response?.data?.errors
      setError(validation
        ? Object.values(validation).flat().join(' ')
        : err.response?.data?.message || 'Alamat gagal disimpan.')
    } finally {
      setSaving(false)
    }
  }

  const setDefault = async (address) => {
    setError('')
    setNotice('')
    try {
      await api.put(`/addresses/${address.id}`, { is_default: true })
      await loadAddresses()
      setNotice('Alamat utama berhasil diperbarui.')
    } catch (err) {
      setError(err.response?.data?.message || 'Alamat utama gagal diperbarui.')
    }
  }

  const deleteAddress = async (address) => {
    if (!window.confirm(`Hapus alamat "${address.label}"?`)) return
    setError('')
    setNotice('')
    try {
      await api.delete(`/addresses/${address.id}`)
      await loadAddresses()
      setNotice('Alamat berhasil dihapus.')
    } catch (err) {
      setError(err.response?.data?.message || 'Alamat gagal dihapus.')
    }
  }

  return (
    <section className="profile-address-panel">
      <div className="profile-extra-heading">
        <div>
          <span>ALAMAT PENGIRIMAN</span>
          <strong>Alamat Saya</strong>
          <p>Alamat tersimpan juga tersedia saat checkout.</p>
        </div>
        <button type="button" onClick={() => {
          setError('')
          setShowForm((value) => !value)
        }}>
          <Plus size={16} /> Tambah
        </button>
      </div>

      {error && <p className="profile-extra-error" role="alert">{error}</p>}
      {notice && <p className="profile-extra-success" role="status"><CheckCircle2 size={15} />{notice}</p>}

      {loading ? (
        <p className="profile-extra-muted">Memuat alamat...</p>
      ) : addresses.length === 0 ? (
        <p className="profile-extra-muted">Belum ada alamat. Kamu bisa menambahkannya sekarang atau nanti saat checkout.</p>
      ) : (
        <div className="profile-address-list">
          {addresses.map((address) => (
            <article className="profile-address-item" key={address.id}>
              <div className="profile-address-title">
                <strong><MapPin size={15} /> {address.label}</strong>
                {address.is_default && <span>Utama</span>}
              </div>
              <p><b>{address.recipient_name}</b> · {address.phone}</p>
              <p>{address.address_line}</p>
              <small>
                {[address.subdistrict, address.district, address.city, address.province, address.postal_code]
                  .filter(Boolean).join(', ')}
              </small>
              <div className="profile-address-actions">
                {!address.is_default && (
                  <button type="button" onClick={() => setDefault(address)}>
                    <Star size={14} /> Jadikan utama
                  </button>
                )}
                <button type="button" className="delete" onClick={() => deleteAddress(address)}>
                  <Trash2 size={14} /> Hapus
                </button>
              </div>
            </article>
          ))}
        </div>
      )}

      {showForm && (
        <form className="profile-address-form" onSubmit={saveAddress}>
          <strong>Tambah alamat baru</strong>
          <div className="profile-address-fields">
            <label>Label alamat
              <input name="label" value={form.label} onChange={updateField} required maxLength={50} />
            </label>
            <label>Nama penerima
              <input name="recipient_name" value={form.recipient_name} onChange={updateField} required maxLength={100} />
            </label>
            <label>Nomor penerima
              <input name="phone" type="tel" value={form.phone} onChange={updateField} required maxLength={20} />
            </label>
            <label>Provinsi
              <select value={form.provinceId} onChange={(event) => selectProvince(event.target.value)} required disabled={regionLoading}>
                <option value="">Pilih provinsi</option>
                {regions.provinces.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </label>
            <label>Kota/Kabupaten
              <select value={form.cityId} onChange={(event) => selectCity(event.target.value)} required disabled={!form.provinceId || regionLoading}>
                <option value="">Pilih kota/kabupaten</option>
                {regions.cities.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </label>
            <label>Kecamatan
              <select value={form.districtId} onChange={(event) => selectDistrict(event.target.value)} required disabled={!form.cityId || regionLoading}>
                <option value="">Pilih kecamatan</option>
                {regions.districts.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </label>
            <label>Kelurahan/Desa
              <select name="subdistrict" value={form.subdistrict} onChange={updateField} required disabled={!form.districtId || regionLoading}>
                <option value="">Pilih kelurahan/desa</option>
                {regions.villages.map((item) => <option key={item.id} value={item.name}>{item.name}</option>)}
              </select>
            </label>
            <label>Kode pos
              <input name="postal_code" inputMode="numeric" pattern="[0-9]{5}" value={form.postal_code} onChange={(event) => setForm((current) => ({ ...current, postal_code: event.target.value.replace(/\D/g, '').slice(0, 5) }))} required maxLength={5} />
            </label>
            <label className="profile-address-wide">Alamat lengkap
              <textarea name="address_line" value={form.address_line} onChange={updateField} required maxLength={500} rows={3} />
            </label>
          </div>
          <label className="profile-address-default">
            <input type="checkbox" name="is_default" checked={form.is_default} onChange={updateField} />
            Jadikan alamat utama
          </label>
          <div className="profile-address-form-actions">
            <button type="button" onClick={() => setShowForm(false)}>Batal</button>
            <button type="submit" disabled={saving || regionLoading}>
              {saving ? <LoaderCircle size={15} /> : <CheckCircle2 size={15} />}
              Simpan alamat
            </button>
          </div>
        </form>
      )}
    </section>
  )
}
