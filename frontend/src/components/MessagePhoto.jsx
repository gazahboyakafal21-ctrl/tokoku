import { useEffect, useState } from 'react'
import api from '../lib/api'

export default function MessagePhoto({ src, alt }) {
  const [url, setUrl] = useState('')

  useEffect(() => {
    let active = true
    let objectUrl = ''
    api.get(src, { responseType: 'blob' })
      .then(({ data }) => {
        if (!active) return
        objectUrl = URL.createObjectURL(data)
        setUrl(objectUrl)
      })
      .catch((error) => console.error('Foto percakapan:', error))

    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [src])

  if (!url) return null

  return <img className="message-photo" src={url} alt={alt} loading="lazy" />
}
