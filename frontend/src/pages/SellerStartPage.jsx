import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  Store,
  Upload,
  ArrowLeft,
  LoaderCircle,
  PackageCheck,
  Boxes,
  WalletCards,
} from 'lucide-react'
import api from '../lib/api'
import './SellerPages.css'

function SellerStartPage() {
  const navigate = useNavigate()
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [regionLoading, setRegionLoading] = useState(false)
  const [regions, setRegions] = useState({
    provinces: [],
    cities: [],
    districts: [],
    villages: [],
  })
  const [form, setForm] = useState({
    name: '',
    slug: '',
    description: '',
    public_contact: '',
    payout_bank_code: 'bca',
    payout_account_holder: '',
    payout_account_number: '',
    logo: null,
    province: '',
    provinceId: '',
    city: '',
    cityId: '',
    district: '',
    districtId: '',
    subdistrict: '',
    postal_code: '',
    address_line: '',
  })
  const [slugEdited, setSlugEdited] = useState(false)
  const isEwalletPayout = ['gopay', 'ovo'].includes(form.payout_bank_code)

  const updateForm = (event) => {
    const { name, value } = event.target
    setForm((previous) => ({ ...previous, [name]: value }))
  }

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/seller/start', { replace: true })
      return
    }

    api.get('/seller/shop')
      .then(({ data }) => {
        if (data.has_shop) {
          navigate('/seller/dashboard', { replace: true })
        } else {
          setLoading(false)
        }
      })
      .catch((err) => {
        if (err.response?.status === 401) {
          sessionStorage.removeItem('tokoku_token')
          navigate('/auth?redirect=/seller/start', { replace: true })
          return
        }

        setError(err.response?.data?.message || 'Gagal memeriksa data toko.')
        setLoading(false)
      })
  }, [navigate])

  useEffect(() => {
    let active = true

    api.get('/regions/provinces')
      .then(({ data }) => {
        if (active) setRegions((current) => ({
          ...current,
          provinces: data.regions || [],
        }))
      })
      .catch((err) => {
        if (active) setError(err.response?.data?.message || 'Data provinsi belum dapat dimuat.')
      })

    return () => {
      active = false
    }
  }, [])

  const loadRegions = async (type, id) => {
    if (!id) return

    setRegionLoading(true)
    setError('')

    try {
      const { data } = await api.get(`/regions/${type}/${id}`)
      return data.regions || []
    } catch (err) {
      setError(err.response?.data?.message || 'Data wilayah belum dapat dimuat.')
      return []
    } finally {
      setRegionLoading(false)
    }
  }

  const selectProvince = async (provinceId) => {
    const province = regions.provinces.find((item) => item.id === provinceId)
    setForm((current) => ({
      ...current,
      province: province?.name || '',
      provinceId,
      city: '',
      cityId: '',
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      cities: [],
      districts: [],
      villages: [],
    }))

    const cities = await loadRegions('regencies', provinceId)
    setRegions((current) => ({ ...current, cities }))
  }

  const selectCity = async (cityId) => {
    const city = regions.cities.find((item) => item.id === cityId)
    setForm((current) => ({
      ...current,
      city: city?.name || '',
      cityId,
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      districts: [],
      villages: [],
    }))

    const districts = await loadRegions('districts', cityId)
    setRegions((current) => ({ ...current, districts }))
  }

  const selectDistrict = async (districtId) => {
    const district = regions.districts.find((item) => item.id === districtId)
    setForm((current) => ({
      ...current,
      district: district?.name || '',
      districtId,
      subdistrict: '',
    }))
    setRegions((current) => ({ ...current, villages: [] }))

    const villages = await loadRegions('villages', districtId)
    setRegions((current) => ({ ...current, villages }))
  }

  const makeSlug = (value) => value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')

  const updateName = (value) => {
    setForm((previous) => ({
      ...previous,
      name: value,
      slug: slugEdited ? previous.slug : makeSlug(value),
    }))
  }

  const submit = async (event) => {
    event.preventDefault()
    setError('')

    if (!sessionStorage.getItem('tokoku_token')) {
      navigate('/auth?redirect=/seller/start')
      return
    }

    const payload = new FormData()
    payload.append('name', form.name)
    payload.append('slug', form.slug)
    payload.append('description', form.description)
    if (form.public_contact.trim()) payload.append('public_contact', form.public_contact.trim())
    payload.append('payout_bank_code', form.payout_bank_code)
    payload.append('payout_account_holder', form.payout_account_holder.trim())
    payload.append('payout_account_number', form.payout_account_number.trim())
    payload.append('province', form.province)
    payload.append('city', form.city)
    payload.append('district', form.district)
    payload.append('subdistrict', form.subdistrict)
    payload.append('postal_code', form.postal_code)
    payload.append('address_line', form.address_line)
    if (form.logo) payload.append('logo', form.logo)

    setSubmitting(true)

    try {
      await api.post('/seller/shop', payload, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      navigate('/seller/dashboard', { replace: true })
    } catch (err) {
      const validationErrors = err.response?.data?.errors
      setError(
        validationErrors
          ? Object.values(validationErrors).flat().join(' ')
          : err.response?.data?.message || 'Toko gagal dibuat. Silakan coba lagi.'
      )
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) {
    return (
      <main className="seller-loading">
        <LoaderCircle className="seller-spinner" size={30} />
        <p>Memeriksa akun dan toko...</p>
      </main>
    )
  }

  return (
    <main className="seller-page">
      <div className="seller-page-top">
        <button type="button" className="seller-back" onClick={() => navigate('/')}>
          <ArrowLeft size={17} /> Kembali ke beranda
        </button>
        <span className="seller-brand">
          <Store size={19} />
          <span className="seller-brand-copy">
            <strong>SiTOKO - Serba Ada</strong>
            <small>Serba Ada</small>
          </span>
        </span>
      </div>

      <div className="seller-start-layout">
        <aside className="seller-start-story">
          <span className="seller-start-kicker">RUANG USAHA BARU</span>
          <h1>Semua yang kamu tawarkan, punya tempat.</h1>
          <p>
            Dari produk pilihan sampai keahlian yang kamu bangun, SiTOKO - Serba Ada membantu
            usahamu ditemukan lebih banyak orang.
          </p>
          <div className="seller-start-benefits">
            <div>
              <span><PackageCheck size={18} /></span>
              <p><strong>Etalase milikmu</strong><small>Kenalkan usaha dengan nama dan cerita sendiri.</small></p>
            </div>
            <div>
              <span><Boxes size={18} /></span>
              <p><strong>Produk &amp; layanan</strong><small>Kelola beragam yang kamu tawarkan dari satu tempat.</small></p>
            </div>
            <div>
              <span><WalletCards size={18} /></span>
              <p><strong>Usaha lebih tertata</strong><small>Pantau listing, pesanan, dan pencairan di dashboard.</small></p>
            </div>
          </div>
          <div className="seller-start-manifesto">
            <Store size={17} />
            <span>Serba ada, dimulai dari satu toko.</span>
          </div>
        </aside>

        <section className="seller-form-card">
          <header className="seller-form-heading">
            <div className="seller-heading-icon"><Store size={24} /></div>
            <div>
              <span className="seller-eyebrow">LANGKAH PERTAMA BERJUALAN</span>
              <h2>Kenalkan tokomu</h2>
              <p>Isi informasi ini agar pelanggan tahu siapa kamu dan apa yang kamu tawarkan.</p>
            </div>
          </header>

          {error && <div className="seller-error" role="alert">{error}</div>}

          <form onSubmit={submit} className="seller-form">
          <label>
            Nama toko <span>*</span>
            <input
              required
              maxLength={150}
              value={form.name}
              onChange={(event) => updateName(event.target.value)}
              placeholder="Contoh: Sudut Kreatif"
            />
          </label>

          <label>
            Username toko <span>*</span>
            <div className="seller-slug-input">
              <span>sitoko.id/</span>
              <input
                required
                maxLength={170}
                pattern="[a-z0-9]+(-[a-z0-9]+)*"
                value={form.slug}
                onChange={(event) => {
                  setSlugEdited(true)
                  setForm((previous) => ({
                    ...previous,
                    slug: makeSlug(event.target.value),
                  }))
                }}
                placeholder="sudut-kreatif"
              />
            </div>
            <small>Gunakan huruf kecil, angka, dan tanda hubung.</small>
          </label>

          <label>
            Deskripsi toko
            <textarea
              rows={4}
              maxLength={2000}
              value={form.description}
              onChange={(event) => setForm((previous) => ({
                ...previous,
                description: event.target.value,
              }))}
              placeholder="Ceritakan barang atau layanan yang kamu tawarkan..."
            />
          </label>

          <label>
            Kontak publik toko
            <input
              type="text"
              maxLength={100}
              value={form.public_contact}
              onChange={(event) => setForm((previous) => ({
                ...previous,
                public_contact: event.target.value,
              }))}
              placeholder="Contoh: WhatsApp 08xx atau @akun_toko"
            />
            <small>Opsional. Kontak ini akan ditampilkan kepada pengunjung toko.</small>
          </label>

          <div className="seller-address-heading">
            <strong>Metode pencairan</strong>
            <span>Pilih rekening bank atau e-wallet untuk menerima saldo hasil penjualan.</span>
          </div>
          <div className="seller-payout-account-grid">
            <label>
              Bank / E-wallet <span>*</span>
              <select
                required
                name="payout_bank_code"
                value={form.payout_bank_code}
                onChange={updateForm}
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
              <small>
                {isEwalletPayout
                  ? 'Gunakan nomor HP yang terdaftar di e-wallet, diawali 08 atau 62.'
                  : 'Pilih rekening bank untuk menerima pencairan saldo.'}
              </small>
            </label>
            <label>
              {isEwalletPayout ? 'Nama pemilik e-wallet' : 'Nama pemilik rekening'} <span>*</span>
              <input
                required
                name="payout_account_holder"
                maxLength={100}
                value={form.payout_account_holder}
                onChange={updateForm}
                autoComplete="name"
              />
            </label>
            <label>
              {isEwalletPayout ? 'Nomor HP e-wallet' : 'Nomor rekening'} <span>*</span>
              <input
                required
                name="payout_account_number"
                inputMode="numeric"
                pattern={isEwalletPayout ? '(?:62|08)[0-9]{7,12}' : '[0-9]{6,30}'}
                maxLength={isEwalletPayout ? 14 : 30}
                value={form.payout_account_number}
                onChange={(event) => setForm((current) => ({
                  ...current,
                  payout_account_number: event.target.value.replace(/\D/g, '').slice(0, isEwalletPayout ? 14 : 30),
                }))}
                autoComplete="off"
                placeholder={isEwalletPayout ? '08xxxxxxxxxx atau 62xxxxxxxxxx' : undefined}
              />
            </label>
          </div>

          <div className="seller-address-heading">
            <strong>Alamat toko</strong>
            <span>Pilih wilayah secara berurutan</span>
          </div>

          <div className="seller-address-grid">
            <label>
              Provinsi <span>*</span>
              <select
                required
                value={form.provinceId}
                onChange={(event) => selectProvince(event.target.value)}
              >
                <option value="">Pilih provinsi</option>
                {regions.provinces.map((province) => (
                  <option key={province.id} value={province.id}>{province.name}</option>
                ))}
              </select>
            </label>

            <label>
              Kota/Kabupaten <span>*</span>
              <select
                required
                disabled={!form.provinceId || regionLoading}
                value={form.cityId}
                onChange={(event) => selectCity(event.target.value)}
              >
                <option value="">
                  {regionLoading ? 'Memuat wilayah...' : 'Pilih kota/kabupaten'}
                </option>
                {regions.cities.map((city) => (
                  <option key={city.id} value={city.id}>{city.name}</option>
                ))}
              </select>
            </label>

            <label>
              Kecamatan <span>*</span>
              <select
                required
                disabled={!form.cityId || regionLoading}
                value={form.districtId}
                onChange={(event) => selectDistrict(event.target.value)}
              >
                <option value="">
                  {regionLoading ? 'Memuat wilayah...' : 'Pilih kecamatan'}
                </option>
                {regions.districts.map((district) => (
                  <option key={district.id} value={district.id}>{district.name}</option>
                ))}
              </select>
            </label>

            <label>
              Kelurahan/Desa <span>*</span>
              <select
                required
                disabled={!form.districtId || regionLoading}
                value={form.subdistrict}
                onChange={(event) => setForm((current) => ({
                  ...current,
                  subdistrict: event.target.value,
                }))}
              >
                <option value="">
                  {regionLoading ? 'Memuat wilayah...' : 'Pilih kelurahan/desa'}
                </option>
                {regions.villages.map((village) => (
                  <option key={village.id} value={village.name}>{village.name}</option>
                ))}
              </select>
            </label>

            <label>
              Kode pos <span>*</span>
              <input
                required
                inputMode="numeric"
                pattern="[0-9]{5}"
                maxLength={5}
                value={form.postal_code}
                onChange={(event) => setForm((current) => ({
                  ...current,
                  postal_code: event.target.value.replace(/\D/g, '').slice(0, 5),
                }))}
                placeholder="Contoh: 42111"
              />
            </label>
          </div>

          <label>
            Alamat lengkap <span>*</span>
            <textarea
              required
              rows={3}
              maxLength={500}
              value={form.address_line}
              onChange={(event) => setForm((current) => ({
                ...current,
                address_line: event.target.value,
              }))}
              placeholder="Nama jalan, nomor rumah, RT/RW, patokan..."
            />
          </label>

          <label>
            Logo toko
            <span className="seller-optional">Opsional · JPG, PNG, atau WEBP · Maks. 2 MB</span>
            <div className="seller-upload">
              <Upload size={20} />
              <span>{form.logo?.name || 'Pilih gambar logo toko'}</span>
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                onChange={(event) => setForm((previous) => ({
                  ...previous,
                  logo: event.target.files?.[0] || null,
                }))}
              />
            </div>
          </label>

          <button className="seller-submit" type="submit" disabled={submitting}>
            {submitting ? <><LoaderCircle className="seller-spinner" size={18} /> Membuat toko...</> : 'Buat toko sekarang'}
          </button>
          </form>

          <p className="seller-note">
            Toko baru akan ditinjau tim SiTOKO - Serba Ada sebelum mulai berjualan.
          </p>
        </section>
      </div>
    </main>
  )
}

export default SellerStartPage
