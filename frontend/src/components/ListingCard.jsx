import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ArrowRight, Heart, ShoppingCart, Star } from 'lucide-react'
import { useCart } from './CartContext.js'
import { useFeedback } from './FeedbackContext.js'
import { formatPrice, getStorageUrl } from '../lib/catalog'

export default function ListingCard({ listing }) {
  const navigate = useNavigate()
  const { addToCart } = useCart()
  const { showToast } = useFeedback()
  const [isFavorite, setIsFavorite] = useState(false)
  const [imageError, setImageError] = useState(false)
  const Icon = listing.icon
  const imageUrl = listing.imagePath ? getStorageUrl(listing.imagePath) : null

  const requireLogin = (redirectPath) => {
    if (sessionStorage.getItem('tokoku_token')) return true

    showToast('Silakan login terlebih dahulu untuk melanjutkan.', 'info')
    navigate(`/auth?redirect=${encodeURIComponent(redirectPath)}`)
    return false
  }

  const toggleFavorite = () => {
    if (!requireLogin('/')) return
    setIsFavorite((favorite) => !favorite)
    showToast(
      isFavorite ? 'Produk dihapus dari favorit.' : 'Produk ditambahkan ke favorit.',
      'success'
    )
  }

  const handleAddToCart = async () => {
    const listingPath = `/listing/${encodeURIComponent(listing.slug)}`
    if (!requireLogin(listing.variants?.length ? listingPath : '/cart')) return
    if (listing.variants?.length) {
      navigate(listingPath)
      return
    }

    const added = await addToCart(listing)
    showToast(
      added ? `${listing.name} ditambahkan ke keranjang.` : 'Produk gagal ditambahkan ke keranjang.',
      added ? 'success' : 'error'
    )
  }

  return (
    <article className="product-card">
      <div className={`product-visual visual-${listing.color} ${imageUrl && !imageError ? 'has-image' : ''}`}>
        <span className="product-tag">{listing.tag}</span>
        <button
          type="button"
          className={`heart-button ${isFavorite ? 'is-favorite' : ''}`}
          onClick={toggleFavorite}
          aria-label={isFavorite ? 'Hapus dari favorit' : 'Tambah ke favorit'}
          aria-pressed={isFavorite}
        >
          <Heart size={18} fill={isFavorite ? 'currentColor' : 'none'} />
        </button>
        {imageUrl && !imageError ? (
          <img
            className="product-photo"
            src={imageUrl}
            alt={listing.name}
            loading="lazy"
            decoding="async"
            onError={() => setImageError(true)}
          />
        ) : (
          <div className="product-art-icon" aria-hidden="true">
            <Icon size={65} strokeWidth={1.25} />
          </div>
        )}
        <span className="condition-label">{listing.condition}</span>
      </div>
      <div className="product-info">
        <span className="product-category">{listing.category}</span>
        <h3>{listing.name}</h3>
        {listing.brand && <span className="product-brand">Merek: {listing.brand}</span>}
        <strong className="product-price">{formatPrice(listing.price)}</strong>
        {listing.type === 'service' && listing.dpPercentage != null && (
          <span className="product-dp-label">
            DP {Number(listing.dpPercentage).toLocaleString('id-ID', { maximumFractionDigits: 2 })}%
            {' · Bayar '}
            {formatPrice(listing.price * Number(listing.dpPercentage) / 100)}
          </span>
        )}
        <div className="product-meta">
          <span><Star size={14} fill="currentColor" /> {listing.soldQuantity > 0 ? `${listing.soldQuantity} terjual` : 'Tersedia'}</span>
          <span>{listing.seller}</span>
        </div>
        <div className="product-card-actions">
          <Link className="detail-button" to={`/listing/${encodeURIComponent(listing.slug)}`}>
            Detail <ArrowRight size={14} />
          </Link>
          <button type="button" className="add-cart-button" onClick={handleAddToCart}>
            <ShoppingCart size={16} />
            {listing.variants?.length ? 'Pilih Varian' : 'Tambah ke Keranjang'}
          </button>
        </div>
      </div>
    </article>
  )
}
