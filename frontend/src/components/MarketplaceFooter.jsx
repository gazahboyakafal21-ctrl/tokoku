import { Link } from 'react-router-dom'

export default function MarketplaceFooter() {
  return (
    <footer className="site-footer">
      <div className="container footer-inner">
        <Link className="brand footer-brand" to="/">
          <img className="brand-mark" src={`${import.meta.env.BASE_URL}favicon.svg`} alt="" />
          <span className="brand-wordmark">
            <span className="brand-title">SiTOKO</span>
            <span className="brand-tagline">- Serba Ada</span>
          </span>
        </Link>
        <p>Pilihan produk, layanan, dan usaha dari berbagai toko.</p>
        <span className="copyright">© 2026 SiTOKO - Serba Ada. Semua hak dilindungi.</span>
      </div>
    </footer>
  )
}
