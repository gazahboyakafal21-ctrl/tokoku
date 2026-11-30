import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { ArrowLeft, MessageCircle, Send, ShieldCheck, Store } from 'lucide-react'
import MarketplaceFooter from '../components/MarketplaceFooter.jsx'
import MarketplaceHeader from '../components/MarketplaceHeader.jsx'
import api from '../lib/api'
import './MessagesPage.css'

export default function MessagesPage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const selectedId = searchParams.get('conversation')
  const [conversations, setConversations] = useState([])
  const [messageState, setMessageState] = useState({ conversationId: null, items: [] })
  const [draft, setDraft] = useState('')
  const [loading, setLoading] = useState(true)
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const lastMessageId = useRef(0)

  useEffect(() => {
    let active = true
    const refreshConversations = async () => {
      try {
        const { data } = await api.get('/messages/conversations')
        if (!active) return
        const rows = data.data || []
        setConversations(rows)
        setError('')
        if (!selectedId && rows.length) {
          navigate(`/messages?conversation=${rows[0].id}`, { replace: true })
        }
      } catch (requestError) {
        if (active) {
          setError(requestError.response?.data?.message || 'Daftar percakapan gagal dimuat.')
        }
      } finally {
        if (active) setLoading(false)
      }
    }

    refreshConversations()
    const timer = window.setInterval(refreshConversations, 10000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [navigate, selectedId])

  const messages = messageState.conversationId === selectedId ? messageState.items : []
  const messagesLoading = Boolean(selectedId && messageState.conversationId !== selectedId)

  useEffect(() => {
    if (!selectedId) {
      lastMessageId.current = 0
      return undefined
    }

    let active = true
    let inFlight = false
    lastMessageId.current = 0

    const pollMessages = async (initial = false) => {
      if (inFlight) return
      inFlight = true
      try {
        const params = lastMessageId.current ? { after: lastMessageId.current } : {}
        const { data } = await api.get(`/messages/conversations/${selectedId}/messages`, { params })
        if (!active) return

        const incoming = data.data || []
        if (initial) {
          setMessageState({ conversationId: selectedId, items: incoming })
        } else if (incoming.length) {
          setMessageState((current) => ({
            conversationId: selectedId,
            items: [
              ...(current.conversationId === selectedId ? current.items : []),
              ...incoming,
            ],
          }))
        }
        if (incoming.length) {
          lastMessageId.current = Math.max(lastMessageId.current, ...incoming.map((message) => message.id))
        }
        setError('')
      } catch (requestError) {
        if (active) {
          setError(requestError.response?.data?.message || 'Pesan gagal dimuat.')
          if (initial) setMessageState({ conversationId: selectedId, items: [] })
        }
      } finally {
        inFlight = false
      }
    }

    pollMessages(true)
    const timer = window.setInterval(() => pollMessages(), 4000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [selectedId])

  const selectedConversation = conversations.find(
    (conversation) => String(conversation.id) === selectedId
  )

  const sendMessage = async (event) => {
    event.preventDefault()
    const message = draft.trim()
    if (!message || !selectedId || sending || !selectedConversation?.can_send) return

    setSending(true)
    setError('')
    try {
      const { data } = await api.post(`/messages/conversations/${selectedId}/messages`, { message })
      setMessageState((current) => ({
        conversationId: selectedId,
        items: [
          ...(current.conversationId === selectedId ? current.items : []),
          data.message,
        ],
      }))
      lastMessageId.current = Math.max(lastMessageId.current, data.message.id)
      setDraft('')
      setConversations((current) => current.map((conversation) => (
        String(conversation.id) === selectedId
          ? {
            ...conversation,
            latest_message: data.message,
            updated_at: data.message.created_at,
          }
          : conversation
      )))
    } catch (requestError) {
      setError(requestError.response?.data?.message || 'Pesan gagal dikirim.')
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="app-shell">
      <MarketplaceHeader />
      <main className="messages-page">
        <div className="container messages-content">
          <Link className="messages-back-link" to="/products">
            <ArrowLeft size={16} /> Kembali ke katalog
          </Link>

          <header className="messages-heading">
            <span className="messages-heading-icon"><MessageCircle size={23} /></span>
            <div>
              <span className="section-kicker">RUANG BICARA SITOKO</span>
              <h1>Pesan dengan penjual</h1>
              <p>Tanyakan detail produk dan dapatkan bantuan langsung dari toko.</p>
            </div>
          </header>

          {error && <div className="messages-error" role="alert">{error}</div>}

          <section className="messages-layout">
            <aside className="messages-sidebar" aria-label="Daftar percakapan">
              <div className="messages-sidebar-heading">
                <strong>Percakapan</strong>
                <span>{conversations.length}</span>
              </div>
              {loading ? (
                <p className="messages-list-empty">Memuat percakapan...</p>
              ) : conversations.length ? (
                <div className="messages-conversation-list">
                  {conversations.map((conversation) => (
                    <button
                      type="button"
                      key={conversation.id}
                      className={`messages-conversation ${String(conversation.id) === selectedId ? 'active' : ''}`}
                      onClick={() => navigate(`/messages?conversation=${conversation.id}`)}
                    >
                      <span className="messages-avatar"><Store size={18} /></span>
                      <span className="messages-conversation-copy">
                        <strong>{conversation.other_party.name}</strong>
                        <small>{conversation.shop.name}</small>
                        <span>{conversation.latest_message?.body || 'Belum ada pesan'}</span>
                      </span>
                      {conversation.unread_count > 0 && (
                        <span className="messages-unread">{conversation.unread_count}</span>
                      )}
                    </button>
                  ))}
                </div>
              ) : (
                <div className="messages-list-empty">
                  Belum ada percakapan. Buka produk, lalu pilih <strong>Chat dengan Penjual</strong>.
                </div>
              )}
            </aside>

            <section className="messages-thread" aria-label="Isi percakapan">
              {selectedConversation ? (
                <>
                  <header className="messages-thread-heading">
                    <span className="messages-avatar"><Store size={18} /></span>
                    <div>
                      <strong>{selectedConversation.other_party.name}</strong>
                      <small>{selectedConversation.shop.name}</small>
                    </div>
                    <span className="messages-secure-label"><ShieldCheck size={15} /> Chat privat</span>
                  </header>

                  <div className="messages-safety-note">
                    Jangan kirim PIN, OTP, kata sandi, atau data pembayaran. Lakukan pembayaran hanya melalui SiTOKO - Serba Ada.
                  </div>

                  <div className="messages-history" aria-live="polite">
                    {messagesLoading && !messages.length ? (
                      <p className="messages-thread-empty">Memuat pesan...</p>
                    ) : messages.length ? (
                      messages.map((message) => (
                        <article
                          key={message.id}
                          className={`message-bubble ${message.is_mine ? 'mine' : ''}`}
                        >
                          {!message.is_mine && <small>{message.sender_name}</small>}
                          <p>{message.body}</p>
                          <time dateTime={message.created_at}>
                            {new Date(message.created_at).toLocaleTimeString('id-ID', {
                              hour: '2-digit',
                              minute: '2-digit',
                            })}
                          </time>
                        </article>
                      ))
                    ) : (
                      <p className="messages-thread-empty">Sapa penjual untuk memulai percakapan.</p>
                    )}
                  </div>

                  {selectedConversation.can_send ? (
                    <form className="messages-composer" onSubmit={sendMessage}>
                      <label className="visually-hidden" htmlFor="message-draft">Tulis pesan</label>
                      <textarea
                        id="message-draft"
                        value={draft}
                        onChange={(event) => setDraft(event.target.value)}
                        maxLength={2000}
                        rows={2}
                        placeholder="Tulis pesan dengan sopan..."
                        required
                      />
                      <button type="submit" disabled={sending || !draft.trim()}>
                        <Send size={17} /> {sending ? 'Mengirim' : 'Kirim'}
                      </button>
                    </form>
                  ) : (
                    <p className="messages-disabled-note">
                      Toko sedang tidak aktif. Riwayat chat masih dapat dilihat, tetapi pesan baru belum bisa dikirim.
                    </p>
                  )}
                </>
              ) : (
                <div className="messages-thread-empty messages-thread-placeholder">
                  <span><MessageCircle size={28} /></span>
                  <strong>Pilih percakapan</strong>
                  <p>Percakapan dengan penjual akan muncul di sini.</p>
                </div>
              )}
            </section>
          </section>
        </div>
      </main>
      <MarketplaceFooter />
    </div>
  )
}
