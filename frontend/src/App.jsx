import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  ArrowRight,
  ArrowUpRight,
  BookOpen,
  GraduationCap,
  Package,
  ShieldCheck,
  ShoppingBag,
  Store,
} from 'lucide-react'
import ListingCard from './components/ListingCard.jsx'
import MarketplaceFooter from './components/MarketplaceFooter.jsx'
import MarketplaceHeader from './components/MarketplaceHeader.jsx'
import api from './lib/api'
import { getStorageUrl, mapListing } from './lib/catalog'

function HeroListingTile({ listing, index }) {
  const [imageError, setImageError] = useState(false)
  const Icon = listing.icon

  return (
    <Link
      to={`/listing/${encodeURIComponent(listing.slug)}`}
      className={`hero-showcase-item hero-showcase-item-${index + 1}`}
      aria-label={`Lihat ${listing.name}`}
    >
      {imageError ? (
        <span className="hero-showcase-fallback"><Icon size={28} /></span>
      ) : (
        <img
          src={getStorageUrl(listing.imagePath)}
          alt=""
          loading="lazy"
          decoding="async"
          onError={() => setImageError(true)}
        />
      )}
      <span className="hero-showcase-shade" />
      <span className="hero-showcase-caption">
        <small>{listing.category}</small>
        <strong>{listing.name}</strong>
      </span>
      <span className="hero-showcase-open"><ArrowUpRight size={15} /></span>
    </Link>
  )
}

function App() {
  const [featuredListings, setFeaturedListings] = useState([])
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(false)

  useEffect(() => {
    let active = true
    api.get('/catalog/listings', {
      params: { type: 'product', sort: 'popular' },
    })
      .then(({ data }) => {
        if (active) setFeaturedListings((data.data || []).slice(0, 8).map(mapListing))
      })
      .catch((error) => {
        console.error('Produk beranda:', error)
        if (active) setLoadError(true)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  const heroListings = featuredListings.filter((listing) => listing.imagePath).slice(0, 3)

  return (
    <div className="app-shell">
      <MarketplaceHeader />
      <main>
        <section className="hero-section">
          <div className="container hero-grid">
            <div className="hero-content">
              <div className="hero-eyebrow"><ShieldCheck size={15} /> Toko aktif dan produk tersedia</div>
              <h1>Belanja dari toko pilihan. <span>Temukan yang kamu butuhkan.</span></h1>
              <p>Jelajahi barang tersedia dan layanan edukasi dari berbagai toko di SiTOKO - Serba Ada.</p>
              <div className="hero-buttons">
                <Link to="/products" className="primary-button">Jelajahi Produk <ArrowRight size={17} /></Link>
                <Link to="/services" className="secondary-button"><GraduationCap size={17} /> Lihat Layanan</Link>
              </div>
              <div className="hero-trust">
                <span className="note-icon"><Store size={18} /></span>
                <span><strong>Belanja dari toko aktif</strong><br />Produk ditampilkan saat stok tersedia</span>
              </div>
            </div>
            <div className="hero-art" role="group" aria-label="Pilihan kategori SiTOKO - Serba Ada">
              <div className="hero-main-card">
                <div className="hero-card-top">
                  <span className="hero-card-label">RUANG PILIHAN SITOKO</span>
                  <span className="hero-sparkle"><Store size={18} /></span>
                </div>
                {heroListings.length ? (
                  <div className={`hero-showcase-grid has-${heroListings.length}`}>
                    {heroListings.map((listing, index) => (
                      <HeroListingTile key={listing.id} listing={listing} index={index} />
                    ))}
                  </div>
                ) : (
                  <div
                    className="hero-showcase-illustration"
                    role="img"
                    aria-label="Ilustrasi etalase SiTOKO - Serba Ada"
                  >
                    <div className="hero-illustration-glow" />
                    <span className="hero-illustration-shop"><Store size={39} /></span>
                    <span className="hero-illustration-item is-bag"><ShoppingBag size={21} /></span>
                    <span className="hero-illustration-item is-book"><BookOpen size={20} /></span>
                    <span className="hero-illustration-item is-package"><Package size={19} /></span>
                    <span className="hero-illustration-caption">Produk · layanan · ide baik</span>
                  </div>
                )}
                <div className="hero-curation">
                  <div className="hero-curation-copy">
                    <span>SITOKO · SERBA ADA</span>
                    <strong>Temukan yang pas untukmu.</strong>
                    <p>Dari kebutuhan harian sampai keahlian baru.</p>
                  </div>
                  <div className="hero-curation-links">
                    <Link to="/products" className="hero-curation-link">
                      <span className="hero-curation-icon"><ShoppingBag size={19} /></span>
                      <span><strong>Produk pilihan</strong><small>Jelajahi katalog toko</small></span>
                      <ArrowRight size={17} />
                    </Link>
                    <Link to="/services" className="hero-curation-link">
                      <span className="hero-curation-icon is-violet"><GraduationCap size={19} /></span>
                      <span><strong>Layanan edukasi</strong><small>Belajar dari para ahli</small></span>
                      <ArrowRight size={17} />
                    </Link>
                  </div>
                </div>
                <div className="hero-card-bottom"><span>Belanja lebih mudah. Dukungan lebih dekat.</span></div>
              </div>
            </div>
          </div>
        </section>

        <section className="benefits-section">
          <div className="container benefits-grid">
            <div className="benefit">
              <span className="benefit-icon"><ShoppingBag size={20} /></span>
              <span><strong>Barang tersedia</strong><small>Stok aktif dari berbagai toko</small></span>
            </div>
            <div className="benefit">
              <span className="benefit-icon green-icon"><GraduationCap size={21} /></span>
              <span><strong>Layanan edukasi</strong><small>Pilihan layanan dari penjual</small></span>
            </div>
            <div className="benefit">
              <span className="benefit-icon purple-icon"><Store size={20} /></span>
              <span><strong>Berbagai toko</strong><small>Temukan penjual pilihanmu</small></span>
            </div>
            <div className="benefit">
              <span className="benefit-icon orange-icon"><ShieldCheck size={20} /></span>
              <span><strong>Toko aktif</strong><small>Hasil dari toko yang tersedia</small></span>
            </div>
          </div>
        </section>

        <section className="section-block product-section">
          <div className="container">
            <div className="section-heading">
              <div>
                <span className="section-kicker">DARI TOKO AKTIF</span>
                <h2>Produk terlaris</h2>
                <p>Diurutkan dari jumlah pesanan selesai, lalu produk terbaru.</p>
              </div>
              <Link className="text-link" to="/products?sort=popular">
                Jelajahi Produk <ArrowRight size={16} />
              </Link>
            </div>

            {loadError ? (
              <div className="empty-state">Produk gagal dimuat. Silakan coba lagi.</div>
            ) : loading ? (
              <div className="empty-state">Memuat produk tersedia...</div>
            ) : featuredListings.length ? (
              <div className="product-grid">
                {featuredListings.map((listing) => (
                  <ListingCard listing={listing} key={listing.id} />
                ))}
              </div>
            ) : (
              <div className="empty-state">Belum ada produk dengan stok tersedia dari toko aktif.</div>
            )}
          </div>
        </section>

        <section className="seller-banner">
          <div className="container seller-banner-inner">
            <div>
              <span className="section-kicker">LAYANAN EDUKASI</span>
              <h2>Temukan layanan belajar dan kreativitas dari berbagai toko.</h2>
              <p>Lihat semua layanan yang tersedia di katalog SiTOKO - Serba Ada.</p>
            </div>
            <Link to="/services" className="seller-cta">Lihat semua layanan <ArrowRight size={17} /></Link>
          </div>
        </section>
      </main>
      <MarketplaceFooter />
    </div>
  )
}

export default App
