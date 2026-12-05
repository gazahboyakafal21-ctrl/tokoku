export const orderStatusLabels = {
  awaiting_payment: 'Menunggu pembayaran',
  processing: 'Diproses',
  shipped: 'Dikirim',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
}

export function getOrderStatus(order) {
  const sellerOrders = order.seller_orders || []
  const isCod = (order.payments || []).some(({ provider }) => provider === 'cod')

  if (
    order.status === 'cancelled'
    || order.payment_status === 'failed'
    || (sellerOrders.length > 0 && sellerOrders.every(({ status }) => status === 'cancelled'))
  ) {
    return 'cancelled'
  }

  if (sellerOrders.length > 0 && sellerOrders.every(({ status }) => status === 'completed')) {
    return 'completed'
  }
  if (sellerOrders.some(({ status }) => status === 'shipped')) return 'shipped'
  if (sellerOrders.some(({ status }) => status === 'processing')) return 'processing'

  if (!isCod && !['paid', 'partially_paid'].includes(order.payment_status)) {
    return 'awaiting_payment'
  }

  return 'processing'
}
