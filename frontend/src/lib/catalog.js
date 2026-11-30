import { GraduationCap, ShoppingBag } from 'lucide-react'

export function mapListing(listing) {
  const primaryImage = listing.images?.find((image) => image.is_primary) || listing.images?.[0]

  return {
    id: listing.id,
    slug: listing.slug,
    shopId: listing.shop?.id,
    name: listing.title,
    category: listing.category?.name || 'Lainnya',
    categoryId: listing.category?.id,
    price: Number(listing.price),
    condition: listing.product_detail?.condition || (listing.type === 'service' ? 'Layanan' : 'Baik'),
    seller: listing.shop?.name || 'Penjual SiTOKO - Serba Ada',
    soldQuantity: Number(listing.sold_quantity || 0),
    stock: listing.product_detail?.stock ?? null,
    brand: listing.product_detail?.brand || '',
    variants: listing.variants || [],
    type: listing.type,
    dpPercentage: listing.service_detail?.dp_percentage ?? null,
    imagePath: primaryImage?.image_path || null,
    icon: listing.type === 'service' ? GraduationCap : ShoppingBag,
    color: listing.type === 'service' ? 'purple' : 'blue',
    tag: listing.type === 'service' ? 'Layanan' : 'Produk',
  }
}

export function formatPrice(price) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(price)
}

export function getStorageUrl(path) {
  const storageBase = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/api\/?$/, '')
  const normalizedPath = String(path).replace(/^\/+/, '')

  return `${storageBase}/storage/${normalizedPath}`
}
