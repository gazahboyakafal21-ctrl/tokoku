import { useCallback, useEffect, useMemo, useState } from 'react'
import { CartContext } from './CartContext.js'
import api from '../lib/api'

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

  useEffect(() => {
    const serializableCart = cart.map((item) => {
      const copy = { ...item }
      delete copy.icon
      return copy
    })
    sessionStorage.setItem('tokoku_cart', JSON.stringify(serializableCart))
  }, [cart])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return

    api.get('/cart').then(({ data }) => {
      setCart((data.items || []).map((item) => ({
        id: item.id,
        listingId: item.listing_id,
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
      })))
    }).catch(() => {})
  }, [])

  useEffect(() => {
    const clearUnauthenticatedCart = () => {
      if (!sessionStorage.getItem('tokoku_token')) {
        setCart([])
      }
    }

    window.addEventListener('tokoku-auth-changed', clearUnauthenticatedCart)
    clearUnauthenticatedCart()

    return () => window.removeEventListener('tokoku-auth-changed', clearUnauthenticatedCart)
  }, [])

  const addToCart = useCallback(async (product) => {
    if (!sessionStorage.getItem('tokoku_token')) return false
    if (!Number.isInteger(product.id)) return false

    try {
      await api.post('/cart/items', {
        listing_id: product.id,
        quantity: 1,
        ...(product.variantId ? { variant_id: product.variantId } : {}),
      })
      const { data } = await api.get('/cart')
      setCart((data.items || []).map((item) => ({
        id: item.id,
        listingId: item.listing_id,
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
      })))
      return true
    } catch {
      return false
    }
  }, [])

  const updateQuantity = useCallback((id, quantity) => {
    if (quantity <= 0) return

    setCart((current) => {
      const item = current.find((entry) => entry.id === id)
      if (!item?.cartItemId) return current

      api.put(`/cart/items/${item.cartItemId}`, { quantity }).catch(() => {})
      return current.map((entry) =>
        entry.id === id ? { ...entry, quantity } : entry
      )
    })
  }, [])

  const removeFromCart = useCallback((id) => {
    setCart((current) => {
      const item = current.find((entry) => entry.id === id)
      if (item?.cartItemId) {
        api.delete(`/cart/items/${item.cartItemId}`).catch(() => {})
      }
      return current.filter((entry) => entry.id !== id)
    })
  }, [])

  const clearCart = useCallback(() => {
    api.delete('/cart').catch(() => {})
    setCart([])
  }, [])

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
    addToCart,
    updateQuantity,
    removeFromCart,
    clearCart,
  }), [
    cart,
    cartCount,
    cartSubtotal,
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

