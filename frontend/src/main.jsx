import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter, Navigate, Routes, Route } from 'react-router-dom'
import './index.css'
import App from './App.jsx'
import AuthPage from './pages/AuthPage.jsx'
import ProductsPage from './pages/ProductsPage.jsx'
import ServicesPage from './pages/ServicesPage.jsx'
import ListingDetailPage from './pages/ListingDetailPage.jsx'
import ProfilePage from './pages/ProfilePage.jsx'
import CartPage from './pages/CartPage.jsx'
import PaymentPage from './pages/PaymentPage.jsx'
import OrdersPage from './pages/OrdersPage.jsx'
import MessagesPage from './pages/MessagesPage.jsx'
import CustomerServicePage from './pages/CustomerServicePage.jsx'
import SellerStartPage from './pages/SellerStartPage.jsx'
import SellerDashboardPage from './pages/SellerDashboardPage.jsx'
import AdminShopsPage from './pages/AdminShopsPage.jsx'
import AdminModerationPage from './pages/AdminModerationPage.jsx'
import AdminPaymentSettingsPage from './pages/AdminPaymentSettingsPage.jsx'
import AdminManualPaymentsPage from './pages/AdminManualPaymentsPage.jsx'
import AdminFinancePage from './pages/AdminFinancePage.jsx'
import AdminVouchersPage from './pages/AdminVouchersPage.jsx'
import AppErrorBoundary from './components/AppErrorBoundary.jsx'
import { FeedbackProvider } from './components/FeedbackProvider.jsx'
import { CartProvider } from './components/CartProvider.jsx'
import ProtectedRoute from './components/ProtectedRoute.jsx'
import './BrandTheme.css'

const routerBasename = (
  window.location.pathname === '/marketplace' ||
  window.location.pathname.startsWith('/marketplace/')
) ? '/marketplace' : '/'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <AppErrorBoundary>
      <FeedbackProvider>
        <CartProvider>
          <BrowserRouter basename={routerBasename}>
            <Routes>
              <Route path="/" element={<App />} />
              <Route path="/products" element={<ProductsPage />} />
              <Route path="/services" element={<ServicesPage />} />
              <Route path="/listing/:slug" element={<ListingDetailPage />} />
              <Route path="/auth" element={<AuthPage />} />
              <Route path="/profile" element={<ProtectedRoute><ProfilePage /></ProtectedRoute>} />
              <Route path="/cart" element={<ProtectedRoute><CartPage /></ProtectedRoute>} />
              <Route path="/payment/:orderId" element={<ProtectedRoute><PaymentPage /></ProtectedRoute>} />
              <Route path="/orders" element={<ProtectedRoute><OrdersPage /></ProtectedRoute>} />
              <Route path="/messages" element={<ProtectedRoute><MessagesPage /></ProtectedRoute>} />
              <Route path="/customer-service" element={<ProtectedRoute><CustomerServicePage /></ProtectedRoute>} />
              <Route path="/seller/start" element={<ProtectedRoute><SellerStartPage /></ProtectedRoute>} />
              <Route path="/seller/dashboard" element={<ProtectedRoute><SellerDashboardPage /></ProtectedRoute>} />
              <Route path="/admin/shops" element={<ProtectedRoute><AdminShopsPage /></ProtectedRoute>} />
              <Route path="/admin/moderation" element={<ProtectedRoute><AdminModerationPage /></ProtectedRoute>} />
              <Route path="/admin/payments" element={<ProtectedRoute><AdminPaymentSettingsPage /></ProtectedRoute>} />
              <Route path="/admin/payments/manual" element={<ProtectedRoute><AdminManualPaymentsPage /></ProtectedRoute>} />
              <Route path="/admin/insights" element={<ProtectedRoute><AdminFinancePage /></ProtectedRoute>} />
              <Route path="/admin/vouchers" element={<ProtectedRoute><AdminVouchersPage /></ProtectedRoute>} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </BrowserRouter>
        </CartProvider>
      </FeedbackProvider>
    </AppErrorBoundary>
  </StrictMode>,
)
