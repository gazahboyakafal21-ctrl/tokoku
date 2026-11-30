import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ChevronLeft, ChevronRight, Store } from 'lucide-react'
import api from '../lib/api'
import { mapListing } from '../lib/catalog'
import ListingCard from './ListingCard.jsx'
import MarketplaceFooter from './MarketplaceFooter.jsx'
import MarketplaceHeader from './MarketplaceHeader.jsx'
import './CatalogPage.css'

export default function CatalogBrowser({ type, title, description }) {
  const [searchParams, setSearchParams] = useSearchParams()
  const searchTerm = searchParams.get('search') || ''
  const categoryId = searchParams.get('category') || ''
  const shopId = searchParams.get('shop_id') || ''
  const shopName = searchParams.get('shop_name') || ''
  const currentPage = Math.max(1, Number(searchParams.get('page')) || 1)
  const sort = searchParams.get('sort') || 'newest'
  const [categories, setCategories] = useState([])
  const [catalogResponse, setCatalogResponse] = useState(null)
  const [shopResponse, setShopResponse] = useState(null)
  const requestKey = JSON.stringify([type, searchTerm, categoryId, shopId, currentPage, sort])
  const currentCatalogResponse = catalogResponse?.key === requestKey ? catalogResponse : null
  const loading = !currentCatalogResponse || currentCatalogResponse.status === 'loading'
  const loadError = currentCatalogResponse?.status === 'error'
  const listings = currentCatalogResponse?.listings || []
  const pagination = currentCatalogResponse?.pagination || { currentPage: 1, lastPage: 1, total: 0 }
  const currentShopResponse = shopResponse?.query === searchTerm ? shopResponse : null
  const shopSearchStatus = !searchTerm ? 'idle' : currentShopResponse?.status || 'loading'
  const shops = currentShopResponse?.shops || []

  useEffect(() => {
    let active = true
    api.get('/catalog/categories')
      .then(({ data }) => {
        if (active) setCategories(data.categories || [])
      })
      .catch((error) => console.error('Kategori katalog:', error))

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    let active = true
    api.get('/catalog/listings', {
      params: {
        type,
        search: searchTerm || undefined,
        category: categoryId || undefined,
        shop_id: shopId || undefined,
        sort,
        page: currentPage,
      },
    })
      .then(({ data }) => {
        if (!active) return
        setCatalogResponse({
          key: requestKey,
          status: 'success',
          listings: (data.data || []).map(mapListing),
          pagination: {
            currentPage: data.current_page || 1,
            lastPage: data.last_page || 1,
            total: data.total || 0,
          },
        })
      })
      .catch((error) => {
        console.error('Katalog:', error)
        if (active) setCatalogResponse({ key: requestKey, status: 'error' })
      })

    return () => {
      active = false
    }
  }, [requestKey, type, searchTerm, categoryId, shopId, currentPage, sort])

  useEffect(() => {
    let active = true
    if (!searchTerm) return undefined
    api.get('/catalog/shops', { params: { search: searchTerm } })
      .then(({ data }) => {
        if (!active) return
        setShopResponse({ query: searchTerm, status: 'success', shops: data.shops || [] })
      })
      .catch((error) => {
        console.error('Pencarian toko:', error)
        if (active) setShopResponse({ query: searchTerm, status: 'error', shops: [] })
      })

    return () => {
      active = false
    }
  }, [searchTerm])

  const updateParams = (updates) => {
    const params = new URLSearchParams(searchParams)
    Object.entries(updates).forEach(([key, value]) => {
      if (value === null || value === '') params.delete(key)
      else params.set(key, String(value))
    })
    setSearchParams(params)
  }

  const handleSelectShop = (shop) => {
    updateParams({
      search: null,
      shop_id: shop.id,
      shop_name: shop.name,
      page: 1,
    })
  }

  const handlePageChange = (page) => {
    updateParams({ page })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  const matchingCategories = categories.filter((category) => category.type === type)

  return (
    <div className="app-shell">
      <MarketplaceHeader />
      <main className="catalog-page">
        <section className="catalog-intro">
          <div className="container">
            <span className="section-kicker">{type === 'service' ? 'LAYANAN EDUKASI' : 'KATALOG SITOKO'}</span>
            <h1>{shopName ? `Produk dari ${shopName}` : title}</h1>
            <p>{shopName ? 'Lihat barang dan layanan aktif dari toko ini.' : description}</p>
          </div>
        </section>

        <section className="container catalog-content">
          <div className="catalog-filters">
            <label>
              Kategori
              <select
                value={categoryId}
                onChange={(event) => updateParams({ category: event.target.value, page: 1 })}
              >
                <option value="">Semua kategori</option>
                {matchingCategories.map((category) => (
                  <option value={category.id} key={category.id}>{category.name}</option>
                ))}
              </select>
            </label>
            <label>
              Urutkan
              <select
                value={sort}
                onChange={(event) => updateParams({ sort: event.target.value, page: 1 })}
              >
                <option value="newest">Terbaru</option>
                <option value="popular">Terlaris</option>
                <option value="price_low">Harga terendah</option>
                <option value="price_high">Harga tertinggi</option>
              </select>
            </label>
            {(categoryId || shopId || searchTerm) && (
              <button
                type="button"
                className="catalog-reset"
                onClick={() => {
                  setSearchParams({})
                }}
              >
                Hapus filter
              </button>
            )}
          </div>

          {searchTerm && shopSearchStatus !== 'idle' && (
            <section className="shop-search-results" aria-live="polite">
              <h2>Toko terkait “{searchTerm}”</h2>
              {shopSearchStatus === 'loading' ? (
                <p className="shop-search-message">Mencari toko...</p>
              ) : shopSearchStatus === 'error' ? (
                <p className="shop-search-message">Pencarian toko gagal. Silakan coba lagi.</p>
              ) : shops.length ? (
                <div className="shop-search-grid">
                  {shops.map((shop) => (
                    <button
                      type="button"
                      className="shop-search-card"
                      key={shop.id}
                      onClick={() => handleSelectShop(shop)}
                    >
                      <span className="shop-search-icon"><Store size={20} /></span>
                      <span className="shop-search-info">
                        <strong>{shop.name}</strong>
                        <small>{[shop.city, shop.province].filter(Boolean).join(', ') || 'Lokasi belum dicantumkan'}</small>
                        <small>{shop.active_listings_count} produk aktif</small>
                        <small className={`shop-presence ${Number(shop.is_online) === 1 ? 'is-online' : ''}`}>
                          <span aria-hidden="true" />
                          {Number(shop.is_online) === 1 ? 'Pemilik sedang online' : 'Offline'}
                        </small>
                      </span>
                      <ChevronRight size={18} />
                    </button>
                  ))}
                </div>
              ) : (
                <p className="shop-search-message">Toko tidak ditemukan. Coba kata kunci lain.</p>
              )}
            </section>
          )}

          <div className="catalog-results-heading">
            <strong>{loading ? 'Memuat katalog...' : `${pagination.total} ${type === 'service' ? 'layanan' : 'produk'} ditemukan`}</strong>
          </div>

          {loadError ? (
            <div className="empty-state">Katalog gagal dimuat. Silakan coba lagi.</div>
          ) : loading ? (
            <div className="empty-state">Memuat daftar dari berbagai toko...</div>
          ) : listings.length ? (
            <div className="product-grid">
              {listings.map((listing) => <ListingCard listing={listing} key={listing.id} />)}
            </div>
          ) : (
            <div className="empty-state">
              {shopName ? `Belum ada ${type === 'service' ? 'layanan' : 'produk'} aktif dari toko ini.` : `Belum ada ${type === 'service' ? 'layanan' : 'produk'} yang sesuai.`}
            </div>
          )}

          {!loading && !loadError && pagination.lastPage > 1 && (
            <nav className="catalog-pagination" aria-label="Halaman katalog">
              <button
                type="button"
                onClick={() => handlePageChange(currentPage - 1)}
                disabled={currentPage <= 1}
              >
                <ChevronLeft size={17} /> Sebelumnya
              </button>
              <span>Halaman {pagination.currentPage} dari {pagination.lastPage}</span>
              <button
                type="button"
                onClick={() => handlePageChange(currentPage + 1)}
                disabled={currentPage >= pagination.lastPage}
              >
                Berikutnya <ChevronRight size={17} />
              </button>
            </nav>
          )}
        </section>
      </main>
      <MarketplaceFooter />
    </div>
  )
}
