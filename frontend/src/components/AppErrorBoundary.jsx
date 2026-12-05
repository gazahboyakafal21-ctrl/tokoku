import { Component } from 'react'

export default class AppErrorBoundary extends Component {
  constructor(props) {
    super(props)
    this.state = { hasError: false }
  }

  static getDerivedStateFromError() {
    return { hasError: true }
  }

  componentDidCatch(error, info) {
    console.error('Kesalahan aplikasi SiTOKO:', error, info)
  }

  render() {
    if (this.state.hasError) {
      return (
        <main style={{
          minHeight: '100vh',
          display: 'grid',
          placeItems: 'center',
          padding: '24px',
          background: '#f4f7f8',
          color: '#18313d',
          textAlign: 'center',
        }}>
          <section style={{
            maxWidth: '440px',
            padding: '28px',
            borderRadius: '18px',
            background: '#fff',
            border: '1px solid #dce8eb',
            boxShadow: '0 10px 24px rgba(18, 38, 48, .06)',
          }}>
            <h1 style={{ margin: '0 0 10px', fontSize: '20px' }}>Halaman mengalami kendala</h1>
            <p style={{ margin: '0 0 18px', color: '#5b727d', fontSize: '14px', lineHeight: 1.6 }}>
              Silakan muat ulang halaman untuk menampilkan kembali SiTOKO - Serba Ada.
            </p>
            <button
              type="button"
              onClick={() => window.location.reload()}
              style={{
                padding: '10px 18px',
                border: 0,
                borderRadius: '10px',
                background: '#087f9b',
                color: '#fff',
                fontWeight: 700,
              }}
            >
              Muat ulang halaman
            </button>
          </section>
        </main>
      )
    }

    return this.props.children
  }
}
