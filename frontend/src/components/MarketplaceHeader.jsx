import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import {
  CreditCard,
  LogOut,
  Menu,
  MessageCircle,
  Search,
  ShieldCheck,
  ShoppingCart,
  Store,
  Ticket,
  UserRound,
} from 'lucide-react'
import { useCart } from './CartContext.js'
import api from '../lib/api'
import { sendSellerHeartbeat } from '../lib/sellerHeartbeat'
import { useFeedback } from './FeedbackContext.js'
import '../App.css'

function HeaderSearchForm({ initialValue, onSearch }) {
  const [search, setSearch] = useState(initialValue)

  return (
    <form className="search-box" onSubmit={(event) => {
      event.preventDefault()
      onSearch(search)
    }}>
      <Search size={19} />
      <input
        value={search}
        onChange={(event) => setSearch(event.target.value)}
        placeholder="Cari produk, jasa, atau toko..."
        aria-label="Cari produk, jasa, atau toko"
      />
      <button type="submit">Cari</button>
    </form>
  )
}

export default function MarketplaceHeader() {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [searchParams] = useSearchParams()
  const { cartCount } = useCart()
  const { confirmAction } = useFeedback()
  const searchTerm = searchParams.get('search') || ''
  const [mobileMenu, setMobileMenu] = useState(false)
  const [user, setUser] = useState(null)

  useEffect(() => {
    const token = sessionStorage.getItem('tokoku_token')
    if (!token) return undefined

    let active = true
    api.get('/user')
      .then(({ data }) => {
        if (active) setUser(data.user ?? data)
      })
      .catch(() => {
        sessionStorage.removeItem('tokoku_token')
        if (active) setUser(null)
      })

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    const sendHeartbeat = () => {
      if (!sessionStorage.getItem('tokoku_token') || document.visibilityState !== 'visible') return
      sendSellerHeartbeat()?.catch(() => {})
    }

    sendHeartbeat()
    const interval = window.setInterval(sendHeartbeat, 60000)
    document.addEventListener('visibilitychange', sendHeartbeat)
    window.addEventListener('tokoku-auth-changed', sendHeartbeat)

    return () => {
      window.clearInterval(interval)
      document.removeEventListener('visibilitychange', sendHeartbeat)
      window.removeEventListener('tokoku-auth-changed', sendHeartbeat)
    }
  }, [])

  const handleSearch = (search) => {
    const query = search.trim()
    const target = pathname === '/services' ? '/services' : '/products'
    navigate(query ? `${target}?search=${encodeURIComponent(query)}` : target)
    setMobileMenu(false)
  }

  const handleLogout = async () => {
    const confirmed = await confirmAction({
      title: 'Keluar dari akun?',
      message: 'Apakah kamu yakin ingin logout dari SiTOKO - Serba Ada?',
      confirmText: 'Ya, Logout',
      cancelText: 'Batal',
      danger: true,
    })

    if (!confirmed) return

    try {
      await api.post('/logout')
    } catch (error) {
      console.error('Logout API:', error)
    } finally {
      sessionStorage.removeItem('tokoku_token')
      sessionStorage.removeItem('tokoku_cart')
      window.dispatchEvent(new Event('tokoku-auth-changed'))
      setUser(null)
      setMobileMenu(false)
    }
  }

  return (
    <>
      <div className="top-strip">
        <div className="container top-strip-inner">
          <span>Belanja mudah, jual lebih luas bersama SiTOKO - Serba Ada</span>
          <span className="top-strip-right">Marketplace barang & layanan edukasi terpercaya</span>
        </div>
      </div>

      <header className="site-header">
        <div className="container header-main">
          <Link className="brand" to="/" aria-label="SiTOKO - Serba Ada beranda">
            <img className="brand-mark" src={`${import.meta.env.BASE_URL}favicon.svg`} alt="" />
            <span className="brand-wordmark">
              <span className="brand-title">SiTOKO</span>
              <span className="brand-tagline">- Serba Ada</span>
            </span>
          </Link>

          <HeaderSearchForm key={searchTerm} initialValue={searchTerm} onSearch={handleSearch} />

          <div className="header-actions">
            <Link
              to="/cart"
              className="icon-action"
              aria-label={`Keranjang, ${cartCount} barang`}
            >
              <ShoppingCart size={21} />
              <span className="cart-dot">{cartCount}</span>
            </Link>
            {user ? (
              <div className="user-session">
                <Link to="/profile" className="user-session-name">
                  <UserRound size={17} />
                  {user.name}
                </Link>
                <button type="button" className="logout-button" onClick={handleLogout}>
                  <LogOut size={16} /> Keluar
                </button>
              </div>
            ) : (
              <Link className="login-button" to="/auth">
                <UserRound size={17} /> Masuk
              </Link>
            )}
            <button
              type="button"
              className="mobile-menu-button"
              onClick={() => setMobileMenu((open) => !open)}
              aria-label={mobileMenu ? 'Tutup menu' : 'Buka menu'}
              aria-expanded={mobileMenu}
            >
              <Menu size={23} />
            </button>
          </div>
        </div>

        <nav className={`main-nav ${mobileMenu ? 'nav-open' : ''}`}>
          <div className="container nav-inner">
            <Link className={`nav-link ${pathname === '/' ? 'active' : ''}`} to="/">Beranda</Link>
            <Link className={`nav-link ${pathname === '/products' ? 'active' : ''}`} to="/products">
              Jelajahi Produk
            </Link>
            <Link className={`nav-link ${pathname === '/services' ? 'active' : ''}`} to="/services">
              Layanan Edukasi
            </Link>
            {user?.role === 'member' && (
              <Link className={`nav-link ${pathname === '/messages' ? 'active' : ''}`} to="/messages">
                <MessageCircle size={15} /> Pesan
              </Link>
            )}
            {user?.role === 'member' && (
              <Link className="nav-link" to="/customer-service">Bantuan</Link>
            )}
            {user?.role === 'admin' && (
              <>
                <Link className="nav-link" to="/customer-service">Bantuan pelanggan</Link>
                <Link className="sell-link" to="/admin/insights"><ShieldCheck size={16} /> Insight & Payout</Link>
                <Link className="sell-link" to="/admin/moderation"><ShieldCheck size={16} /> Moderasi</Link>
                <Link className="sell-link" to="/admin/payments"><CreditCard size={16} /> Pembayaran</Link>
                <Link className="sell-link" to="/admin/vouchers"><Ticket size={16} /> Voucher</Link>
              </>
            )}
            <Link className="sell-link" to="/seller/start"><Store size={16} /> Mulai Berjualan</Link>
          </div>
        </nav>
      </header>
    </>
  )
}
