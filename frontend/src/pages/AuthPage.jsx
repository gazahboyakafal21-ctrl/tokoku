import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import {
  Mail,
  Lock,
  UserRound,
  ArrowRight,
  Eye,
  EyeOff,
  Smartphone,
  ShieldCheck,
  ArrowLeft,
} from 'lucide-react'
import api from '../lib/api'
import './AuthPage.css'

export default function AuthPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const requestedRedirect = searchParams.get('redirect')
  const redirectPath = requestedRedirect?.startsWith('/') && !requestedRedirect.startsWith('//')
    ? requestedRedirect
    : '/'

  const [step, setStep] = useState(
    searchParams.get('mode') === 'register' ? 'register' : 'login'
  )

  const [form, setForm] = useState({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    code: '',
  })

  const [challengeId, setChallengeId] = useState('')
  const [passwordRecoveryChallengeId, setPasswordRecoveryChallengeId] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [suspensionInfo, setSuspensionInfo] = useState(null)
  const [appealMessage, setAppealMessage] = useState('')
  const [appealSubmitted, setAppealSubmitted] = useState(false)

  useEffect(() => {
    if (sessionStorage.getItem('tokoku_token')) {
      navigate(redirectPath, { replace: true })
    }
  }, [navigate, redirectPath])

  const updateForm = (event) => {
    const { name, value } = event.target
    setForm((previous) => ({
      ...previous,
      [name]: name === 'code' ? value.replace(/\D/g, '').slice(0, 6) : value,
    }))
  }

  const execute = async (callback) => {
    setError('')
    setMessage('')
    setSuspensionInfo(null)
    setAppealSubmitted(false)
    setLoading(true)

    try {
      await callback()
    } catch (err) {
      const data = err.response?.data
      if (data?.account_status === 'suspended') {
        setSuspensionInfo({ reason: data.suspension_reason || '' })
        setAppealSubmitted(Boolean(data.appeal_submitted))
      }
      const validationErrors = data?.errors
        ? Object.values(data.errors).flat().join(' ')
        : ''

      setError(
        validationErrors
        || data?.message
        || 'Terjadi kesalahan. Silakan coba kembali.'
      )
    } finally {
      setLoading(false)
    }
  }

  const handleRegister = (event) => {
    event.preventDefault()

    execute(async () => {
      const response = await api.post('/register', {
        name: form.name,
        email: form.email,
        phone: form.phone,
        password: form.password,
        password_confirmation: form.password_confirmation,
      })

      setChallengeId(response.data.challenge_id)
      setForm((previous) => ({ ...previous, code: '' }))
      setStep('register_email_otp')
      setMessage(response.data.message)
    })
  }

  const verifyRegistrationEmail = (event) => {
    event.preventDefault()

    execute(async () => {
      const response = await api.post('/registration/verify-email', {
        challenge_id: challengeId,
        code: form.code,
      })

      if (!response.data.token) {
        setError('Token login tidak diterima. Silakan coba kembali.')
        return
      }

      sessionStorage.setItem('tokoku_token', response.data.token)
      window.dispatchEvent(new Event('tokoku-auth-changed'))
      navigate(redirectPath, { replace: true })
    })
  }

  const resendRegistrationOtp = () => {
    execute(async () => {
      const response = await api.post('/registration/resend-email', {
        email: form.email,
      })

      if (response.data.challenge_id) {
        setChallengeId(response.data.challenge_id)
        setForm((previous) => ({ ...previous, code: '' }))
      }

      setMessage(response.data.message)
    })
  }

  const handleLogin = (event) => {
    event.preventDefault()

    execute(async () => {
      try {
        const response = await api.post('/login', {
          email: form.email,
          password: form.password,
          channel: 'email',
        })

        if (response.data.next_step === 'verify_registration_email') {
          setChallengeId(response.data.challenge_id || '')
          setForm((previous) => ({ ...previous, code: '' }))
          setStep('register_email_otp')
          setMessage(response.data.message)
          return
        }

        setChallengeId(response.data.challenge_id)
        setForm((previous) => ({ ...previous, code: '' }))
        setStep('login_otp')
        setMessage(response.data.message)
      } catch (err) {
        const nextStep = err.response?.data?.next_step

        if (nextStep === 'verify_email') {
          await api.post('/account/verify-email/request', {
            email: form.email,
          })

          setForm((previous) => ({ ...previous, code: '' }))
          setStep('legacy_email_otp')
          setMessage('Email akun lama perlu diverifikasi. Periksa kotak masuk email.')
          return
        }

        throw err
      }
    })
  }

  const verifyLogin = (event) => {
    event.preventDefault()

    execute(async () => {
      const response = await api.post('/login/verify-otp', {
        challenge_id: challengeId,
        code: form.code,
      })

      if (!response.data.token) {
        throw new Error('Token login tidak diterima. Silakan coba kembali.')
      }

      sessionStorage.setItem('tokoku_token', response.data.token)
      window.dispatchEvent(new Event('tokoku-auth-changed'))
      navigate(redirectPath, { replace: true })
    })
  }

  const submitSuspensionAppeal = async (event) => {
    event.preventDefault()
    setError('')
    setMessage('')
    setLoading(true)

    try {
      const { data } = await api.post('/suspension-appeals/account', {
        email: form.email,
        password: form.password,
        message: appealMessage.trim(),
      })
      setAppealSubmitted(true)
      setMessage(data.message)
    } catch (err) {
      const data = err.response?.data
      setError(data?.message || 'Sanggahan gagal dikirim. Silakan coba kembali.')
      if (data?.appeal_submitted) setAppealSubmitted(true)
    } finally {
      setLoading(false)
    }
  }

  const verifyLegacyEmail = (event) => {
    event.preventDefault()

    execute(async () => {
      await api.post('/account/verify-email/confirm', {
        email: form.email,
        code: form.code,
      })

      setForm((previous) => ({ ...previous, code: '' }))
      setStep('login')
      setMessage('Email akun lama berhasil diverifikasi. Silakan login kembali.')
    })
  }

  const requestPasswordRecovery = async () => {
    const response = await api.post('/password-recovery/request', {
      email: form.email,
    })

    setPasswordRecoveryChallengeId(response.data.challenge_id)
    setForm((previous) => ({
      ...previous,
      code: '',
      password: '',
      password_confirmation: '',
    }))
    setStep('password_recovery_email_otp')
    setMessage(response.data.message || 'Jika email terdaftar dan memenuhi syarat, kode verifikasi akan dikirim.')
  }

  const handlePasswordRecoveryRequest = (event) => {
    event.preventDefault()
    execute(requestPasswordRecovery)
  }

  const verifyPasswordRecoveryEmail = (event) => {
    event.preventDefault()

    execute(async () => {
      const response = await api.post('/password-recovery/verify', {
        challenge_id: passwordRecoveryChallengeId,
        code: form.code,
      })

      setForm((previous) => ({
        ...previous,
        code: '',
        password: '',
        password_confirmation: '',
      }))
      setStep('password_recovery_new_password')
      setMessage(response.data.message || 'Email berhasil diverifikasi. Silakan buat password baru.')
    })
  }

  const resetPassword = (event) => {
    event.preventDefault()

    execute(async () => {
      const response = await api.post('/password-recovery/reset', {
        challenge_id: passwordRecoveryChallengeId,
        password: form.password,
        password_confirmation: form.password_confirmation,
      })

      setPasswordRecoveryChallengeId('')
      setForm((previous) => ({
        ...previous,
        email: '',
        password: '',
        password_confirmation: '',
        code: '',
      }))
      setStep('login')
      setMessage(response.data.message || 'Password berhasil diperbarui. Silakan login kembali.')
    })
  }

  const resetToLogin = () => {
    setStep('login')
    setError('')
    setMessage('')
    setPasswordRecoveryChallengeId('')
    setForm((previous) => ({
      ...previous,
      email: '',
      code: '',
      password: '',
      password_confirmation: '',
    }))
  }

  const isOtpStep = [
    'register_email_otp',
    'login_otp',
    'legacy_email_otp',
    'password_recovery_email_otp',
  ].includes(step)

  const titles = {
    login: 'Selamat datang kembali!',
    register: 'Buat akun SiTOKO - Serba Ada',
    register_email_otp: 'Verifikasi email',
    login_otp: 'Verifikasi login',
    legacy_email_otp: 'Verifikasi akun lama',
    password_recovery_email_request: 'Lupa Password',
    password_recovery_email_otp: 'Verifikasi email',
    password_recovery_new_password: 'Buat password baru',
  }

  const descriptions = {
    login: 'Masuk untuk mulai belanja dan mengembangkan tokomu.',
    register: 'Daftar dan nikmati kemudahan belanja serta berjualan.',
    register_email_otp: 'Masukkan enam digit kode yang kami kirim ke email kamu.',
    login_otp: 'Masukkan kode OTP untuk menyelesaikan proses login.',
    legacy_email_otp: 'Akun lama perlu menyelesaikan verifikasi email terlebih dahulu.',
    password_recovery_email_request: 'Masukkan email yang terdaftar di akun SiTOKO - Serba Ada.',
    password_recovery_email_otp: 'Masukkan enam digit kode yang dikirim ke email akunmu.',
    password_recovery_new_password: 'Buat password baru minimal 8 karakter. Kamu perlu login kembali setelah password diperbarui.',
  }

  const submitHandlers = {
    register: handleRegister,
    register_email_otp: verifyRegistrationEmail,
    login: handleLogin,
    login_otp: verifyLogin,
    legacy_email_otp: verifyLegacyEmail,
    password_recovery_email_request: handlePasswordRecoveryRequest,
    password_recovery_email_otp: verifyPasswordRecoveryEmail,
    password_recovery_new_password: resetPassword,
  }

  const submitLabels = {
    login: 'Masuk ke SiTOKO - Serba Ada',
    register: 'Buat Akun',
    register_email_otp: 'Verifikasi Email',
    login_otp: 'Verifikasi dan Masuk',
    legacy_email_otp: 'Verifikasi Email',
    password_recovery_email_request: 'Kirim Kode ke Email',
    password_recovery_email_otp: 'Verifikasi Email',
    password_recovery_new_password: 'Simpan Password Baru',
  }

  return (
    <main className="auth-page">
      <section className="auth-card">
        <Link to="/" className="auth-brand">
          <span className="brand-wordmark">
            <span className="brand-title">SiTOKO</span>
            <span className="brand-tagline">- Serba Ada</span>
          </span>
        </Link>

        <div className="auth-heading">
          <h1>{titles[step]}</h1>
          <p>{descriptions[step]}</p>
        </div>

        {(step === 'login' || step === 'register') && (
          <div className="auth-tabs">
            <button
              type="button"
              className={step === 'login' ? 'active' : ''}
              onClick={() => {
                setStep('login')
                setError('')
                setMessage('')
                setForm((previous) => ({
                  ...previous,
                  email: '',
                  password: '',
                  password_confirmation: '',
                }))
              }}
            >
              Masuk
            </button>
            <button
              type="button"
              className={step === 'register' ? 'active' : ''}
              onClick={() => {
                setStep('register')
                setError('')
                setMessage('')
                setForm((previous) => ({
                  ...previous,
                  email: '',
                  password: '',
                  password_confirmation: '',
                }))
              }}
            >
              Daftar
            </button>
          </div>
        )}

        <form
          onSubmit={submitHandlers[step]}
          className="auth-form"
          autoComplete="off"
        >
          {step === 'register' && (
            <>
              <label>
                Nama lengkap
                <span className="auth-input">
                  <UserRound size={18} />
                  <input
                    name="name"
                    value={form.name}
                    onChange={updateForm}
                    placeholder="Masukkan nama lengkap"
                    required
                    maxLength={255}
                  />
                </span>
              </label>

              <label>
                Nomor HP
                <span className="auth-input">
                  <Smartphone size={18} />
                  <input
                    type="tel"
                    name="phone"
                    value={form.phone}
                    onChange={updateForm}
                    placeholder="Contoh: 081234567890"
                    required
                    maxLength={20}
                  />
                </span>
              </label>
            </>
          )}

          {[
            'login',
            'register',
            'legacy_email_otp',
            'password_recovery_email_request',
            'password_recovery_email_otp',
          ].includes(step) && (
            <label>
              Email
              <span className="auth-input">
                <Mail size={18} />
                <input
                  type="email"
                  name="email"
                  value={form.email}
                  onChange={updateForm}
                  placeholder="nama@email.com"
                  required
                  autoComplete="off"
                  readOnly={[
                    'legacy_email_otp',
                    'password_recovery_email_otp',
                  ].includes(step)}
                />
              </span>
            </label>
          )}

          {['login', 'register', 'password_recovery_new_password'].includes(step) && (
            <label>
              {step === 'password_recovery_new_password' ? 'Password baru' : 'Password'}
              <span className="auth-input">
                <Lock size={18} />
                <input
                  type={showPassword ? 'text' : 'password'}
                  name="password"
                  value={form.password}
                  onChange={updateForm}
                  placeholder="Minimal 8 karakter"
                  required
                  minLength={8}
                  autoComplete={step === 'login' ? 'current-password' : 'new-password'}
                />
                <button
                  type="button"
                  className="auth-password-toggle"
                  onClick={() => setShowPassword((visible) => !visible)}
                  aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                  aria-pressed={showPassword}
                  disabled={loading}
                >
                  {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </span>
            </label>
          )}

          {['register', 'password_recovery_new_password'].includes(step) && (
            <label>
              Konfirmasi password
              <span className="auth-input">
                <Lock size={18} />
                <input
                  type={showPasswordConfirmation ? 'text' : 'password'}
                  name="password_confirmation"
                  value={form.password_confirmation}
                  onChange={updateForm}
                  placeholder="Ulangi password"
                  required
                  minLength={8}
                  autoComplete="new-password"
                />
                <button
                  type="button"
                  className="auth-password-toggle"
                  onClick={() => setShowPasswordConfirmation((visible) => !visible)}
                  aria-label={showPasswordConfirmation ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'}
                  aria-pressed={showPasswordConfirmation}
                  disabled={loading}
                >
                  {showPasswordConfirmation ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </span>
            </label>
          )}

          {isOtpStep && (
            <label>
              Kode OTP
              <span className="auth-input auth-otp-input">
                <ShieldCheck size={19} />
                <input
                  type="text"
                  name="code"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  value={form.code}
                  onChange={updateForm}
                  placeholder="Masukkan 6 digit kode"
                  maxLength={6}
                  pattern="[0-9]{6}"
                  required
                />
              </span>
              <small className="auth-hint">
                Kode berlaku selama 5 menit. Jangan bagikan kode ini kepada siapa pun.
              </small>
            </label>
          )}

          {step === 'register_email_otp' && (
            <button
              className="auth-resend-button"
              type="button"
              onClick={resendRegistrationOtp}
              disabled={loading}
            >
              {loading ? 'Memproses...' : 'Kirim ulang kode OTP'}
            </button>
          )}

          {error && <div className="auth-error">{error}</div>}
          {message && <div className="auth-success">{message}</div>}

          <button className="auth-submit" type="submit" disabled={loading}>
            {loading ? 'Memproses...' : submitLabels[step]}
            {!loading && <ArrowRight size={18} />}
          </button>
        </form>

        {suspensionInfo && ['login', 'login_otp'].includes(step) && (
          <section className="auth-suspension-appeal">
            <h2>Akun ditangguhkan</h2>
            <p>
              <strong>Alasan dari administrator:</strong>{' '}
              {suspensionInfo.reason || 'Hubungi tim SiTOKO - Serba Ada untuk informasi lebih lanjut.'}
            </p>
            {appealSubmitted ? (
              <div className="auth-appeal-submitted" role="status">
                Permohonan sanggahan sudah diterima dan menunggu peninjauan administrator.
              </div>
            ) : (
              <form className="auth-appeal-form" onSubmit={submitSuspensionAppeal}>
                <label htmlFor="account-appeal-message">Sanggahan atau permintaan pembukaan akun</label>
                <textarea
                  id="account-appeal-message"
                  value={appealMessage}
                  onChange={(event) => setAppealMessage(event.target.value)}
                  minLength={20}
                  maxLength={2000}
                  rows={4}
                  required
                  placeholder="Jelaskan mengapa akun perlu ditinjau kembali (minimal 20 karakter)."
                />
                <button type="submit" className="auth-appeal-submit" disabled={loading}>
                  {loading ? 'Mengirim...' : 'Kirim sanggahan'}
                </button>
              </form>
            )}
          </section>
        )}

        {step === 'login' && (
          <>
            <button
              type="button"
              className="auth-text-button"
              onClick={() => {
                setError('')
                setMessage('')
                setStep('password_recovery_email_request')
              }}
              disabled={loading}
            >
              Lupa password?
            </button>
          </>
        )}

        {step === 'legacy_email_otp' && (
          <p className="auth-hint auth-extra-hint">
            Setelah email terverifikasi, silakan masuk kembali.
          </p>
        )}

        {step !== 'login' && step !== 'register' && (
          <button
            type="button"
            className="auth-back-button"
            onClick={resetToLogin}
            disabled={loading}
          >
            <ArrowLeft size={16} />
            Kembali ke halaman masuk
          </button>
        )}

        {(step === 'login' || step === 'register') && (
          <p className="auth-switch">
            {step === 'login' ? 'Belum punya akun?' : 'Sudah punya akun?'}
            <button
              type="button"
              onClick={() => {
                setStep(step === 'login' ? 'register' : 'login')
                setError('')
                setMessage('')
                setForm((previous) => ({
                  ...previous,
                  email: '',
                  password: '',
                  password_confirmation: '',
                }))
              }}
            >
              {step === 'login' ? ' Daftar sekarang' : ' Masuk'}
            </button>
          </p>
        )}

        <Link to="/" className="auth-back">← Kembali ke beranda</Link>
      </section>
    </main>
  )
}
