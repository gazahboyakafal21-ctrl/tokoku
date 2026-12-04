import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { ArrowLeft, Headset, MessageCircle, Send, ShieldCheck } from 'lucide-react'
import MarketplaceFooter from '../components/MarketplaceFooter.jsx'
import MarketplaceHeader from '../components/MarketplaceHeader.jsx'
import api from '../lib/api'
import './MessagesPage.css'

export default function CustomerServicePage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const selectedId = searchParams.get('conversation')
  const [user, setUser] = useState(null)
  const [conversations, setConversations] = useState([])
  const [conversationId, setConversationId] = useState(null)
  const [messages, setMessages] = useState([])
  const [messagesConversationId, setMessagesConversationId] = useState(null)
  const [draft, setDraft] = useState('')
  const [loading, setLoading] = useState(true)
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const lastMessageId = useRef(0)
  const selectedConversationId = user?.role === 'admin' ? selectedId : conversationId
  const visibleMessages = String(messagesConversationId) === String(selectedConversationId)
    ? messages
    : []

  useEffect(() => {
    let active = true
    const load = async () => {
      try {
        const { data: userResponse } = await api.get('/user')
        if (!active) return
        const currentUser = userResponse.user ?? userResponse
        setUser(currentUser)
        if (!['member', 'admin'].includes(currentUser.role)) {
          setError('Layanan customer service hanya tersedia untuk pelanggan dan admin.')
          return
        }

        if (currentUser.role === 'member') {
          const { data: response } = await api.post('/support/conversations')
          if (!active) return
          setConversationId(response.conversation.id)
        } else {
          const { data: response } = await api.get('/support/conversations')
          if (!active) return
          setConversations(response.data || [])
          if (!selectedId && response.data?.length) {
            navigate(`/customer-service?conversation=${response.data[0].id}`, { replace: true })
          }
        }
      } catch (requestError) {
        if (active) setError(requestError.response?.data?.message || 'Customer service gagal dimuat.')
      } finally {
        if (active) setLoading(false)
      }
    }

    load()
    return () => { active = false }
  }, [navigate, selectedId])

  useEffect(() => {
    if (user?.role !== 'admin') return undefined
    let active = true
    const refresh = async () => {
      try {
        const { data } = await api.get('/support/conversations')
        if (!active) return
        setConversations(data.data || [])
      } catch (requestError) {
        if (active) setError(requestError.response?.data?.message || 'Daftar laporan gagal diperbarui.')
      }
    }
    const timer = window.setInterval(refresh, 10000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [user?.role])

  useEffect(() => {
    if (!selectedConversationId) {
      lastMessageId.current = 0
      return undefined
    }

    let active = true
    let inFlight = false
    lastMessageId.current = 0
    const poll = async (initial = false) => {
      if (inFlight) return
      inFlight = true
      try {
        const params = lastMessageId.current ? { after: lastMessageId.current } : {}
        const { data } = await api.get(
          `/support/conversations/${selectedConversationId}/messages`,
          { params },
        )
        if (!active) return
        const incoming = data.data || []
        if (initial) {
          setMessagesConversationId(selectedConversationId)
          setMessages(incoming)
        } else if (incoming.length) {
          setMessages((current) => [...current, ...incoming])
        }
        if (incoming.length) {
          lastMessageId.current = Math.max(lastMessageId.current, ...incoming.map((item) => item.id))
        }
        setError('')
      } catch (requestError) {
        if (active) setError(requestError.response?.data?.message || 'Percakapan gagal dimuat.')
      } finally {
        inFlight = false
      }
    }
    poll(true)
    const timer = window.setInterval(() => poll(), 4000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [selectedConversationId])

  const selectedConversation = conversations.find(
    (item) => String(item.id) === String(selectedConversationId),
  )

  const sendMessage = async (event) => {
    event.preventDefault()
    const message = draft.trim()
    if (!message || !selectedConversationId || sending) return
    setSending(true)
    setError('')
    try {
      const { data } = await api.post(
        `/support/conversations/${selectedConversationId}/messages`,
        { message },
      )
      setMessages((current) => [...current, data.message])
      setMessagesConversationId(selectedConversationId)
      lastMessageId.current = Math.max(lastMessageId.current, data.message.id)
      setDraft('')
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
          <Link className="messages-back-link" to={user?.role === 'admin' ? '/' : '/profile'}>
            <ArrowLeft size={16} /> Kembali
          </Link>
          <header className="messages-heading">
            <span className="messages-heading-icon"><Headset size={23} /></span>
            <div>
              <span className="section-kicker">DUKUNGAN SITOKO</span>
              <h1>{user?.role === 'admin' ? 'Laporan pelanggan' : 'Customer service'}</h1>
              <p>{user?.role === 'admin'
                ? 'Percakapan pelanggan yang menunggu bantuan.'
                : 'Ceritakan kendalamu. Tim admin SiTOKO akan membantu melalui chat ini.'}</p>
            </div>
          </header>
          {error && <div className="messages-error" role="alert">{error}</div>}

          <section className={`messages-layout support-layout ${user?.role === 'admin' ? '' : 'support-member-layout'}`}>
            {user?.role === 'admin' && (
              <aside className="messages-sidebar" aria-label="Daftar laporan pelanggan">
                <div className="messages-sidebar-heading">
                  <strong>Laporan masuk</strong>
                  <span>{conversations.length}</span>
                </div>
                {loading ? (
                  <p className="messages-list-empty">Memuat laporan...</p>
                ) : conversations.length ? (
                  <div className="messages-conversation-list">
                    {conversations.map((conversation) => (
                      <button
                        type="button"
                        key={conversation.id}
                        className={`messages-conversation ${String(conversation.id) === selectedId ? 'active' : ''}`}
                        onClick={() => navigate(`/customer-service?conversation=${conversation.id}`)}
                      >
                        <span className="messages-avatar"><MessageCircle size={18} /></span>
                        <span className="messages-conversation-copy">
                          <strong>{conversation.buyer.name}</strong>
                          <small>Customer service</small>
                          <span>{conversation.latest_message || 'Belum ada pesan'}</span>
                        </span>
                        {conversation.unread_count > 0 && (
                          <span className="messages-unread">{conversation.unread_count}</span>
                        )}
                      </button>
                    ))}
                  </div>
                ) : (
                  <p className="messages-list-empty">Belum ada laporan pelanggan.</p>
                )}
              </aside>
            )}

            <section className="messages-thread" aria-label="Chat customer service">
              {selectedConversationId ? (
                <>
                  <header className="messages-thread-heading">
                    <span className="messages-avatar"><Headset size={18} /></span>
                    <div>
                      <strong>{user?.role === 'admin' ? selectedConversation?.buyer.name || 'Pelanggan' : 'Tim Customer Service'}</strong>
                      <small>SiTOKO - Serba Ada</small>
                    </div>
                    <span className="messages-secure-label"><ShieldCheck size={15} /> Bantuan resmi</span>
                  </header>
                  <div className="messages-history" aria-live="polite">
                    {visibleMessages.length ? visibleMessages.map((message) => (
                      <article key={message.id} className={`message-bubble ${message.is_mine ? 'mine' : ''}`}>
                        {!message.is_mine && <small>{message.sender_name}</small>}
                        <p>{message.body}</p>
                        <time dateTime={message.created_at}>
                          {new Date(message.created_at).toLocaleTimeString('id-ID', {
                            hour: '2-digit',
                            minute: '2-digit',
                          })}
                        </time>
                      </article>
                    )) : (
                      <p className="messages-thread-empty">Mulai percakapan agar admin dapat membantu.</p>
                    )}
                  </div>
                  <form className="messages-composer" onSubmit={sendMessage}>
                    <label className="visually-hidden" htmlFor="support-message">Tulis laporan</label>
                    <textarea
                      id="support-message"
                      rows={1}
                      maxLength={2000}
                      value={draft}
                      onChange={(event) => setDraft(event.target.value)}
                      placeholder="Tulis kendala atau pertanyaan..."
                    />
                    <button type="submit" disabled={sending || !draft.trim()}>
                      <Send size={17} /> {sending ? 'Mengirim' : 'Kirim'}
                    </button>
                  </form>
                </>
              ) : (
                <div className="messages-thread-empty messages-thread-placeholder">
                  <span><Headset size={28} /></span>
                  <strong>Pilih laporan pelanggan</strong>
                  <p>Percakapan yang masuk akan tampil di sini.</p>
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
