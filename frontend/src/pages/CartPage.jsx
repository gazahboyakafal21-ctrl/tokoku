import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useCallback, useEffect, useState } from 'react'
import {
  ArrowLeft,
  Minus,
  Plus,
  ShoppingBag,
  Trash2,
  ShoppingCart,
  ArrowRight,
  PackageCheck,
  Check,
  MapPin,
  CreditCard,
  ShieldCheck,
  Store,
  Ticket,
  Truck,
} from 'lucide-react'
import { useCart } from '../components/CartContext.js'
import { useFeedback } from '../components/FeedbackContext.js'
import api from '../lib/api'
import { mapListing } from '../lib/catalog'
import './CartPage.css'

function formatPrice(price) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(price)
}

const VOUCHER_CATEGORY_LABELS = {
  shipping: 'Potongan Ongkos Kirim',
  product: 'Potongan Harga Produk',
  service: 'Potongan Harga Layanan',
  service_fee: 'Potongan Biaya Layanan',
  all: 'Potongan Total Pesanan',
}

function resolveVoucherCategory(voucher) {
  if (!voucher) return 'shipping'
  if (voucher.category && VOUCHER_CATEGORY_LABELS[voucher.category]) {
    return voucher.category
  }
  const matched = Object.keys(VOUCHER_CATEGORY_LABELS).find((key) =>
    String(voucher.discount_type || '').startsWith(`${key}_`)
  )
  return matched || 'shipping'
}

function resolveVoucherMode(voucher) {
  if (voucher?.discount_mode) return voucher.discount_mode
  return String(voucher?.discount_type || '').endsWith('_fixed') ? 'fixed' : 'percent'
}

function formatVoucherBenefit(voucher) {
  const mode = resolveVoucherMode(voucher)
  if (mode === 'fixed') {
    return `Potongan ${formatPrice(voucher.discount_value || 0)}`
  }
  const maxText = voucher.max_discount_amount
    ? ` (Maks. ${formatPrice(voucher.max_discount_amount)})`
    : ''
  return `Diskon ${Number(voucher.discount_value || 0)}%${maxText}`
}

function CartPage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const buySlug = searchParams.get('buy')
  const buyVariantId = searchParams.get('variant')
  const checkoutType = searchParams.get('checkout')
  const propertySurveyId = searchParams.get('survey')
  const isPropertyCheckout = ['property_booking_fee', 'property_purchase'].includes(checkoutType)
  const [addresses, setAddresses] = useState([])
  const [addressesLoading, setAddressesLoading] = useState(() =>
    Boolean(sessionStorage.getItem('tokoku_token'))
  )
  const [directListing, setDirectListing] = useState(null)
  const [directListingError, setDirectListingError] = useState('')
  const [propertySurveyState, setPropertySurveyState] = useState(null)
  const [directQuantity, setDirectQuantity] = useState(1)
  const [selectedAddress, setSelectedAddress] = useState('')
  const [showAddressForm, setShowAddressForm] = useState(false)
  const [checkingOut, setCheckingOut] = useState(false)
  const [paymentMethodsLoading, setPaymentMethodsLoading] = useState(
    Boolean(sessionStorage.getItem('tokoku_token'))
  )
  const [availablePaymentMethods, setAvailablePaymentMethods] = useState(['cod'])
  const [selectedPaymentMethod, setSelectedPaymentMethod] = useState('')
  const [voucherCode, setVoucherCode] = useState('')
  const [myVouchers, setMyVouchers] = useState([])
  const [availableVouchers, setAvailableVouchers] = useState([])
  const [availableVouchersLoading, setAvailableVouchersLoading] = useState(() =>
    Boolean(sessionStorage.getItem('tokoku_token'))
  )
  const [voucherSourceFilter, setVoucherSourceFilter] = useState('all')
  const [claimingVoucher, setClaimingVoucher] = useState(false)
  const [claimingCode, setClaimingCode] = useState('')
  const [shippingQuoteState, setShippingQuoteState] = useState(null)
  const [selectedShippingRatesState, setSelectedShippingRatesState] = useState(null)
  const [selectedVoucherClaimId, setSelectedVoucherClaimId] = useState('')
  const [regionLoading, setRegionLoading] = useState(false)
  const [regions, setRegions] = useState({
    provinces: [],
    cities: [],
    districts: [],
    villages: [],
  })
  const [addressForm, setAddressForm] = useState({
    label: 'Rumah',
    recipient_name: '',
    phone: '',
    province: '',
    provinceId: '',
    city: '',
    cityId: '',
    district: '',
    districtId: '',
    subdistrict: '',
    postal_code: '',
    address_line: '',
  })
  const {
    cart,
    cartCount,
    cartSyncing,
    updateQuantity,
    removeFromCart,
  } = useCart()

  const { showToast, confirmAction } = useFeedback()

  useEffect(() => {
    if (!buySlug) return undefined

    let active = true
    api.get(`/catalog/listings/${encodeURIComponent(buySlug)}`)
      .then(({ data }) => {
        if (active) {
          const variants = data.listing.variants || []
          const isPropertyListing = data.listing.type === 'product'
            && data.listing.category?.slug === 'assets'
          if (isPropertyListing !== isPropertyCheckout) {
            setDirectListingError(isPropertyListing
              ? 'Properti hanya dapat dibeli setelah mengajukan survey dan booking fee.'
              : 'Jenis checkout properti tidak sesuai dengan listing ini.')
            setDirectListing(null)
            return
          }
          if (isPropertyCheckout && !propertySurveyId) {
            setDirectListingError('Status survey properti tidak ditemukan.')
            setDirectListing(null)
            return
          }
          const variantMatches = buyVariantId
            ? variants.some((variant) => String(variant.id) === buyVariantId && variant.stock > 0)
            : variants.length === 0
          if (!variantMatches) {
            setDirectListingError('Pilih ukuran dan warna yang masih tersedia dari halaman detail listing.')
            setDirectListing(null)
            return
          }
          setDirectListing(data.listing)
          setDirectListingError('')
          setDirectQuantity(1)
        }
      })
      .catch((error) => {
        if (active) {
          setDirectListingError(error.response?.data?.message || 'Listing tidak tersedia untuk checkout.')
        }
      })

    return () => {
      active = false
    }
  }, [buySlug, buyVariantId, isPropertyCheckout, propertySurveyId])

  useEffect(() => {
    if (!isPropertyCheckout || !directListing?.id || !propertySurveyId) return undefined

    let active = true
    api.get('/property-surveys/mine', { params: { listing_id: directListing.id } })
      .then(({ data }) => {
        if (active) {
          setPropertySurveyState({
            listingId: directListing.id,
            surveys: data.surveys || [],
            error: '',
          })
        }
      })
      .catch((error) => {
        if (active) {
          setPropertySurveyState({
            listingId: directListing.id,
            surveys: [],
            error: error.response?.data?.message || 'Status survey properti gagal dimuat.',
          })
        }
      })

    return () => {
      active = false
    }
  }, [isPropertyCheckout, directListing?.id, propertySurveyId])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return undefined

    let active = true
    api.get('/addresses').then(({ data }) => {
      if (!active) return
      const rows = data.addresses || []
      setAddresses(rows)
      setSelectedAddress(String(rows.find((address) => address.is_default)?.id || rows[0]?.id || ''))
    }).catch((error) => {
      if (active) {
        showToast(error.response?.data?.message || 'Alamat gagal dimuat. Silakan coba lagi.', 'error')
      }
    }).finally(() => {
      if (active) setAddressesLoading(false)
    })

    return () => {
      active = false
    }
  }, [showToast])

  const loadVouchers = useCallback(async () => {
    if (!sessionStorage.getItem('tokoku_token')) return

    const [myResult, availableResult] = await Promise.allSettled([
      api.get('/vouchers/my'),
      api.get('/vouchers/available'),
    ])

    if (myResult.status === 'fulfilled') {
      setMyVouchers(myResult.value.data.vouchers || [])
    }
    if (availableResult.status === 'fulfilled') {
      setAvailableVouchers(availableResult.value.data.vouchers || [])
    }
    setAvailableVouchersLoading(false)
  }, [])

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return undefined

    let active = true

    Promise.allSettled([
      api.get('/vouchers/my'),
      api.get('/vouchers/available'),
    ]).then(([myResult, availableResult]) => {
      if (!active) return
      if (myResult.status === 'fulfilled') {
        setMyVouchers(myResult.value.data.vouchers || [])
      }
      if (availableResult.status === 'fulfilled') {
        setAvailableVouchers(availableResult.value.data.vouchers || [])
      }
      setAvailableVouchersLoading(false)
    })

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    if (!showAddressForm || regions.provinces.length) return undefined

    let active = true
    api.get('/regions/provinces')
      .then(({ data }) => {
        if (active) {
          setRegions((current) => ({
            ...current,
            provinces: data.regions || [],
          }))
        }
      })
      .catch((err) => {
        if (active) {
          showToast(err.response?.data?.message || 'Data provinsi belum dapat dimuat.', 'error')
        }
      })

    return () => {
      active = false
    }
  }, [regions.provinces.length, showAddressForm, showToast])

  const loadRegions = async (type, id) => {
    setRegionLoading(true)
    try {
      const { data } = await api.get(`/regions/${type}/${id}`)
      return data.regions || []
    } catch (err) {
      showToast(err.response?.data?.message || 'Data wilayah belum dapat dimuat.', 'error')
      return null
    } finally {
      setRegionLoading(false)
    }
  }

  const selectProvince = async (provinceId) => {
    const province = regions.provinces.find((item) => item.id === provinceId)
    setAddressForm((current) => ({
      ...current,
      province: province?.name || '',
      provinceId,
      city: '',
      cityId: '',
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      cities: [],
      districts: [],
      villages: [],
    }))

    if (!provinceId) return
    const cities = await loadRegions('regencies', provinceId)
    if (cities) {
      setRegions((current) => ({ ...current, cities }))
    } else {
      setAddressForm((current) => ({ ...current, province: '', provinceId: '' }))
    }
  }

  const selectCity = async (cityId) => {
    const city = regions.cities.find((item) => item.id === cityId)
    setAddressForm((current) => ({
      ...current,
      city: city?.name || '',
      cityId,
      district: '',
      districtId: '',
      subdistrict: '',
    }))
    setRegions((current) => ({
      ...current,
      districts: [],
      villages: [],
    }))

    if (!cityId) return
    const districts = await loadRegions('districts', cityId)
    if (districts) {
      setRegions((current) => ({ ...current, districts }))
    } else {
      setAddressForm((current) => ({ ...current, city: '', cityId: '' }))
    }
  }

  const selectDistrict = async (districtId) => {
    const district = regions.districts.find((item) => item.id === districtId)
    setAddressForm((current) => ({
      ...current,
      district: district?.name || '',
      districtId,
      subdistrict: '',
    }))
    setRegions((current) => ({ ...current, villages: [] }))

    if (!districtId) return
    const villages = await loadRegions('villages', districtId)
    if (villages) {
      setRegions((current) => ({ ...current, villages }))
    } else {
      setAddressForm((current) => ({ ...current, district: '', districtId: '' }))
    }
  }

  const handleRemove = async (item) => {
    const confirmed = await confirmAction({
      title: 'Hapus produk?',
      message: `Apakah kamu yakin ingin menghapus "${item.name}" dari keranjang?`,
      confirmText: 'Ya, hapus',
      cancelText: 'Batal',
      danger: true,
    })

    if (!confirmed) return

    removeFromCart(item.id)
    showToast('Produk berhasil dihapus dari keranjang.', 'success')
  }

  const claimVoucherByCode = async (rawCode) => {
    if (!sessionStorage.getItem('tokoku_token')) {
      const redirect = buySlug ? `/cart?${searchParams.toString()}` : '/cart'
      navigate(`/auth?redirect=${encodeURIComponent(redirect)}`)
      showToast('Login terlebih dahulu untuk mengklaim voucher.', 'info')
      return
    }

    const code = String(rawCode || '').trim().toUpperCase()
    if (!code) {
      showToast('Masukkan kode voucher terlebih dahulu.', 'info')
      return
    }

    setClaimingVoucher(true)
    setClaimingCode(code)
    try {
      const { data } = await api.post('/vouchers/claim', { code })
      const claimed = data.claim
      setMyVouchers((current) => [
        claimed,
        ...current.filter((claim) => claim.id !== claimed.id),
      ])
      setSelectedVoucherClaimId(String(claimed.id))
      setVoucherCode('')
      await loadVouchers()
      showToast(data.message || `Voucher ${code} berhasil diklaim dan diterapkan.`, 'success')
    } catch (error) {
      const message =
        error.response?.data?.errors?.code?.[0] ||
        error.response?.data?.message ||
        'Voucher belum dapat diklaim.'
      showToast(message, 'error')
    } finally {
      setClaimingVoucher(false)
      setClaimingCode('')
    }
  }

  const handleClaimVoucher = async (event) => {
    event.preventDefault()
    await claimVoucherByCode(voucherCode)
  }

  const handleCheckout = () => {
    if (!sessionStorage.getItem('tokoku_token')) {
      const redirect = buySlug ? `/cart?${searchParams.toString()}` : '/cart'
      navigate(`/auth?redirect=${encodeURIComponent(redirect)}`)
      showToast('Silakan login sebelum melanjutkan checkout.', 'info')
      return
    }

    if (isPropertyCheckout && propertyCheckoutError) {
      showToast(propertyCheckoutError, 'error')
      return
    }

    if (!isPropertyCheckout && !addresses.length) {
      setShowAddressForm(true)
      showToast('Tambahkan alamat pengiriman sebelum checkout.', 'info')
      return
    }

    if (!isPropertyCheckout && !selectedAddress) {
      showToast('Pilih alamat pengiriman.', 'info')
      return
    }

    if (!checkoutPaymentMethod || paymentMethodsLoading) {
      showToast('Metode pembayaran belum tersedia. Periksa konfigurasi pembayaran atau hubungi admin.', 'info')
      return
    }

    if (!isAllCalculated) {
      showToast(
        checkoutBlockerMessage || 'Semua rincian biaya belum selesai terhitung.',
        'info'
      )
      return
    }

    if (!isPropertyCheckout && checkoutProductSubtotal > 0 && shippingQuote?.requires_shipping !== false) {
      if (shippingCalculating || !shippingQuote) {
        showToast('Tarif pengiriman belum selesai terhitung.', 'info')
        return
      }

      const missingGroup = selectedShippingGroups.find(
        (group) => !group.available || !group.selectedOption
      )

      if (!selectedShippingGroups.length || missingGroup) {
        showToast(
          missingGroup
            ? `Pilih kurir untuk toko ${missingGroup.shop_name}.`
            : 'Pilihan pengiriman belum tersedia.',
          'info'
        )
        return
      }
    }

    setCheckingOut(true)
    const checkoutPayload = {
      notes: '',
      payment_method: checkoutPaymentMethod,
    }
    if (!isPropertyCheckout) checkoutPayload.address_id = Number(selectedAddress)

    if (!isPropertyCheckout && checkoutProductSubtotal > 0 && shippingQuote?.requires_shipping) {
      checkoutPayload.shipping_carriers = Object.fromEntries(
        shippingQuote.groups.map((group) => [
          String(group.shop_id),
          String(selectedShippingRates[group.shop_id]),
        ])
      )
    }

    if (
      !isPropertyCheckout &&
      selectedVoucherClaim &&
      estimatedVoucherDiscount > 0
    ) {
      checkoutPayload.voucher_claim_id = selectedVoucherClaim.id
    }
    if (buySlug && directListing) {
      checkoutPayload.listing_id = directListing.id
      checkoutPayload.quantity = directQuantity
      if (buyVariantId) checkoutPayload.variant_id = Number(buyVariantId)
    }
    if (isPropertyCheckout) {
      checkoutPayload.checkout_type = checkoutType
      checkoutPayload.property_survey_request_id = Number(propertySurveyId)
    }

    api.post('/orders/checkout', checkoutPayload).then(({ data }) => {
      showToast(`Pesanan ${data.order.order_number} berhasil dibuat.`, 'success')
      navigate(data.payment_page_url || `/payment/${data.order.id}`)
    }).catch((err) => {
      showToast(err.response?.data?.message || err.response?.data?.errors?.cart?.[0] || 'Checkout gagal diproses.', 'error')
    }).finally(() => setCheckingOut(false))
  }

  const saveAddress = async (event) => {
    event.preventDefault()
    try {
      const addressPayload = {
        label: addressForm.label,
        recipient_name: addressForm.recipient_name,
        phone: addressForm.phone,
        province: addressForm.province,
        city: addressForm.city,
        district: addressForm.district,
        subdistrict: addressForm.subdistrict,
        postal_code: addressForm.postal_code,
        address_line: addressForm.address_line,
      }
      const { data } = await api.post('/addresses', {
        ...addressPayload,
        is_default: true,
      })
      setAddresses((current) => [...current.map((address) => ({ ...address, is_default: false })), data.address])
      setSelectedAddress(String(data.address.id))
      setShowAddressForm(false)
      setAddressForm({
        label: 'Rumah',
        recipient_name: '',
        phone: '',
        province: '',
        provinceId: '',
        city: '',
        cityId: '',
        district: '',
        districtId: '',
        subdistrict: '',
        postal_code: '',
        address_line: '',
      })
      showToast('Alamat pengiriman berhasil ditambahkan.', 'success')
    } catch (err) {
      const validation = err.response?.data?.errors
      showToast(validation ? Object.values(validation).flat().join(' ') : 'Alamat gagal disimpan.', 'error')
    }
  }

  const propertySurvey = directListing?.id != null
    && propertySurveyState?.listingId === directListing.id
    ? propertySurveyState.surveys?.find((survey) => String(survey.id) === String(propertySurveyId))
    : null
  const isPropertySurveyEligible = checkoutType === 'property_booking_fee'
    ? propertySurvey?.status === 'survey_completed'
    : checkoutType === 'property_purchase'
      ? propertySurvey?.status === 'booked' && propertySurvey.booking_order?.payment_status === 'paid'
      : false
  const propertyCheckoutPrice = isPropertySurveyEligible
    ? checkoutType === 'property_booking_fee'
      ? Number(propertySurvey.booking_fee_amount)
      : Number(directListing?.price) - Number(propertySurvey.booking_fee_amount)
    : null
  const propertyCheckoutError = !isPropertyCheckout
    ? ''
    : propertySurveyState?.error
      || (propertySurveyState?.listingId !== directListing?.id
        ? 'Memuat status survey properti...'
        : !propertySurvey
          ? 'Survey properti tidak ditemukan.'
          : !isPropertySurveyEligible
            ? 'Status survey belum memenuhi syarat untuk checkout ini.'
            : propertyCheckoutPrice < 1
              ? 'Harga pembayaran properti tidak valid.'
              : '')

  const checkoutItems = buySlug
    ? directListing
      ? [{
        ...mapListing(directListing),
        price: isPropertyCheckout ? (propertyCheckoutPrice ?? directListing.price) : directListing.price,
        variant: directListing.variants?.find((variant) => String(variant.id) === buyVariantId)?.attributes || null,
        quantity: directQuantity,
      }]
      : []
    : cart
  const checkoutCount = buySlug
    ? directListing
      ? directQuantity
      : 0
    : cartCount
  const checkoutProductSubtotal = checkoutItems.reduce(
    (total, item) => item.type === 'product'
      ? total + Math.round(Number(item.price) * Number(item.quantity))
      : total,
    0
  )
  const directListingId = directListing?.id ?? null
  const isCartPending = !buySlug && cartSyncing
  const shippingNeedsCalculation = !isPropertyCheckout && checkoutProductSubtotal > 0
  const shippingWaitingAddress = shippingNeedsCalculation && !addressesLoading && !selectedAddress
  const shippingRequestKey = shippingNeedsCalculation && !isCartPending && !addressesLoading && selectedAddress
    ? JSON.stringify({
      addressId: Number(selectedAddress),
      listingId: buySlug ? directListingId : null,
      quantity: buySlug ? directQuantity : null,
      variantId: buySlug ? buyVariantId : null,
      cart: buySlug
        ? null
        : cart.map((item) => ({
          id: item.id,
          listingId: item.listingId,
          variantId: item.variantId,
          quantity: item.quantity,
        })),
      productSubtotal: checkoutProductSubtotal,
    })
    : ''
  const shippingQuote = shippingQuoteState?.key === shippingRequestKey
    ? shippingQuoteState.data
    : null
  const shippingLoading = Boolean(
    shippingRequestKey && shippingQuoteState?.key !== shippingRequestKey
  )
  const shippingCalculating = shippingNeedsCalculation && (
    isCartPending ||
    addressesLoading ||
    shippingLoading
  )
  const shippingError = shippingQuoteState?.key === shippingRequestKey
    ? shippingQuoteState.error
    : ''
  const selectedShippingRates = selectedShippingRatesState?.key === shippingRequestKey
    ? selectedShippingRatesState.rates
    : {}
  const checkoutServiceSubtotal = checkoutItems.reduce(
    (total, item) => item.type === 'service'
      ? total + Math.round(Number(item.price) * Number(item.quantity))
      : total,
    0
  )
  const checkoutSubtotal = checkoutProductSubtotal + checkoutServiceSubtotal
  const checkoutPaymentMethod = (isPropertyCheckout || checkoutServiceSubtotal > 0) && selectedPaymentMethod === 'cod'
    ? availablePaymentMethods.find((method) => method !== 'cod') || ''
    : selectedPaymentMethod

  useEffect(() => {
    if (!sessionStorage.getItem('tokoku_token')) return undefined

    let active = true
    api.get('/payment/manual-transfer/instructions')
      .then(({ data }) => {
        if (!active) return
        const methods = (data.available_payment_methods || ['cod'])
          .filter((method) => method !== 'cod' || (!isPropertyCheckout && checkoutServiceSubtotal === 0))
        setAvailablePaymentMethods(methods)
        setSelectedPaymentMethod(
          methods.includes('midtrans')
            ? 'midtrans'
            : methods.includes('manual_transfer')
              ? 'manual_transfer'
              : methods[0] || ''
        )
      })
      .catch((error) => {
        console.error('Metode pembayaran:', error)
        if (active) {
          const fallbackMethods = !isPropertyCheckout && checkoutServiceSubtotal === 0 ? ['cod'] : []
          setAvailablePaymentMethods(fallbackMethods)
          setSelectedPaymentMethod(fallbackMethods[0] || '')
        }
      })
      .finally(() => {
        if (active) setPaymentMethodsLoading(false)
      })

    return () => {
      active = false
    }
  }, [checkoutServiceSubtotal, isPropertyCheckout])
  const checkoutServiceDpAmount = checkoutItems.reduce(
    (total, item) => item.type === 'service'
      ? total + Math.round(
        Number(item.price) * Number(item.quantity) *
        Number(item.dpPercentage ?? 100) / 100
      )
      : total,
    0
  )
  const checkoutServiceFee = checkoutType === 'property_booking_fee'
    ? 0
    : Math.round(checkoutProductSubtotal * 0.05)
  const remainingServiceAmount = Math.max(
    0,
    checkoutServiceSubtotal - checkoutServiceDpAmount
  )
  const directVariant = directListing?.variants?.find((variant) => String(variant.id) === buyVariantId)
  const directStock = directVariant?.stock ?? directListing?.product_detail?.stock ?? 100
  const selectedAddressRecord = addresses.find((address) => String(address.id) === selectedAddress)
  const selectedAddressLocation = selectedAddressRecord
    ? [
      selectedAddressRecord.address_line,
      selectedAddressRecord.subdistrict,
      selectedAddressRecord.district,
      selectedAddressRecord.city,
      selectedAddressRecord.province,
      selectedAddressRecord.postal_code,
    ].filter(Boolean).join(', ')
    : ''

  const shippingGroups = shippingQuote?.groups || []

  const selectedShippingGroups = shippingGroups.map((group) => {
    const selectedCode = String(selectedShippingRates[group.shop_id] || '')
    const selectedOption = group.available
      ? (group.options?.find(
        (item) => (item.carrier_code || String(item.rate_id)) === selectedCode
      ) || null)
      : null

    return {
      ...group,
      selectedOption,
    }
  })

  const selectedShippingTotal = selectedShippingGroups.reduce(
    (total, group) => total + Number(group.selectedOption?.shipping_fee || 0),
    0
  )

  const shippingQuoteReady = !shippingNeedsCalculation || (
    !shippingCalculating &&
    !shippingError &&
    Boolean(shippingQuote)
  )

  const allShippingGroupsSelected = !shippingNeedsCalculation || (
    shippingQuoteReady && (
      shippingQuote?.requires_shipping === false || (
        selectedShippingGroups.length > 0 &&
        selectedShippingGroups.every((group) =>
          group.available &&
          group.selectedOption !== null &&
          Number.isFinite(Number(group.selectedOption.shipping_fee))
        )
      )
    )
  )

  const evaluateVoucherForCheckout = (voucher) => {
    if (!voucher || !voucher.is_active && voucher.is_active !== undefined) {
      return { applicable: false, discount: 0, reason: 'Voucher tidak aktif.' }
    }

    const category = resolveVoucherCategory(voucher)
    const mode = resolveVoucherMode(voucher)
    const shopId = voucher.shop_id ? Number(voucher.shop_id) : null
    const scopedItems = shopId
      ? checkoutItems.filter((item) => Number(item.shopId) === shopId)
      : checkoutItems

    if (shopId && scopedItems.length === 0) {
      const shopName = voucher.shop?.name || voucher.source_name || 'toko terkait'
      return {
        applicable: false,
        discount: 0,
        reason: `Khusus produk/layanan dari ${shopName}`,
      }
    }

    const scopedProductSubtotal = scopedItems.reduce(
      (total, item) => item.type === 'product'
        ? total + Math.round(Number(item.price) * Number(item.quantity))
        : total,
      0
    )
    const scopedServiceSubtotal = scopedItems.reduce(
      (total, item) => item.type === 'service'
        ? total + Math.round(Number(item.price) * Number(item.quantity))
        : total,
      0
    )
    const scopedServiceDp = scopedItems.reduce(
      (total, item) => item.type === 'service'
        ? total + Math.round(
          Number(item.price) * Number(item.quantity) * Number(item.dpPercentage ?? 100) / 100
        )
        : total,
      0
    )
    const scopedServiceFee = Math.round(scopedProductSubtotal * 0.05)

    const scopedShippingGroup = shopId
      ? selectedShippingGroups.find((group) => Number(group.shop_id) === shopId)
      : null
    const scopedShipping = shopId
      ? Number(scopedShippingGroup?.selectedOption?.shipping_fee || 0)
      : selectedShippingTotal
    const scopedShippingReady = !shippingNeedsCalculation || (
      shopId ? Boolean(scopedShippingGroup?.selectedOption) : allShippingGroupsSelected
    )

    const minOrder = Number(voucher.min_order_amount || 0)
    if (minOrder > 0 && (scopedProductSubtotal + scopedServiceSubtotal) < minOrder) {
      return {
        applicable: false,
        discount: 0,
        reason: `Min. belanja ${formatPrice(minOrder)}`,
      }
    }

    let eligibleBase = 0
    if (category === 'shipping') {
      if (!shippingNeedsCalculation || scopedProductSubtotal <= 0) {
        return { applicable: false, discount: 0, reason: 'Khusus produk dengan pengiriman fisik' }
      }
      if (!scopedShippingReady) {
        return { applicable: false, discount: 0, reason: 'Pilih kurir terlebih dahulu untuk hitung potongan' }
      }
      eligibleBase = scopedShipping
    } else if (category === 'product') {
      if (scopedProductSubtotal <= 0) {
        return { applicable: false, discount: 0, reason: 'Khusus pembelian produk' }
      }
      eligibleBase = scopedProductSubtotal
    } else if (category === 'service') {
      if (scopedServiceDp <= 0) {
        return { applicable: false, discount: 0, reason: 'Khusus pemesanan layanan' }
      }
      eligibleBase = scopedServiceDp
    } else if (category === 'service_fee') {
      if (scopedServiceFee <= 0) {
        return { applicable: false, discount: 0, reason: 'Tidak ada biaya layanan platform' }
      }
      eligibleBase = scopedServiceFee
    } else if (category === 'all') {
      eligibleBase = scopedProductSubtotal + scopedServiceDp + scopedServiceFee + scopedShipping
    }

    if (eligibleBase < 1) {
      return { applicable: false, discount: 0, reason: 'Belum memenuhi syarat potongan' }
    }

    const value = Number(voucher.discount_value || 0)
    const cap = voucher.max_discount_amount != null && Number(voucher.max_discount_amount) > 0
      ? Math.round(Number(voucher.max_discount_amount))
      : null

    let rawDiscount = mode === 'fixed'
      ? Math.round(value)
      : Math.round(eligibleBase * value / 100)

    if (cap !== null) {
      rawDiscount = Math.min(rawDiscount, cap)
    }

    const preDiscountTotal = checkoutProductSubtotal + checkoutServiceDpAmount + checkoutServiceFee + selectedShippingTotal
    let discount = Math.min(rawDiscount, eligibleBase)
    if (preDiscountTotal > 1) {
      discount = Math.min(discount, preDiscountTotal - 1)
    }
    discount = Math.max(0, discount)

    if (discount < 1) {
      return { applicable: false, discount: 0, reason: 'Tidak ada potongan untuk pesanan ini' }
    }

    return {
      applicable: true,
      discount,
      category,
      reason: '',
    }
  }

  const eligibleVoucherClaims = myVouchers.filter((claim) =>
    !claim.used_at &&
    !claim.used_order_id &&
    claim.voucher?.is_active
  )

  const selectedVoucherClaim = eligibleVoucherClaims.find(
    (claim) => String(claim.id) === String(selectedVoucherClaimId)
  )

  const selectedVoucherEvaluation = selectedVoucherClaim
    ? evaluateVoucherForCheckout(selectedVoucherClaim.voucher)
    : { applicable: false, discount: 0, reason: '' }

  const estimatedVoucherDiscount = selectedVoucherEvaluation.applicable
    ? selectedVoucherEvaluation.discount
    : 0

  const filteredAvailableVouchers = availableVouchers.filter((voucher) => {
    if (voucherSourceFilter === 'admin') return !voucher.shop_id
    if (voucherSourceFilter === 'shop') return Boolean(voucher.shop_id)
    return true
  })
  const adminVoucherCount = availableVouchers.filter((voucher) => !voucher.shop_id).length
  const shopVoucherCount = availableVouchers.filter((voucher) => Boolean(voucher.shop_id)).length

  const checkoutPaymentAmount =
    checkoutProductSubtotal +
    checkoutServiceDpAmount +
    checkoutServiceFee +
    selectedShippingTotal -
    estimatedVoucherDiscount

  const checkoutBlockerMessage = (() => {
    if (checkingOut) return ''
    if (isCartPending) return 'Menunggu pembaruan keranjang dan perhitungan ulang ongkos kirim...'
    if (buySlug && !directListing && !directListingError) return 'Memuat detail produk...'
    if (buySlug && directListingError) return directListingError
    if (isPropertyCheckout) {
      if (propertyCheckoutError) return propertyCheckoutError
      if (!propertySurvey || !(Number(propertyCheckoutPrice) > 0)) {
        return 'Total pembayaran properti belum terhitung.'
      }
      if (paymentMethodsLoading) return 'Memuat metode pembayaran...'
      if (!checkoutPaymentMethod) return 'Pilih metode pembayaran terlebih dahulu.'
      return ''
    }

    if (!checkoutItems.length || checkoutSubtotal <= 0) {
      return 'Total pesanan belum terhitung.'
    }
    if (addressesLoading) return 'Memuat alamat pengiriman...'
    if (!selectedAddress) {
      return 'Tambahkan atau pilih alamat pengiriman untuk menghitung ongkos kirim.'
    }
    if (shippingNeedsCalculation) {
      if (shippingCalculating) return 'Menghitung estimasi berat, jarak, dan ongkos kirim...'
      if (shippingError) return shippingError
      if (!shippingQuote) return 'Tarif ongkos kirim belum terhitung.'
      if (shippingQuote.requires_shipping !== false) {
        const unavailableGroup = selectedShippingGroups.find((group) => !group.available)
        if (unavailableGroup) {
          return unavailableGroup.message || `Ongkos kirim toko ${unavailableGroup.shop_name} belum dapat dihitung.`
        }
        const unselectedGroup = selectedShippingGroups.find((group) => !group.selectedOption)
        if (unselectedGroup || selectedShippingGroups.length === 0) {
          return unselectedGroup
            ? `Pilih kurir (JNE, JNT, atau TIKI) untuk toko ${unselectedGroup.shop_name} agar ongkir dan total terhitung.`
            : 'Pilih kurir pengiriman terlebih dahulu agar total pesanan terhitung.'
        }
      }
    }
    if (paymentMethodsLoading) return 'Memuat metode pembayaran...'
    if (!checkoutPaymentMethod) return 'Metode pembayaran belum tersedia.'
    if (!Number.isFinite(checkoutPaymentAmount) || checkoutPaymentAmount <= 0) {
      return 'Total pembayaran belum terhitung.'
    }
    return ''
  })()

  const isAllCalculated = checkoutBlockerMessage === ''

  useEffect(() => {
    if (!shippingRequestKey) return undefined

    let active = true
    const payload = {
      address_id: Number(selectedAddress),
    }

    if (buySlug && directListingId) {
      payload.listing_id = directListingId
      payload.quantity = directQuantity
      if (buyVariantId) payload.variant_id = Number(buyVariantId)
    }

    api.post('/shipping/quotes', payload)
      .then(({ data }) => {
        if (!active) return
        setShippingQuoteState({ key: shippingRequestKey, data, error: '' })
      })
      .catch((error) => {
        if (!active) return
        const validationMessages = Object.values(
          error.response?.data?.errors || {}
        ).flat()
        setShippingQuoteState({
          key: shippingRequestKey,
          data: null,
          error: validationMessages[0] ||
            error.response?.data?.message ||
            'Tarif pengiriman belum dapat dimuat.',
        })
      })

    return () => {
      active = false
    }
  }, [
    shippingRequestKey,
    selectedAddress,
    buySlug,
    directListingId,
    buyVariantId,
    directQuantity,
  ])

  return (
    <main className="cart-page">
      <div className="cart-container">
        <Link to="/" className="cart-back-link">
          <ArrowLeft size={17} />
          Lanjut belanja
        </Link>

        <div className="cart-heading">
          <div>
            <span className="cart-kicker">SITOKO • BELANJA</span>
            <h1>{isPropertyCheckout ? 'Checkout Properti' : buySlug ? 'Checkout Cepat' : 'Keranjang Belanja'}</h1>
            <p>{isPropertyCheckout
              ? checkoutType === 'property_booking_fee'
                ? 'Booking fee dibayarkan ke SiTOKO menggunakan metode pembayaran yang tersedia.'
                : 'Bayar sisa harga properti setelah booking fee berhasil dibayar.'
              : buySlug
                ? 'Selesaikan pembelian listing ini tanpa mengubah isi keranjang.'
                : 'Periksa kembali produk pilihanmu sebelum melanjutkan.'}</p>
          </div>

          <div className="cart-heading-icon">
            <ShoppingCart size={27} />
          </div>
        </div>

        {isPropertyCheckout && !buySlug ? (
          <section className="cart-empty">
            <h2>Checkout properti tidak valid</h2>
            <p>Pilih listing rumah atau tanah dan lanjutkan dari permintaan survey.</p>
            <Link to="/products" className="cart-primary-button">Kembali ke katalog</Link>
          </section>
        ) : buySlug && !directListing && !directListingError ? (
          <section className="cart-empty">
            <p>Memuat listing untuk checkout...</p>
          </section>
        ) : buySlug && directListingError ? (
          <section className="cart-empty">
            <h2>Listing tidak dapat di-checkout</h2>
            <p>{directListingError}</p>
            <Link to="/products" className="cart-primary-button">Kembali ke katalog</Link>
          </section>
        ) : checkoutItems.length === 0 ? (
          <section className="cart-empty">
            <div className="cart-empty-icon">
              <ShoppingBag size={43} />
            </div>
            <h2>Keranjangmu masih kosong</h2>
            <p>Yuk, temukan produk menarik dan tambahkan ke keranjangmu.</p>
            <Link to="/" className="cart-primary-button">
              Mulai Belanja <ArrowRight size={17} />
            </Link>
          </section>
        ) : (
          <div className="cart-layout">
            <div className="cart-checkout-steps" aria-label="Tahapan checkout">
              <div className="cart-checkout-step complete">
                <span><Check size={14} /></span>
                <div><small>LANGKAH 01</small><strong>Keranjang</strong></div>
              </div>
              <div className="cart-step-connector complete" />
              <div className="cart-checkout-step current" aria-current="step">
                <span>02</span>
                <div><small>LANGKAH 02</small><strong>{isPropertyCheckout ? 'Detail transaksi' : 'Pengiriman'}</strong></div>
              </div>
              <div className="cart-step-connector" />
              <div className="cart-checkout-step">
                <span>03</span>
                <div><small>LANGKAH 03</small><strong>Pembayaran</strong></div>
              </div>
            </div>

            <div className="cart-main-column">
              {isPropertyCheckout && (
                <section className={`cart-property-notice${propertyCheckoutError ? ' error' : ''}`} role="status">
                  <strong>{checkoutType === 'property_booking_fee' ? 'Pembayaran booking fee' : 'Pelunasan properti'}</strong>
                  <span>{propertyCheckoutError || (
                    checkoutType === 'property_booking_fee'
                      ? 'Booking fee diterima platform, tidak refundable, dan tidak mengurangi hak seller atas transaksi akhir.'
                      : 'Nominal checkout adalah harga listing dikurangi booking fee yang sudah dibayarkan.'
                  )}</span>
                </section>
              )}
              <section className="cart-items-section">
              <div className="cart-items-heading">
                <div>
                  <span className="cart-section-eyebrow">RINGKASAN PRODUK</span>
                  <h2>{isPropertyCheckout
                    ? checkoutType === 'property_booking_fee' ? 'Booking fee properti' : 'Sisa harga properti'
                    : buySlug ? 'Listing yang akan dibeli' : 'Produk Pilihanmu'}</h2>
                </div>
                <span className="cart-item-count">{checkoutCount} barang</span>
              </div>

              <div className="cart-items-list">
                {checkoutItems.map((item) => {
                  const Icon = typeof item.icon === 'function' || item.icon?.$$typeof
                    ? item.icon
                    : ShoppingBag

                  return (
                    <article className="cart-item" key={item.id}>
                      <div className={`cart-item-visual visual-${item.color || 'blue'}`}>
                        <Icon size={36} strokeWidth={1.5} />
                      </div>

                      <div className="cart-item-info">
                        <span className="cart-item-category">{item.category}</span>
                        <h3>{item.name}</h3>
                        <p className="cart-item-seller">{item.seller}</p>
                        {item.variant && (
                          <p className="cart-item-variant">
                            {Object.entries(item.variant).map(([key, value]) => `${key === 'size' ? 'Ukuran' : 'Warna'}: ${value}`).join(' · ')}
                          </p>
                        )}
                        <strong>{formatPrice(item.price)}</strong>
                        {item.type === 'service' && (
                          <p className="cart-item-variant">
                            DP {Number(item.dpPercentage ?? 100)}% · Bayar sekarang {formatPrice(
                              item.price * item.quantity * Number(item.dpPercentage ?? 100) / 100
                            )}
                          </p>
                        )}

                        <div className="cart-quantity">
                          <button
                            type="button"
                            disabled={item.type === 'service' || isCartPending || (buySlug
                              ? directQuantity <= 1
                              : item.quantity <= 1)}
                            onClick={() => buySlug
                              ? setDirectQuantity((quantity) => quantity - 1)
                              : updateQuantity(item.id, item.quantity - 1)}
                            aria-label={`Kurangi jumlah ${item.name}`}
                          >
                            <Minus size={15} />
                          </button>

                          <span>{item.quantity}</span>

                          <button
                            type="button"
                            disabled={item.type === 'service' || isCartPending || (buySlug
                              && directQuantity >= Number(directStock))}
                            onClick={() => buySlug
                              ? setDirectQuantity((quantity) => Math.min(
                                quantity + 1,
                                Number(directStock)
                              ))
                              : updateQuantity(item.id, item.quantity + 1)}
                            aria-label={`Tambah jumlah ${item.name}`}
                          >
                            <Plus size={15} />
                          </button>
                        </div>
                      </div>

                      <div className="cart-item-actions">
                        {!buySlug && <button
                          type="button"
                          className="cart-remove-button"
                          disabled={isCartPending}
                          onClick={() => handleRemove(item)}
                          aria-label={`Hapus ${item.name}`}
                        >
                          <Trash2 size={17} />
                        </button>}
                        <span className="cart-item-total">
                          {formatPrice(item.price * item.quantity)}
                        </span>
                      </div>
                    </article>
                  )
                })}
              </div>
              </section>

              {!isPropertyCheckout && <section className="cart-delivery-section">
              <header className="cart-feature-heading">
                <div className="cart-feature-icon delivery"><MapPin size={20} /></div>
                <div>
                  <span className="cart-section-eyebrow">TUJUAN PESANAN</span>
                  <h2>Alamat pengiriman</h2>
                  <p>Pilih alamat yang akan digunakan untuk pesanan ini.</p>
                </div>
              </header>

              {addresses.length > 0 ? (
                <>
                  <div className="cart-address-select">
                    <label>
                      Pilih alamat tersimpan
                      <select value={selectedAddress} onChange={(event) => setSelectedAddress(event.target.value)}>
                        {addresses.map((address) => (
                          <option key={address.id} value={address.id}>
                            {address.label} - {address.address_line}
                          </option>
                        ))}
                      </select>
                    </label>
                    <button type="button" onClick={() => setShowAddressForm(true)}>
                      <Plus size={15} /> Tambah alamat
                    </button>
                  </div>
                  {selectedAddressRecord && (
                    <div className="cart-address-preview">
                      <div className="cart-address-preview-icon"><Truck size={18} /></div>
                      <div>
                        <div className="cart-address-preview-title">
                          <strong>{selectedAddressRecord.label || 'Alamat pengiriman'}</strong>
                          {selectedAddressRecord.is_default && <span>UTAMA</span>}
                        </div>
                        <p>{selectedAddressRecord.recipient_name} · {selectedAddressRecord.phone}</p>
                        <small>{selectedAddressLocation}</small>
                      </div>
                    </div>
                  )}
                </>
              ) : (
                <div className="cart-address-empty">
                  <div>
                    <strong>Tambahkan alamat tujuan</strong>
                    <p>Alamat diperlukan agar pesanan dapat diproses.</p>
                  </div>
                  <button type="button" onClick={() => setShowAddressForm(true)}>
                    <Plus size={15} /> Tambah alamat
                  </button>
                </div>
              )}

              {showAddressForm && (
                <form className="cart-address-form" onSubmit={saveAddress}>
                  <div className="cart-address-form-heading">
                    <div>
                      <strong>Alamat baru</strong>
                      <span>Lengkapi detail penerima dan lokasi.</span>
                    </div>
                    <button type="button" className="cart-address-form-close" onClick={() => setShowAddressForm(false)}>
                      Batal
                    </button>
                  </div>
                  <div className="cart-address-form-grid">
                    {[
                      ['label', 'Label alamat'],
                      ['recipient_name', 'Nama penerima'],
                      ['phone', 'Nomor penerima'],
                    ].map(([name, label]) => (
                      <label key={name}>
                        {label}
                        <input
                          name={name}
                          value={addressForm[name]}
                          onChange={(event) => setAddressForm((current) => ({
                            ...current,
                            [name]: event.target.value,
                          }))}
                          required
                          maxLength={name === 'label' ? 50 : name === 'phone' ? 20 : 100}
                        />
                      </label>
                    ))}
                    <label>
                      Provinsi
                      <select
                        required
                        disabled={regionLoading}
                        value={addressForm.provinceId}
                        onChange={(event) => selectProvince(event.target.value)}
                      >
                        <option value="">Pilih provinsi</option>
                        {regions.provinces.map((province) => (
                          <option key={province.id} value={province.id}>{province.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kota/Kabupaten
                      <select
                        required
                        disabled={!addressForm.provinceId || regionLoading}
                        value={addressForm.cityId}
                        onChange={(event) => selectCity(event.target.value)}
                      >
                        <option value="">Pilih kota/kabupaten</option>
                        {regions.cities.map((city) => (
                          <option key={city.id} value={city.id}>{city.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kecamatan
                      <select
                        required
                        disabled={!addressForm.cityId || regionLoading}
                        value={addressForm.districtId}
                        onChange={(event) => selectDistrict(event.target.value)}
                      >
                        <option value="">Pilih kecamatan</option>
                        {regions.districts.map((district) => (
                          <option key={district.id} value={district.id}>{district.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kelurahan/Desa
                      <select
                        required
                        disabled={!addressForm.districtId || regionLoading}
                        value={addressForm.subdistrict}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          subdistrict: event.target.value,
                        }))}
                      >
                        <option value="">Pilih kelurahan/desa</option>
                        {regions.villages.map((village) => (
                          <option key={village.id} value={village.name}>{village.name}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Kode pos
                      <input
                        inputMode="numeric"
                        pattern="[0-9]{5}"
                        value={addressForm.postal_code}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          postal_code: event.target.value.replace(/\D/g, '').slice(0, 5),
                        }))}
                        required
                        maxLength={5}
                      />
                    </label>
                    <label className="cart-address-full">
                      Alamat lengkap
                      <textarea
                        value={addressForm.address_line}
                        onChange={(event) => setAddressForm((current) => ({
                          ...current,
                          address_line: event.target.value,
                        }))}
                        required
                        maxLength={500}
                        rows={3}
                      />
                    </label>
                  </div>
                  <div className="cart-address-form-actions">
                    <button type="button" onClick={() => setShowAddressForm(false)}>Batal</button>
                    <button type="submit" disabled={regionLoading}>
                      {regionLoading ? 'Memuat wilayah...' : 'Simpan alamat'}
                    </button>
                  </div>
                </form>
              )}
              </section>}

              <section className="cart-payment-card">
              <div className="cart-feature-icon payment"><ShieldCheck size={20} /></div>
              <div className="cart-payment-copy">
                <span className="cart-section-eyebrow">PEMBAYARAN AMAN</span>
                <h2>Pilih metode pembayaran</h2>
                <p>{isPropertyCheckout
                  ? 'COD tidak tersedia untuk pembayaran transaksi properti.'
                  : 'Metode pembayaran pesanan ini akan diproses sesuai pilihanmu.'}</p>
                <div className="cart-payment-options">
                  {availablePaymentMethods.includes('midtrans') && (
                    <label>
                      <input
                        type="radio"
                        name="checkout-payment-method"
                        value="midtrans"
                        checked={checkoutPaymentMethod === 'midtrans'}
                        onChange={(event) => setSelectedPaymentMethod(event.target.value)}
                      />
                      <span><strong>Midtrans</strong><small>Bayar aman di popup SiTOKO</small></span>
                    </label>
                  )}
                  {availablePaymentMethods.includes('manual_transfer') && (
                    <label>
                      <input
                        type="radio"
                        name="checkout-payment-method"
                        value="manual_transfer"
                        checked={checkoutPaymentMethod === 'manual_transfer'}
                        onChange={(event) => setSelectedPaymentMethod(event.target.value)}
                      />
                      <span><strong>Transfer manual</strong><small>Unggah bukti transfer untuk diverifikasi</small></span>
                    </label>
                  )}
                  {availablePaymentMethods.includes('cod') && checkoutServiceSubtotal === 0 && (
                    <label>
                      <input
                        type="radio"
                        name="checkout-payment-method"
                        value="cod"
                        checked={checkoutPaymentMethod === 'cod'}
                        onChange={(event) => setSelectedPaymentMethod(event.target.value)}
                      />
                      <span><strong>COD</strong><small>Bayar saat barang diterima kurir</small></span>
                    </label>
                  )}
                  {!paymentMethodsLoading && availablePaymentMethods.length === 0 && (
                    <small>Belum ada metode pembayaran yang tersedia untuk pesanan ini.</small>
                  )}
                </div>
              </div>
              <div className="cart-payment-mark"><CreditCard size={18} /><span>PEMBAYARAN</span></div>
              </section>
            </div>

            <aside className="cart-summary">
              <div className="cart-summary-heading">
                <div>
                  <span className="cart-section-eyebrow">SATU LANGKAH LAGI</span>
                  <h2>Ringkasan belanja</h2>
                </div>
                <div className="cart-summary-icon"><ShoppingBag size={18} /></div>
              </div>

              {!isPropertyCheckout && <section className="cart-voucher-box">
                <form className="cart-voucher-form" onSubmit={handleClaimVoucher}>
                  <label htmlFor="cart-voucher-code">
                    <Ticket size={16} /> Ticket & Kode Voucher Potongan
                  </label>
                  <div className="cart-voucher-input-row">
                    <input
                      id="cart-voucher-code"
                      type="text"
                      value={voucherCode}
                      onChange={(event) => setVoucherCode(event.target.value.toUpperCase())}
                      placeholder="Masukkan kode voucher atau pilih di bawah"
                      maxLength={40}
                      autoComplete="off"
                    />
                    <button type="submit" disabled={claimingVoucher}>
                      {claimingVoucher && !claimingCode ? 'Mengklaim...' : 'Klaim Voucher'}
                    </button>
                  </div>
                  <p>
                    Gunakan voucher dari Admin SiToko atau Toko untuk memotong ongkir, biaya layanan, maupun harga produk/layanan secara otomatis.
                  </p>
                </form>

                <div className="cart-voucher-browser">
                  <div className="cart-voucher-browser-header">
                    <strong>Voucher tersedia</strong>
                    <div className="cart-voucher-tabs" role="tablist" aria-label="Filter sumber voucher">
                      <button
                        type="button"
                        role="tab"
                        aria-selected={voucherSourceFilter === 'all'}
                        className={voucherSourceFilter === 'all' ? 'active' : ''}
                        onClick={() => setVoucherSourceFilter('all')}
                      >
                        Semua ({availableVouchers.length})
                      </button>
                      <button
                        type="button"
                        role="tab"
                        aria-selected={voucherSourceFilter === 'admin'}
                        className={voucherSourceFilter === 'admin' ? 'active' : ''}
                        onClick={() => setVoucherSourceFilter('admin')}
                      >
                        Admin SiToko ({adminVoucherCount})
                      </button>
                      <button
                        type="button"
                        role="tab"
                        aria-selected={voucherSourceFilter === 'shop'}
                        className={voucherSourceFilter === 'shop' ? 'active' : ''}
                        onClick={() => setVoucherSourceFilter('shop')}
                      >
                        Toko ({shopVoucherCount})
                      </button>
                    </div>
                  </div>

                  {availableVouchersLoading ? (
                    <p className="cart-voucher-empty">Memuat daftar voucher tersedia...</p>
                  ) : filteredAvailableVouchers.length === 0 ? (
                    <p className="cart-voucher-empty">
                      Belum ada voucher aktif yang tersedia pada filter ini.
                    </p>
                  ) : (
                    <div className="cart-voucher-ticket-list">
                      {filteredAvailableVouchers.map((voucher) => {
                        const myClaim = myVouchers.find((claim) => claim.voucher_id === voucher.id) || voucher.claim
                        const isUsed = Boolean(myClaim?.used_at || myClaim?.used_order_id)
                        const isSelected = Boolean(myClaim && String(myClaim.id) === String(selectedVoucherClaimId))
                        const evaluation = evaluateVoucherForCheckout(voucher)
                        const categoryLabel = voucher.category_label || VOUCHER_CATEGORY_LABELS[resolveVoucherCategory(voucher)]

                        return (
                          <div className={`cart-voucher-ticket${isSelected ? ' selected' : ''}`} key={voucher.id}>
                            <div className="cart-voucher-ticket-top">
                              <span className={`cart-voucher-source ${voucher.shop_id ? 'shop' : 'admin'}`}>
                                {voucher.shop_id ? <Store size={11} /> : <ShieldCheck size={11} />}
                                {voucher.source_name || (voucher.shop?.name ? voucher.shop.name : 'Admin SiToko')}
                              </span>
                              <span className="cart-voucher-category-pill">{categoryLabel}</span>
                            </div>

                            <div className="cart-voucher-ticket-body">
                              <div>
                                <div className="cart-voucher-ticket-title">
                                  <b>{voucher.code}</b>
                                  <span>{voucher.name}</span>
                                </div>
                                <small className="cart-voucher-benefit">
                                  {formatVoucherBenefit(voucher)}
                                  {Number(voucher.min_order_amount) > 0
                                    ? ` · Min. belanja ${formatPrice(voucher.min_order_amount)}`
                                    : ''}
                                </small>
                                {voucher.new_user_blocked && !myClaim && (
                                  <small className="cart-voucher-reason">Khusus pengguna baru yang belum pernah bayar</small>
                                )}
                                {!voucher.new_user_blocked && evaluation.applicable ? (
                                  <small className="cart-voucher-saving">
                                    Hemat otomatis -{formatPrice(evaluation.discount)}
                                  </small>
                                ) : !voucher.new_user_blocked && evaluation.reason ? (
                                  <small className="cart-voucher-reason">{evaluation.reason}</small>
                                ) : null}
                              </div>

                              <div className="cart-voucher-ticket-action">
                                {isUsed ? (
                                  <span className="cart-voucher-used-pill">Sudah dipakai</span>
                                ) : myClaim ? (
                                  <button
                                    type="button"
                                    className={`cart-voucher-apply-btn${isSelected ? ' active' : ''}`}
                                    onClick={() => setSelectedVoucherClaimId(isSelected ? '' : String(myClaim.id))}
                                  >
                                    {isSelected ? 'Dipakai ✓' : 'Pakai'}
                                  </button>
                                ) : (
                                  <button
                                    type="button"
                                    className="cart-voucher-apply-btn"
                                    disabled={claimingVoucher || voucher.new_user_blocked}
                                    onClick={() => claimVoucherByCode(voucher.code)}
                                  >
                                    {claimingCode === voucher.code ? 'Mengklaim...' : 'Klaim & Pakai'}
                                  </button>
                                )}
                              </div>
                            </div>
                          </div>
                        )
                      })}
                    </div>
                  )}
                </div>

                {eligibleVoucherClaims.length > 0 && (
                  <div className="cart-voucher-select">
                    <label htmlFor="cart-selected-voucher">
                      Voucher diklaim yang digunakan
                    </label>
                    <select
                      id="cart-selected-voucher"
                      value={selectedVoucherClaimId}
                      onChange={(event) => setSelectedVoucherClaimId(event.target.value)}
                    >
                      <option value="">Tidak menggunakan voucher</option>
                      {eligibleVoucherClaims.map((claim) => {
                        const evalResult = evaluateVoucherForCheckout(claim.voucher)
                        const sourceText = claim.voucher?.shop?.name ? `Toko: ${claim.voucher.shop.name}` : 'Admin SiToko'
                        return (
                          <option key={claim.id} value={claim.id}>
                            {claim.voucher.code} ({sourceText}) · {formatVoucherBenefit(claim.voucher)}
                            {evalResult.applicable ? ` · Hemat ${formatPrice(evalResult.discount)}` : ''}
                          </option>
                        )
                      })}
                    </select>
                    {selectedVoucherClaim && !selectedVoucherEvaluation.applicable && selectedVoucherEvaluation.reason && (
                      <small className="cart-voucher-reason">
                        Voucher {selectedVoucherClaim.voucher?.code}: {selectedVoucherEvaluation.reason}
                      </small>
                    )}
                  </div>
                )}
              </section>}

              {shippingNeedsCalculation &&
                (shippingCalculating || shippingWaitingAddress || shippingError || shippingQuote?.requires_shipping) && (
                <section className="cart-shipping-options">
                  <div className="cart-shipping-options-heading">
                    <Truck size={18} />
                    <strong>Pilihan kurir per toko</strong>
                  </div>

                  {shippingWaitingAddress && (
                    <p className="cart-shipping-status error">
                      Pilih atau tambahkan alamat pengiriman untuk menghitung tarif ongkos kirim (JNE, JNT, atau TIKI).
                    </p>
                  )}

                  {shippingCalculating && !shippingWaitingAddress && (
                    <p className="cart-shipping-status">
                      Menghitung estimasi jarak, berat, dan tarif ongkos kirim...
                    </p>
                  )}

                  {!shippingCalculating && shippingError && (
                    <p className="cart-shipping-status error">
                      {shippingError}
                    </p>
                  )}

                  {!shippingCalculating && shippingQuote && selectedShippingGroups.map((group) => (
                    <div className="cart-shipping-group" key={group.shop_id}>
                      <label htmlFor={`shipping-shop-${group.shop_id}`}>
                        {group.shop_name}
                      </label>
                      {group.available && group.distance_km != null && group.billable_weight_grams != null && (
                        <small className="cart-shipping-meta">
                          Estimasi jarak {group.distance_km} km · Berat tagih {(group.billable_weight_grams / 1000).toLocaleString('id-ID')} kg
                          {group.actual_weight_grams != null
                            ? ` (berat produk ${(group.actual_weight_grams / 1000).toLocaleString('id-ID')} kg)`
                            : ''}
                        </small>
                      )}

                      {group.available ? (
                        <>
                          <select
                            id={`shipping-shop-${group.shop_id}`}
                            disabled={shippingCalculating}
                            value={selectedShippingRates[group.shop_id] || ''}
                            onChange={(event) => setSelectedShippingRatesState((current) => ({
                              key: shippingRequestKey,
                              rates: {
                                ...(current?.key === shippingRequestKey ? current.rates : {}),
                                [group.shop_id]: event.target.value,
                              },
                            }))}
                          >
                            <option value="">Pilih kurir (JNE, JNT, atau TIKI)</option>
                            {group.options.map((option) => (
                              <option
                                key={option.carrier_code || option.rate_id}
                                value={option.carrier_code || option.rate_id}
                              >
                                {option.carrier} · {option.service} · {formatPrice(option.shipping_fee)}
                                {option.estimated_min_days && option.estimated_max_days
                                  ? ` · ${option.estimated_min_days}-${option.estimated_max_days} hari`
                                  : ''}
                              </option>
                            ))}
                          </select>

                          {group.selectedOption ? (
                            <div className="cart-shipping-selected-detail" role="status">
                              <div className="cart-shipping-selected-header">
                                <strong>
                                  Kurir dipilih: {group.selectedOption.carrier} · {group.selectedOption.service}
                                </strong>
                                <strong>{formatPrice(group.selectedOption.shipping_fee)}</strong>
                              </div>
                              <p>
                                Ongkos kirim untuk {group.shop_name}
                                {group.selectedOption.estimated_min_days && group.selectedOption.estimated_max_days
                                  ? ` · Estimasi tiba ${group.selectedOption.estimated_min_days}-${group.selectedOption.estimated_max_days} hari`
                                  : ''}
                                {group.selectedOption.billable_weight_grams != null
                                  ? ` · Berat ${(group.selectedOption.billable_weight_grams / 1000).toLocaleString('id-ID')} kg`
                                  : ''}
                                {group.selectedOption.distance_km != null
                                  ? ` · Jarak ${group.selectedOption.distance_km} km`
                                  : ''}
                              </p>
                            </div>
                          ) : (
                            <small className="cart-shipping-hint">
                              Pilih kurir di atas agar keterangan dan biaya ongkos kirim toko ini terhitung.
                            </small>
                          )}
                        </>
                      ) : (
                        <p className="cart-shipping-status error">
                          {group.message || 'Tarif pengiriman belum tersedia.'}
                        </p>
                      )}
                    </div>
                  ))}

                  <p className="cart-shipping-disclaimer">
                    Ongkir dihitung otomatis dari berat produk dan jarak alamat toko ke alamat pembeli. Penjual mengirim pesanan secara manual melalui ekspedisi pilihanmu (JNE, JNT, atau TIKI).
                  </p>
                </section>
              )}

              <div className="cart-summary-row">
                <span>Total barang</span>
                <strong>{checkoutCount} barang</strong>
              </div>

              <div className="cart-summary-row">
                <span>Subtotal pesanan</span>
                <strong>{formatPrice(checkoutSubtotal)}</strong>
              </div>

              {!isPropertyCheckout && checkoutProductSubtotal > 0 && (
                <div className="cart-summary-row">
                  <span>Subtotal produk</span>
                  <strong>{formatPrice(checkoutProductSubtotal)}</strong>
                </div>
              )}

              {checkoutServiceFee > 0 && (
                <div className="cart-summary-row">
                  <span>Biaya layanan</span>
                  <strong>{formatPrice(checkoutServiceFee)}</strong>
                </div>
              )}

              {checkoutServiceDpAmount > 0 && (
                <div className="cart-summary-row">
                  <span>DP layanan dibayar sekarang</span>
                  <strong>{formatPrice(checkoutServiceDpAmount)}</strong>
                </div>
              )}

              {remainingServiceAmount > 0 && (
                <div className="cart-summary-row">
                  <span>Sisa pembayaran layanan</span>
                  <strong>{formatPrice(remainingServiceAmount)}</strong>
                </div>
              )}

              {shippingNeedsCalculation && (
                <>
                  <div className="cart-summary-row">
                    <span>
                      Ongkos kirim
                      {selectedShippingGroups.some((group) => group.selectedOption)
                        ? ` (${selectedShippingGroups
                          .filter((group) => group.selectedOption)
                          .map((group) => group.selectedOption.carrier)
                          .join(', ')})`
                        : ''}
                    </span>
                    <strong>
                      {shippingCalculating
                        ? 'Menghitung...'
                        : allShippingGroupsSelected
                          ? formatPrice(selectedShippingTotal)
                          : 'Belum terhitung'}
                    </strong>
                  </div>

                  {!shippingCalculating &&
                    shippingQuote?.requires_shipping !== false &&
                    selectedShippingGroups.length > 0 && (
                    <div className="cart-shipping-breakdown">
                      {selectedShippingGroups.map((group) => (
                        <div className="cart-shipping-breakdown-row" key={group.shop_id}>
                          {group.selectedOption ? (
                            <>
                              <span>
                                <strong>
                                  {group.selectedOption.carrier} {group.selectedOption.service}
                                </strong>
                                {' · '}
                                {group.shop_name}
                                {group.selectedOption.billable_weight_grams != null
                                  ? ` · ${(group.selectedOption.billable_weight_grams / 1000).toLocaleString('id-ID')} kg`
                                  : ''}
                                {group.selectedOption.distance_km != null
                                  ? ` · ${group.selectedOption.distance_km} km`
                                  : ''}
                                {group.selectedOption.estimated_min_days && group.selectedOption.estimated_max_days
                                  ? ` · ${group.selectedOption.estimated_min_days}-${group.selectedOption.estimated_max_days} hari`
                                  : ''}
                              </span>
                              <strong>{formatPrice(group.selectedOption.shipping_fee)}</strong>
                            </>
                          ) : (
                            <>
                              <span>{group.shop_name} · Kurir belum dipilih</span>
                              <strong>Belum terhitung</strong>
                            </>
                          )}
                        </div>
                      ))}
                    </div>
                  )}

                  <div className="cart-summary-row">
                    <span>Pajak</span>
                    <strong>{formatPrice(0)}</strong>
                  </div>
                </>
              )}

              {!isPropertyCheckout && estimatedVoucherDiscount > 0 && selectedVoucherClaim && (
                <div className="cart-summary-row cart-summary-discount">
                  <span>
                    {VOUCHER_CATEGORY_LABELS[selectedVoucherEvaluation.category] || 'Potongan Voucher'} ({selectedVoucherClaim.voucher?.code})
                  </span>
                  <strong>-{formatPrice(estimatedVoucherDiscount)}</strong>
                </div>
              )}

              {!isPropertyCheckout && <div className="cart-summary-note">
                <PackageCheck size={18} />
                Ongkir dihitung otomatis dari berat produk dan jarak pengiriman menggunakan kurir manual (JNE, JNT, atau TIKI). Voucher potongan yang dipilih langsung memotong biaya atau harga produk/layanan secara otomatis. Pajak saat ini Rp0 karena tarif pajak belum dikonfigurasi.
              </div>}

              <div className="cart-summary-total">
                <span>Bayar sekarang</span>
                <strong>
                  {isAllCalculated
                    ? formatPrice(checkoutPaymentAmount)
                    : shippingCalculating || isCartPending || addressesLoading || paymentMethodsLoading
                      ? 'Menghitung...'
                      : 'Belum terhitung'}
                </strong>
              </div>

              {!isAllCalculated && checkoutBlockerMessage && (
                <p className="cart-checkout-blocker" role="status">
                  {checkoutBlockerMessage}
                </p>
              )}

              <button
                type="button"
                className="cart-checkout-button"
                onClick={handleCheckout}
                disabled={checkingOut || !isAllCalculated}
              >
                {checkingOut ? 'Memproses...' : 'Lanjut ke pembayaran'} <ArrowRight size={17} />
              </button>

              <p className="cart-secure-note">
                <ShieldCheck size={14} /> Data pesananmu diproses dengan aman.
              </p>
            </aside>
          </div>
        )}
      </div>
    </main>
  )
}

export default CartPage
