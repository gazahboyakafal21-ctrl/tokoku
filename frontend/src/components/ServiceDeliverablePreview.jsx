import { useEffect, useState } from 'react'
import { Eye, X } from 'lucide-react'
import api from '../lib/api'

export default function ServiceDeliverablePreview({ deliverable, onClose }) {
  const [preview, setPreview] = useState({ status: 'loading', url: '', type: '' })

  useEffect(() => {
    let active = true
    let objectUrl = ''
    api.get(`/service-deliverables/${deliverable.id}/preview`, { responseType: 'blob' })
      .then(({ data }) => {
        if (!active) return
        objectUrl = URL.createObjectURL(data)
        setPreview({ status: 'ready', url: objectUrl, type: data.type })
      })
      .catch((error) => {
        if (!active) return
        setPreview({
          status: 'error',
          url: '',
          type: '',
          message: error.response?.data?.message
            || 'Pratinjau tidak tersedia. File tetap terkunci sampai pelunasan.',
        })
      })

    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [deliverable.id])

  return (
    <div className="deliverable-preview-overlay" onMouseDown={(event) => {
      if (event.target === event.currentTarget) onClose()
    }}>
      <section
        className="deliverable-preview-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="deliverable-preview-title"
      >
        <header>
          <div>
            <Eye size={18} />
            <strong id="deliverable-preview-title">{deliverable.original_filename}</strong>
          </div>
          <button type="button" onClick={onClose} aria-label="Tutup pratinjau"><X size={19} /></button>
        </header>
        <p>Pratinjau ini ber-watermark SiTOKO. File asli tetap terkunci sampai pelunasan dikonfirmasi.</p>
        <div
          className="deliverable-preview-content"
          onContextMenu={(event) => event.preventDefault()}
          onDragStart={(event) => event.preventDefault()}
          onKeyDown={(event) => {
            if ((event.ctrlKey || event.metaKey) && ['s', 'p'].includes(event.key.toLowerCase())) {
              event.preventDefault()
            }
          }}
        >
          {preview.status === 'loading' ? (
            <span>Memuat pratinjau...</span>
          ) : preview.status === 'error' ? (
            <span role="alert">{preview.message}</span>
          ) : preview.type === 'application/pdf' ? (
            <iframe title={`Pratinjau ${deliverable.original_filename}`} src={`${preview.url}#toolbar=0&navpanes=0`} />
          ) : (
            <img
              src={preview.url}
              alt={`Pratinjau ${deliverable.original_filename}`}
              draggable="false"
            />
          )}
        </div>
      </section>
    </div>
  )
}
