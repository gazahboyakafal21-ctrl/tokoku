import { useEffect, useState } from 'react'
import api from '../lib/api'

export default function MessagePhoto({ src, alt }) {
  const [image, setImage] = useState({ status: 'loading', url: '' })

  useEffect(() => {
    let active = true
    let objectUrl = ''
    const baseUrl = (api.defaults.baseURL || '').replace(/\/+$/, '')
    const requestUrl = baseUrl.endsWith('/api') && src.startsWith('/api/')
      ? src.slice(4)
      : src
    api.get(requestUrl, { responseType: 'blob' })
      .then(({ data }) => {
        if (!active) return
        objectUrl = URL.createObjectURL(data)
        setImage({ status: 'ready', url: objectUrl })
      })
      .catch((error) => {
        console.error('Foto percakapan:', error)
        if (active) setImage({ status: 'error', url: '' })
      })

    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [src])

  if (image.status === 'loading') {
    return <span className="message-photo-status">Memuat foto...</span>
  }
  if (image.status === 'error') {
    return <span className="message-photo-status error">Foto tidak dapat dimuat.</span>
  }

  return <img className="message-photo" src={image.url} alt={alt} loading="lazy" />
}
