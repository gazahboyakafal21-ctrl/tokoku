import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { CartContext } from './CartContext.js'
import api from '../lib/api'

function mapCartItems(items = []) {
  return items.map((item) => ({
    id: item.id,
    listingId: item.listing_id,
    shopId: item.listing.shop_id ?? item.listing.shop?.id ?? null,
    cartItemId: item.id,
    variantId: item.variant_id,
    variant: item.variant?.attributes || null,
    name: item.listing.title,
    category: item.listing.category?.name || 'Lainnya',
    seller: item.listing.shop?.name || 'Penjual SiTOKO - Serba Ada',
    price: Number(item.listing.price),
    quantity: item.quantity,
    type: item.listing.type,
    dpPercentage: item.listing.service_detail?.dp_percentage ?? null,
    condition: item.listing.product_detail?.condition,
    color: 'blue',
  }))
}

export function CartProvider({ children }) {
  const [cart, setCart] = useState(() => {
    try {
      const saved = JSON.parse(sessionStorage.getItem('tokoku_cart') || '[]')
      if (!Array.isArray(saved)) return []

      return saved.map((item) => {
        const copy = { ...item }
        delete copy.icon
        return copy
      })
    } catch {
      return []
    }
  })
  const [cartLoading, setCartLoading] = useState(() =>
    Boolean(sessionStorage.getItem('tokoku_token'))
  )
  const [pendingSyncCount, setPendingSyncCount] = useState(0)
  const cartRef = useRef(cart)

  useEffect(() => {
    cartRef.current = cart
  }, [cart])

  useEffect(() => {
    const serializableCart = cart.map((item) => {
      const copy = { ...item }
      delete copy.icon
      return copy
    })
    sessionStorage.setItem('tokoku_cart', JSON.stringify(serializableCart))
  }, [cart])

  const refreshCart = useCallback(async () => {
    if (!sessionStorage.getItem('tokoku_token')) {
      setCart([])
      return
    }

    const { data } = await api.get('/cart')
    setCart(mapCartItems(data.items || []))
  }, [])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return undefined

    let active = true
    api.get('/cart').then(({ data }) => {
      if (active) {
        setCart(mapCartItems(data.items || []))
      }
    }).catch(() => {}).finally(() => {
      if (active) setCartLoading(false)
    })

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    const clearUnauthenticatedCart = () => {
      if (!sessionStorage.getItem('tokoku_token')) {
        setCart([])
        setCartLoading(false)
      }
    }

    window.addEventListener('tokoku-auth-changed', clearUnauthenticatedCart)
    clearUnauthenticatedCart()

    return () => window.removeEventListener('tokoku-auth-changed', clearUnauthenticatedCart)
  }, [])

  const addToCart = useCallback(async (product) => {
    if (!sessionStorage.getItem('tokoku_token')) return false
    if (!Number.isInteger(product.id)) return false

    setPendingSyncCount((count) => count + 1)
    try {
      await api.post('/cart/items', {
        listing_id: product.id,
        quantity: 1,
        ...(product.variantId ? { variant_id: product.variantId } : {}),
      })
      await refreshCart()
      return true
    } catch {
      return false
    } finally {
      setPendingSyncCount((count) => Math.max(0, count - 1))
    }
  }, [refreshCart])

  const updateQuantity = useCallback(async (id, quantity) => {
    if (quantity <= 0) return false

    const item = cartRef.current.find((entry) => entry.id === id)
    if (!item?.cartItemId) return false

    setCart((current) =>
      current.map((entry) =>
        entry.id === id ? { ...entry, quantity } : entry
      )
    )
    setPendingSyncCount((count) => count + 1)
    try {
      await api.put(`/cart/items/${item.cartItemId}`, { quantity })
      return true
    } catch {
      await refreshCart().catch(() => {})
      return false
    } finally {
      setPendingSyncCount((count) => Math.max(0, count - 1))
    }
  }, [refreshCart])

  const removeFromCart = useCallback(async (id) => {
    const item = cartRef.current.find((entry) => entry.id === id)
    if (!item) return

    setCart((current) => current.filter((entry) => entry.id !== id))
    if (!item.cartItemId) return

    setPendingSyncCount((count) => count + 1)
    try {
      await api.delete(`/cart/items/${item.cartItemId}`)
    } catch {
      await refreshCart().catch(() => {})
    } finally {
      setPendingSyncCount((count) => Math.max(0, count - 1))
    }
  }, [refreshCart])

  const clearCart = useCallback(() => {
    api.delete('/cart').catch(() => {})
    setCart([])
  }, [])

  const cartSyncing = cartLoading || pendingSyncCount > 0

  const cartCount = useMemo(
    () => cart.reduce((total, item) => total + item.quantity, 0),
    [cart]
  )

  const cartSubtotal = useMemo(
    () => cart.reduce((total, item) => total + item.price * item.quantity, 0),
    [cart]
  )

  const value = useMemo(() => ({
    cart,
    cartCount,
    cartSubtotal,
    cartSyncing,
    addToCart,
    updateQuantity,
    removeFromCart,
    clearCart,
  }), [
    cart,
    cartCount,
    cartSubtotal,
    cartSyncing,
    addToCart,
    updateQuantity,
    removeFromCart,
    clearCart,
  ])

  return (
    <CartContext.Provider value={value}>
      {children}
    </CartContext.Provider>
  )
}

