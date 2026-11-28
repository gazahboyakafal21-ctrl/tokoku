import {
  useCallback,
  useEffect,
  useRef,
  useState,
} from 'react'
import {
  AlertCircle,
  CheckCircle2,
  Info,
  X,
} from 'lucide-react'
import './FeedbackProvider.css'
import { FeedbackContext } from './FeedbackContext.js'

const toastIcons = {
  success: CheckCircle2,
  error: AlertCircle,
  info: Info,
}

export function FeedbackProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const [dialog, setDialog] = useState(null)
  const resolver = useRef(null)
  const nextId = useRef(0)

  const removeToast = useCallback((id) => {
    setToasts((items) => items.filter((item) => item.id !== id))
  }, [])

  const showToast = useCallback((message, type = 'success') => {
    const id = ++nextId.current

    setToasts((items) => [
      ...items,
      { id, message, type },
    ])

    window.setTimeout(() => {
      setToasts((items) => items.filter((item) => item.id !== id))
    }, 4000)
  }, [])

  const confirmAction = useCallback((options = {}) => {
    if (resolver.current) {
      resolver.current(false)
      resolver.current = null
    }

    setDialog({
      title: options.title || 'Konfirmasi tindakan',
      message: options.message || 'Apakah kamu yakin ingin melanjutkan?',
      confirmText: options.confirmText || 'Ya, lanjutkan',
      cancelText: options.cancelText || 'Batal',
      danger: options.danger ?? false,
    })

    return new Promise((resolve) => {
      resolver.current = resolve
    })
  }, [])

  const closeDialog = useCallback((result) => {
    setDialog(null)

    if (resolver.current) {
      resolver.current(result)
      resolver.current = null
    }
  }, [])

  useEffect(() => {
    return () => {
      if (resolver.current) resolver.current(false)
    }
  }, [])

  return (
    <FeedbackContext.Provider value={{ showToast, confirmAction }}>
      {children}

      <div className="toast-container" aria-live="polite" aria-atomic="false">
        {toasts.map((toast) => {
          const Icon = toastIcons[toast.type] || Info

          return (
            <div className={`global-toast toast-${toast.type}`} key={toast.id}>
              <Icon size={21} />
              <span>{toast.message}</span>
              <button
                type="button"
                onClick={() => removeToast(toast.id)}
                aria-label="Tutup notifikasi"
              >
                <X size={17} />
              </button>
            </div>
          )
        })}
      </div>

      {dialog && (
        <div
          className="global-dialog-overlay"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) closeDialog(false)
          }}
        >
          <section
            className="global-dialog"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="global-dialog-title"
          >
            <div className={`global-dialog-icon ${dialog.danger ? 'is-danger' : ''}`}>
              {dialog.danger ? <AlertCircle size={25} /> : <Info size={25} />}
            </div>

            <h2 id="global-dialog-title">{dialog.title}</h2>
            <p>{dialog.message}</p>

            <div className="global-dialog-actions">
              <button
                type="button"
                className="global-dialog-cancel"
                onClick={() => closeDialog(false)}
              >
                {dialog.cancelText}
              </button>
              <button
                type="button"
                className={`global-dialog-confirm ${dialog.danger ? 'is-danger' : ''}`}
                onClick={() => closeDialog(true)}
              >
                {dialog.confirmText}
              </button>
            </div>
          </section>
        </div>
      )}
    </FeedbackContext.Provider>
  )
}

