import api from './api'

let lastHeartbeatAt = 0

export function sendSellerHeartbeat() {
  const now = Date.now()
  if (now - lastHeartbeatAt < 60_000) return undefined

  lastHeartbeatAt = now
  return api.post('/seller/shop/heartbeat')
}
