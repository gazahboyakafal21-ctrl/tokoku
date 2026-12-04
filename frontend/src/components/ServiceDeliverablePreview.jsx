import { useEffect, useState } from 'react'
import { Eye, X } from 'lucide-react'
import api from '../lib/api'

export default function ServiceDeliverablePreview({ deliverable, onClose }) {
  const [preview, setPreview] = useState({
    status: 'loading',
    url: '',
    type: '',
    entries: [],
    entryCount: 0,
    truncated: false,
  })

  useEffect(() => {
    let active = true
    let objectUrl = ''
    api.get(`/service-deliverables/${deliverable.id}/preview`, { responseType: 'blob' })
      .then(({ data }) => {
        if (!active) return
        if (data.type === 'application/json') {
          data.text().then((text) => {
            if (!active) return
            const archive = JSON.parse(text)
            setPreview({
              status: 'ready',
              url: '',
              type: 'application/archive',
              entries: archive.entries || [],
              entryCount: archive.entry_count || 0,
              truncated: Boolean(archive.truncated),
            })
          }).catch(() => {
            if (active) {
              setPreview({
                status: 'error',
                url: '',
                type: '',
                message: 'Struktur arsip ZIP tidak dapat dibaca.',
              })
            }
          })
          return
        }
        objectUrl = URL.createObjectURL(data)
        setPreview({ status: 'ready', url: objectUrl, type: data.type })
      })
      .catch(async (error) => {
        if (!active) return
        let responseMessage = error.response?.data?.message
        if (error.response?.data instanceof Blob) {
          try {
            responseMessage = JSON.parse(await error.response.data.text()).message
          } catch {
            responseMessage = ''
          }
        }
        setPreview({
          status: 'error',
          url: '',
          type: '',
          message: responseMessage || 'Pratinjau tidak tersedia. File asli tetap terkunci sampai pelunasan.',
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
        <p>{preview.type === 'application/archive'
          ? 'Struktur ZIP hanya ditampilkan sebagai daftar. Isi arsip tidak diekstrak atau dibuka.'
          : 'Pratinjau diberi watermark SiTOKO. File asli tersedia setelah pelunasan dikonfirmasi.'}</p>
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
          ) : preview.type === 'application/archive' ? (
            <div className="deliverable-archive-preview">
              <strong>{preview.entryCount} file/folder di dalam arsip</strong>
              <ul>
                {preview.entries.map((entry, index) => <li key={`${entry}-${index}`}>{entry}</li>)}
              </ul>
              {preview.truncated && <small>Daftar dipotong; hanya 500 entri pertama yang ditampilkan.</small>}
            </div>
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
