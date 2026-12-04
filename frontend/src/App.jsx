import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight, GraduationCap, ShieldCheck } from 'lucide-react'
import ListingCard from './components/ListingCard.jsx'
import MarketplaceFooter from './components/MarketplaceFooter.jsx'
import MarketplaceHeader from './components/MarketplaceHeader.jsx'
import api from './lib/api'
import { mapListing } from './lib/catalog'

function App() {
  const [products, setProducts] = useState([])
  const [services, setServices] = useState([])
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState(false)

  useEffect(() => {
    let active = true
    const loadAllListings = async (type) => {
      const all = []
      let page = 1
      let hasMore = true
      while (hasMore) {
        const { data } = await api.get('/catalog/listings', {
          params: { type, sort: 'newest', per_page: 100, page },
        })
        all.push(...(data.data || []).map(mapListing))
        hasMore = page < (data.last_page || 1)
        page += 1
      }

      return all
    }

    Promise.all([loadAllListings('product'), loadAllListings('service')])
      .then(([availableProducts, availableServices]) => {
        if (active) {
          setProducts(availableProducts)
          setServices(availableServices)
        }
      })
      .catch((error) => {
        console.error('Katalog beranda:', error)
        if (active) setLoadError(true)
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  return (
    <div className="app-shell">
      <MarketplaceHeader />
      <main>
        <section className="hero-section">
          <div className="container hero-grid hero-grid-simple">
            <div className="hero-content">
              <div className="hero-eyebrow"><ShieldCheck size={15} /> Dari toko aktif, untuk kebutuhan sehari-hari</div>
              <h1>Yang kamu cari, <span>ada di toko lokal.</span></h1>
              <p>Temukan produk dan layanan yang tersedia dari penjual SiTOKO. Pilih, tanya, lalu pesan dengan nyaman.</p>
              <div className="hero-buttons">
                <a href="#produk" className="primary-button">Lihat produk <ArrowRight size={17} /></a>
                <a href="#layanan" className="secondary-button"><GraduationCap size={17} /> Lihat layanan</a>
              </div>
            </div>
          </div>
        </section>

        <section className="section-block product-section" id="produk">
          <div className="container">
            <div className="section-heading">
              <div>
                <span className="section-kicker">DARI TOKO AKTIF</span>
                <h2>Produk tersedia</h2>
                <p>Semua produk aktif dengan stok tersedia dari toko SiTOKO.</p>
              </div>
              <Link className="text-link" to="/products">
                Cari produk <ArrowRight size={16} />
              </Link>
            </div>

            {loadError ? (
              <div className="empty-state">Katalog gagal dimuat. Silakan coba lagi.</div>
            ) : loading ? (
              <div className="empty-state">Memuat katalog...</div>
            ) : products.length ? (
              <div className="product-grid">
                {products.map((listing) => (
                  <ListingCard listing={listing} key={listing.id} />
                ))}
              </div>
            ) : (
              <div className="empty-state">Belum ada produk dengan stok tersedia.</div>
            )}
          </div>
        </section>

        <section className="section-block service-section" id="layanan">
          <div className="container">
            <div className="section-heading">
              <div>
                <span className="section-kicker">JASA DARI PENJUAL</span>
                <h2>Layanan tersedia</h2>
                <p>Jelajahi layanan aktif dan temukan bantuan yang sesuai kebutuhanmu.</p>
              </div>
              <Link className="text-link" to="/services">
                Cari layanan <ArrowRight size={16} />
              </Link>
            </div>
            {loadError ? (
              <div className="empty-state">Katalog gagal dimuat. Silakan coba lagi.</div>
            ) : loading ? (
              <div className="empty-state">Memuat layanan...</div>
            ) : services.length ? (
              <div className="product-grid">
                {services.map((listing) => (
                  <ListingCard listing={listing} key={listing.id} />
                ))}
              </div>
            ) : (
              <div className="empty-state">Belum ada layanan yang tersedia.</div>
            )}
          </div>
        </section>
      </main>
      <MarketplaceFooter />
    </div>
  )
}

export default App
