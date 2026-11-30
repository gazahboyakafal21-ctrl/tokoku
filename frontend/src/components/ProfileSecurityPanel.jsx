import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { CheckCircle2, KeyRound, LoaderCircle, Lock, Mail, ShieldCheck } from 'lucide-react'
import api from '../lib/api'
import './ProfileSecurityPanel.css'

export default function ProfileSecurityPanel() {
  const navigate = useNavigate()
  const [step, setStep] = useState('start')
  const [challengeId, setChallengeId] = useState('')
  const [code, setCode] = useState('')
  const [currentPassword, setCurrentPassword] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const showError = (err, fallback) => {
    const errors = err.response?.data?.errors
    setError(errors ? Object.values(errors).flat().join(' ') : err.response?.data?.message || fallback)
  }

  const requestOtp = async () => {
    setLoading(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post('/profile/password/change/request')
      setChallengeId(data.challenge_id)
      setCode('')
      setStep('otp')
      setNotice(data.message)
    } catch (err) {
      showError(err, 'Gagal mengirim OTP.')
    } finally {
      setLoading(false)
    }
  }

  const verifyOtp = async (event) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post('/profile/password/change/verify', {
        challenge_id: challengeId,
        code,
      })
      setStep('password')
      setNotice(data.message)
    } catch (err) {
      showError(err, 'Kode OTP gagal diverifikasi.')
    } finally {
      setLoading(false)
    }
  }

  const savePassword = async (event) => {
    event.preventDefault()
    setLoading(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post('/profile/password/change/confirm', {
        challenge_id: challengeId,
        current_password: currentPassword,
        password,
        password_confirmation: confirmation,
      })
      sessionStorage.removeItem('tokoku_token')
      setCurrentPassword('')
      setPassword('')
      setConfirmation('')
      setStep('success')
      setNotice(data.message)
    } catch (err) {
      showError(err, 'Password gagal diperbarui.')
    } finally {
      setLoading(false)
    }
  }

  const goToRecovery = async () => {
    if (loading) return
    setLoading(true)
    try {
      await api.post('/logout')
    } catch {
      // Reset password akan mencabut seluruh token setelah berhasil.
    } finally {
      sessionStorage.removeItem('tokoku_token')
      navigate('/auth?mode=recovery', { replace: true })
    }
  }

  const cancel = () => {
    setStep('start')
    setChallengeId('')
    setCode('')
    setCurrentPassword('')
    setPassword('')
    setConfirmation('')
    setError('')
    setNotice('')
  }

  return (
    <section className="profile-security-panel">
      <div className="profile-extra-heading">
        <div>
          <span>KEAMANAN AKUN</span>
          <strong>Ubah Password</strong>
          <p>Verifikasi email diperlukan sebelum password dapat diubah.</p>
        </div>
        <span className="profile-security-icon"><ShieldCheck size={20} /></span>
      </div>

      {error && <p className="profile-security-error" role="alert">{error}</p>}
      {notice && <p className="profile-security-notice" role="status">{notice}</p>}

      {step === 'start' && (
        <div className="profile-security-start">
          <p>Kode OTP akan dikirim ke email akunmu. Setelah verifikasi, masukkan password lama dan password baru.</p>
          <button type="button" onClick={requestOtp} disabled={loading}>
            {loading ? <LoaderCircle size={16} className="profile-security-spin" /> : <Mail size={16} />}
            Kirim OTP ke Email
          </button>
          <button type="button" className="profile-security-forgot" onClick={goToRecovery} disabled={loading}>
            Lupa password lama?
          </button>
        </div>
      )}

      {step === 'otp' && (
        <form className="profile-security-form" onSubmit={verifyOtp}>
          <label>Kode OTP email
            <input
              value={code}
              onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
              inputMode="numeric"
              pattern="[0-9]{6}"
              autoComplete="one-time-code"
              placeholder="Masukkan 6 digit kode"
              minLength={6}
              maxLength={6}
              required
            />
          </label>
          <div className="profile-security-actions">
            <button type="button" className="secondary" onClick={cancel} disabled={loading}>Batal</button>
            <button type="submit" disabled={loading || code.length !== 6}>
              {loading ? <LoaderCircle size={16} className="profile-security-spin" /> : <CheckCircle2 size={16} />}
              Verifikasi OTP
            </button>
          </div>
        </form>
      )}

      {step === 'password' && (
        <form className="profile-security-form" onSubmit={savePassword}>
          <label>Password lama
            <span className="profile-security-input">
              <Lock size={16} />
              <input type="password" value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} autoComplete="current-password" required />
            </span>
          </label>
          <label>Password baru
            <span className="profile-security-input">
              <KeyRound size={16} />
              <input type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="new-password" minLength={8} required />
            </span>
          </label>
          <label>Konfirmasi password baru
            <span className="profile-security-input">
              <KeyRound size={16} />
              <input type="password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="new-password" minLength={8} required />
            </span>
          </label>
          <small>Password baru minimal 8 karakter dan harus berbeda dari password lama.</small>
          <div className="profile-security-actions">
            <button type="button" className="secondary" onClick={cancel} disabled={loading}>Batal</button>
            <button type="submit" disabled={loading || !currentPassword || password.length < 8 || password !== confirmation || password === currentPassword}>
              {loading ? <LoaderCircle size={16} className="profile-security-spin" /> : <ShieldCheck size={16} />}
              Simpan Password Baru
            </button>
          </div>
        </form>
      )}

      {step === 'success' && (
        <div className="profile-security-success">
          <CheckCircle2 size={24} />
          <strong>Password berhasil diubah</strong>
          <p>Sesi lama sudah dicabut. Silakan login kembali dengan password baru.</p>
          <button type="button" onClick={() => navigate('/auth', { replace: true })}>Login kembali</button>
        </div>
      )}
    </section>
  )
}
