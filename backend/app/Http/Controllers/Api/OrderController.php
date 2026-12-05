<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Listing;
use App\Models\ListingVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGatewayConfig;
use App\Models\PaymentWebhookEvent;
use App\Models\PlatformCommission;
use App\Models\PlatformSetting;
use App\Models\PropertySurveyRequest;
use App\Models\Refund;
use App\Models\SellerOrder;
use App\Models\SellerOrderStatusHistory;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStatusHistory;
use App\Models\Shop;
use App\Services\CheckoutPriceCalculator;
use App\Services\CheckoutShippingResolver;
use App\Services\CheckoutVoucherResolver;
use App\Services\ManualShippingRateService;
use App\Services\MidtransService;
use App\Services\SellerWalletService;
use App\Services\ServiceOrderPaymentSettlement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with([
                'sellerOrders.shop:id,name,slug',
                'sellerOrders.reviews' => fn ($reviews) => $reviews
                    ->where('reviewer_user_id', $request->user()->id),
                'sellerOrders.shipments',
                'sellerOrders.items.serviceOrder.milestones',
                'sellerOrders.items.serviceOrder.deliverables',
                'payments.transferProofs',
            ])
            ->latest()
            ->paginate(20);

        $orders->getCollection()->each(
            fn (Order $order) => $this->attachPaymentActionData($order)
        );

        return response()->json($orders);
    }

    public function show(Request $request, int $orderId): JsonResponse
    {
        $order = Order::query()
            ->whereKey($orderId)
            ->where('user_id', $request->user()->id)
            ->with([
                'sellerOrders.shop:id,name,slug',
                'sellerOrders.reviews' => fn ($reviews) => $reviews
                    ->where('reviewer_user_id', $request->user()->id),
                'sellerOrders.items.serviceOrder.milestones',
                'sellerOrders.items.serviceOrder.deliverables',
                'sellerOrders.shipments',
                'payments.transferProofs',
            ])
            ->firstOrFail();

        $this->attachPaymentActionData($order);

        return response()->json(['order' => $order]);
    }

    public function checkout(
        Request $request,
        MidtransService $midtrans,
        CheckoutPriceCalculator $priceCalculator,
        CheckoutShippingResolver $shippingResolver,
        ManualShippingRateService $manualShipping,
        CheckoutVoucherResolver $voucherResolver
    ): JsonResponse {
        $validated = $request->validate([
            'address_id' => ['nullable', 'required_unless:checkout_type,property_booking_fee,property_purchase', 'integer'],
            'listing_id' => ['nullable', 'integer'],
            'variant_id' => ['nullable', 'integer', 'exists:listing_variants,id'],
            'quantity' => ['required_with:listing_id', 'integer', 'min:1', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['sometimes', 'required', 'in:manual,manual_transfer,midtrans,cod'],
            'shipping_rate_ids' => ['sometimes', 'array'],
            'shipping_rate_ids.*' => ['required', 'integer', 'min:1'],
            'shipping_carriers' => ['sometimes', 'array'],
            'shipping_carriers.*' => ['required', 'string', 'in:jne,jnt,tiki,JNE,JNT,TIKI'],
            'voucher_claim_id' => ['nullable', 'integer', 'min:1'],
            'checkout_type' => ['nullable', 'in:property_booking_fee,property_purchase'],
            'property_survey_request_id' => ['required_with:checkout_type', 'nullable', 'integer', 'exists:property_survey_requests,id'],
        ]);
        $checkoutType = $validated['checkout_type'] ?? null;
        $propertySurveyId = $validated['property_survey_request_id'] ?? null;
        if ($checkoutType !== null && ! empty($validated['voucher_claim_id'])) {
            throw ValidationException::withMessages([
                'voucher_claim_id' => ['Voucher ongkir tidak berlaku untuk transaksi properti.'],
            ]);
        }

        $midtransGateway = PaymentGatewayConfig::query()
            ->where('provider', 'midtrans')
            ->where('is_active', true)
            ->first();
        $midtransCredentials = $midtransGateway?->credentials ?? [];
        $midtransClientKey = $midtransCredentials['client_key'] ?? null;
        $midtransEnabled = $midtransGateway !== null
            && is_string($midtransClientKey)
            && trim($midtransClientKey) !== '';

        $paymentMethod = $validated['payment_method']
            ?? ($midtransEnabled ? 'midtrans' : 'manual_transfer');

        if ($paymentMethod === 'manual') {
            $paymentMethod = 'manual_transfer';
        }

        if ($paymentMethod === 'midtrans' && ! $midtransEnabled) {
            return response()->json([
                'message' => 'Pembayaran Midtrans segera hadir. Saat ini gunakan Transfer Manual.',
            ], 409);
        }

        $address = isset($validated['address_id'])
            ? $request->user()->addresses()->find($validated['address_id'])
            : null;
        if (isset($validated['address_id']) && ! $address) {
            throw ValidationException::withMessages([
                'address_id' => ['Alamat pengiriman tidak ditemukan.'],
            ]);
        }

        $directListingId = $validated['listing_id'] ?? null;
        if ($directListingId) {
            $listing = Listing::query()
                ->whereKey($directListingId)
                ->where('status', 'active')
                ->with(['shop', 'category', 'productDetail', 'serviceDetail', 'variants'])
                ->first();

            if (! $listing || ! $listing->shop?->isAvailable()) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Listing tidak tersedia.'],
                ]);
            }

            if ((int) $listing->shop->user_id === (int) $request->user()->id) {
                throw ValidationException::withMessages([
                    'listing_id' => ['Kamu tidak dapat checkout listing dari tokomu sendiri.'],
                ]);
            }
            if ($listing->category?->slug === 'assets' && $checkoutType === null) {
                throw ValidationException::withMessages([
                    'checkout_type' => ['Listing properti harus melalui proses survey dan booking fee.'],
                ]);
            }

            if ($listing->type === 'service' && (int) $validated['quantity'] !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah layanan harus satu.'],
                ]);
            }

            $variant = isset($validated['variant_id'])
                ? $listing->variants->firstWhere('id', $validated['variant_id'])
                : null;
            if ($listing->variants->isNotEmpty() && ! $variant) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Pilih ukuran atau warna sebelum checkout.'],
                ]);
            }
            if (isset($validated['variant_id']) && ! $variant) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Varian tidak sesuai dengan listing.'],
                ]);
            }

            $directItem = new CartItem([
                'listing_id' => $listing->id,
                'variant_id' => $variant?->id,
                'variant_key' => $variant ? 'variant-'.$variant->id : 'default',
                'quantity' => $validated['quantity'],
            ]);
            $directItem->setRelation('listing', $listing);
            $directItem->setRelation('variant', $variant);
            $items = collect([$directItem]);
            $cart = null;
            $cartItemIds = collect();
        } else {
            $cart = $request->user()->cart()->with([
                'items.listing.shop',
                'items.listing.category',
                'items.listing.productDetail',
                'items.listing.serviceDetail',
                'items.listing.variants',
                'items.variant',
            ])->first();

            $cartItems = $cart?->items ?? collect();
            $items = $cartItems
                ->filter(fn ($item) => $item->listing
                    && $item->listing->status === 'active'
                    && $item->listing->shop?->isAvailable())
                ->values();

            if ($items->count() !== $cartItems->count()) {
                throw ValidationException::withMessages([
                    'cart' => ['Keranjang berisi produk dari toko yang tidak tersedia.'],
                ]);
            }

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Keranjang kosong atau produk sudah tidak tersedia.'],
                ]);
            }

            $cartItemIds = $items->pluck('id');
        }

        if ($checkoutType === null && $items->contains(
            fn ($item) => $item->listing?->category?->slug === 'assets'
        )) {
            throw ValidationException::withMessages([
                'cart' => ['Listing properti harus melalui proses survey dan booking fee.'],
            ]);
        }

        if ($checkoutType !== null) {
            if (! $directListingId || ! $propertySurveyId || $items->count() !== 1) {
                throw ValidationException::withMessages([
                    'checkout_type' => ['Booking properti harus menggunakan checkout langsung dari listing.'],
                ]);
            }

            $propertySurvey = PropertySurveyRequest::query()
                ->whereKey($propertySurveyId)
                ->where('buyer_user_id', $request->user()->id)
                ->where('listing_id', $directListingId)
                ->with('bookingOrder')
                ->first();

            if (
                ! $propertySurvey
                || $items->first()->listing->category?->slug !== 'assets'
                || $items->first()->listing->type !== 'product'
                || (int) $items->first()->quantity !== 1
            ) {
                throw ValidationException::withMessages([
                    'property_survey_request_id' => ['Survey tidak sesuai dengan listing properti ini.'],
                ]);
            }

            if ($checkoutType === 'property_booking_fee') {
                abort_unless(
                    $propertySurvey->status === 'survey_completed'
                        && $propertySurvey->booking_order_id === null
                        && (float) $propertySurvey->booking_fee_amount > 0
                        && (float) $propertySurvey->booking_fee_amount < (float) $items->first()->listing->price,
                    409,
                    'Seller belum menetapkan booking fee setelah survey.'
                );
                $items->first()->listing->setAttribute('price', $propertySurvey->booking_fee_amount);
            } else {
                abort_unless(
                    $propertySurvey->status === 'booked'
                        && $propertySurvey->bookingOrder?->payment_status === 'paid'
                        && $propertySurvey->final_order_id === null,
                    409,
                    'Booking fee harus dibayar dan reservasi masih aktif sebelum melanjutkan pembelian.'
                );
                $remaining = (int) round(
                    (float) $items->first()->listing->price - (float) $propertySurvey->booking_fee_amount,
                    0,
                    PHP_ROUND_HALF_UP
                );
                abort_if($remaining < 1, 422, 'Tidak ada sisa harga yang perlu dibayar seller.');
                $items->first()->listing->setAttribute('price', $remaining);
            }
        } elseif ($items->contains(
            fn ($item) => $item->listing->category?->slug === 'assets'
        )) {
            throw ValidationException::withMessages([
                'checkout_type' => ['Listing rumah atau tanah harus melalui proses survey dan booking fee.'],
            ]);
        }

        foreach ($items as $item) {
            if ($item->listing->type === 'service' && (int) $item->quantity !== 1) {
                throw ValidationException::withMessages([
                    'quantity' => ['Jumlah layanan harus satu.'],
                ]);
            }

            if ($item->listing->type === 'product') {
                $detail = $item->listing->productDetail;
                $hasVariants = $item->listing->variants->isNotEmpty();
                if ($hasVariants && ! $item->variant) {
                    throw ValidationException::withMessages([
                        'cart' => ['Pilih ukuran atau warna untuk "'.$item->listing->title.'".'],
                    ]);
                }
                $availableStock = $item->variant?->stock ?? $detail?->stock;
                if (! $detail || $availableStock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => ['Stok varian produk "'.$item->listing->title.'" tidak mencukupi.'],
                    ]);
                }
            } elseif (
                $item->listing->type === 'service'
                && (
                    $item->listing->serviceDetail?->dp_percentage === null
                    || (float) $item->listing->serviceDetail->dp_percentage < 30
                    || (float) $item->listing->serviceDetail->dp_percentage > 70
                )
            ) {
                throw ValidationException::withMessages([
                    'cart' => [
                        'Seller harus mengatur DP layanan antara 30% dan 70% sebelum layanan dapat dipesan.',
                    ],
                ]);
            }

            if ($item->listing->type === 'service') {
                $servicePrice = (int) round(
                    (float) $item->listing->price * $item->quantity,
                    0,
                    PHP_ROUND_HALF_UP
                );
                $dpAmount = (int) round(
                    $servicePrice * (float) $item->listing->serviceDetail->dp_percentage / 100,
                    0,
                    PHP_ROUND_HALF_UP
                );
                if ($servicePrice <= 1 || $dpAmount < 1 || $dpAmount >= $servicePrice) {
                    throw ValidationException::withMessages([
                        'cart' => ['Harga layanan harus cukup untuk membagi DP dan pelunasan menjadi nominal positif.'],
                    ]);
                }
            }
        }

        if ($paymentMethod === 'cod' && ($checkoutType === 'property_booking_fee' || $items->contains(
            fn ($item) => $item->listing->type !== 'product'
                || $item->listing->category?->slug === 'assets'
        ))) {
            throw ValidationException::withMessages([
                'payment_method' => ['COD hanya tersedia untuk pesanan barang fisik.'],
            ]);
        }

        if ($paymentMethod === 'manual_transfer') {
            $manualSetting = PlatformSetting::query()
                ->where('setting_key', 'manual_transfer_account')
                ->first();
            $manualAccount = $manualSetting?->setting_value ?? [];

            if (
                ! is_array($manualAccount)
                || empty($manualAccount['bank_name'])
                || empty($manualAccount['account_number'])
                || empty($manualAccount['account_holder'])
            ) {
                return response()->json([
                    'message' => 'Rekening transfer manual SiTOKO belum dikonfigurasi oleh admin.',
                ], 503);
            }
        } elseif ($paymentMethod === 'midtrans') {
            try {
                $gateway = $midtrans->gateway();
                $credentials = $gateway->credentials ?? [];
                $serverKey = $credentials['server_key'] ?? null;
                $clientKey = $credentials['client_key'] ?? null;
            } catch (\RuntimeException $exception) {
                return response()->json(['message' => $exception->getMessage()], 503);
            }

            if (! is_string($serverKey) || trim($serverKey) === '') {
                return response()->json(['message' => 'Server Key Midtrans belum dikonfigurasi.'], 503);
            }
            if (! is_string($clientKey) || trim($clientKey) === '') {
                return response()->json(['message' => 'Client Key Midtrans belum dikonfigurasi untuk pembayaran di halaman SiTOKO.'], 503);
            }
        }

        $checkoutResult = DB::transaction(function () use (
            $request,
            $validated,
            $address,
            $items,
            $paymentMethod,
            $priceCalculator,
            $shippingResolver,
            $manualShipping,
            $voucherResolver,
            $checkoutType,
            $propertySurveyId
        ) {
            if ($checkoutType !== null) {
                $survey = PropertySurveyRequest::query()
                    ->whereKey($propertySurveyId)
                    ->where('buyer_user_id', $request->user()->id)
                    ->where('listing_id', $items->first()->listing_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $listing = Listing::query()
                    ->with(['shop', 'category', 'productDetail', 'variants'])
                    ->lockForUpdate()
                    ->findOrFail($items->first()->listing_id);

                abort_unless(
                    $listing->type === 'product'
                        && $listing->category?->slug === 'assets'
                        && $listing->status === 'active',
                    409,
                    'Listing properti tidak lagi tersedia.'
                );
                abort_if(
                    PropertySurveyRequest::query()
                        ->where('listing_id', $listing->id)
                        ->whereIn('status', ['booking_payment_pending', 'booked', 'final_payment_pending', 'external_payment_reported'])
                        ->where('id', '!=', $survey->id)
                        ->exists(),
                    409,
                    'Listing ini sedang dibooking pembeli lain.'
                );

                if ($checkoutType === 'property_booking_fee') {
                    abort_unless(
                        $survey->status === 'survey_completed'
                            && $survey->booking_order_id === null
                            && (float) $survey->booking_fee_amount > 0
                            && (float) $survey->booking_fee_amount < (float) $listing->price,
                        409,
                        'Seller belum menetapkan booking fee setelah survey.'
                    );
                    $listing->setAttribute('price', $survey->booking_fee_amount);
                } else {
                    $bookingOrder = $survey->bookingOrder()->lockForUpdate()->first();
                    abort_unless(
                        $survey->status === 'booked'
                            && $bookingOrder?->payment_status === 'paid'
                            && $survey->final_order_id === null,
                        409,
                        'Booking fee harus dibayar dan reservasi masih aktif sebelum melanjutkan pembelian.'
                    );
                    $remaining = (int) round(
                        (float) $listing->price - (float) $survey->booking_fee_amount,
                        0,
                        PHP_ROUND_HALF_UP
                    );
                    abort_if($remaining < 1, 422, 'Tidak ada sisa harga yang perlu dibayar seller.');
                    $listing->setAttribute('price', $remaining);
                }

                $items->first()->setRelation('listing', $listing);
            }

            $shops = Shop::query()
                ->whereIn('id', $items->pluck('listing.shop_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($items as $item) {
                $shop = $shops->get($item->listing->shop_id);
                if (! $shop?->isAvailable()) {
                    throw ValidationException::withMessages([
                        'cart' => ['Keranjang berisi produk dari toko yang tidak tersedia.'],
                    ]);
                }

                if ($item->listing->type === 'product') {
                    if ($item->variant) {
                        $lockedVariant = ListingVariant::query()
                            ->where('listing_id', $item->listing_id)
                            ->lockForUpdate()
                            ->find($item->variant_id);
                        if (! $lockedVariant || $lockedVariant->stock < $item->quantity) {
                            throw ValidationException::withMessages([
                                'cart' => ['Stok varian produk "'.$item->listing->title.'" tidak mencukupi.'],
                            ]);
                        }
                    } else {
                        $lockedDetail = $item->listing->productDetail()
                            ->lockForUpdate()
                            ->first();
                        if (! $lockedDetail || $lockedDetail->stock < $item->quantity) {
                            throw ValidationException::withMessages([
                                'cart' => ['Stok "'.$item->listing->title.'" tidak mencukupi.'],
                            ]);
                        }
                    }
                }
            }

            if ($checkoutType !== null) {
                $shippingBreakdown = ['shipping_total' => 0, 'by_shop' => []];
            } elseif (! empty($validated['shipping_rate_ids'])) {
                $shippingBreakdown = $shippingResolver->resolve(
                    $items,
                    $address,
                    $validated['shipping_rate_ids'],
                    $shops
                );
            } else {
                $shippingBreakdown = $manualShipping->resolveCheckout(
                    $items,
                    $address,
                    $validated['shipping_carriers'] ?? [],
                    $shops
                );
            }

            $voucherReservation = null;

            if (! empty($validated['voucher_claim_id'])) {
                $voucherReservation = $voucherResolver->resolve(
                    (int) $validated['voucher_claim_id'],
                    (int) $request->user()->id,
                    (int) $shippingBreakdown['shipping_total'],
                    [
                        'items' => $items,
                        'shipping_by_shop' => $shippingBreakdown['by_shop'] ?? [],
                        'checkout_type' => $checkoutType,
                    ]
                );
            }

            $discountTotal = (int) ($voucherReservation['discount_amount'] ?? 0);
            $allowOrderDiscount = ($voucherReservation['category'] ?? 'shipping') !== 'shipping';

            $priceBreakdown = $priceCalculator->calculate(
                $items,
                (int) $shippingBreakdown['shipping_total'],
                0,
                $discountTotal,
                $allowOrderDiscount
            );
            if ($checkoutType === 'property_booking_fee') {
                $priceBreakdown['service_fee_rate'] = 0;
                $priceBreakdown['service_fee_total'] = 0;
                $priceBreakdown['grand_total'] = $priceBreakdown['subtotal']
                    + $priceBreakdown['shipping_total']
                    - $discountTotal;
                $priceBreakdown['payment_amount'] = $priceBreakdown['grand_total'];
            }

            $paymentAmount = (int) $priceBreakdown['payment_amount'];

            if ($paymentAmount < 1) {
                throw ValidationException::withMessages([
                    'cart' => ['Total pembayaran awal harus lebih dari Rp1. Atur persentase uang muka layanan.'],
                ]);
            }

            $orderNumber = 'ORD-'.strtoupper(Str::random(10));

            $order = $request->user()->orders()->create([
                'order_number' => $orderNumber,
                'shipping_address_id' => $address?->id,
                'recipient_name' => $address?->recipient_name,
                'recipient_phone' => $address?->phone,
                'shipping_address' => $address ? collect([
                    $address->address_line,
                    $address->subdistrict,
                    $address->district,
                    $address->city,
                    $address->province,
                    $address->postal_code,
                ])->filter()->implode(', ') : null,
                'subtotal' => $priceBreakdown['subtotal'],
                'shipping_total' => $priceBreakdown['shipping_total'],
                'discount_total' => $priceBreakdown['discount_total'],
                'voucher_code' => $voucherReservation['code'] ?? null,
                'voucher_discount_total' => $discountTotal,
                'service_fee_total' => $priceBreakdown['service_fee_total'],
                'service_fee_rate' => $priceBreakdown['service_fee_rate'],
                'tax_total' => $priceBreakdown['tax_total'],
                'tax_rate' => 0,
                'grand_total' => $priceBreakdown['grand_total'],
                'payment_status' => 'pending',
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
                'order_type' => $checkoutType ?? 'standard',
                'property_survey_request_id' => $checkoutType !== null ? $propertySurveyId : null,
            ]);

            if ($voucherReservation !== null) {
                $voucherResolver->reserve($voucherReservation, $order);
            }

            $grouped = $items->groupBy(fn ($item) => $item->listing->shop_id);

            foreach ($grouped as $shopId => $shopItems) {
                $listing = $shopItems->first()->listing;
                $shopSubtotal = $shopItems->sum(fn ($item) => (int) round(
                    (float) $item->listing->price * $item->quantity,
                    0,
                    PHP_ROUND_HALF_UP
                ));
                $sellerShipping = $shippingBreakdown['by_shop'][(int) $shopId] ?? null;
                $shopVoucherDiscount = ((int) ($voucherReservation['shop_id'] ?? 0) === (int) $shopId)
                    ? $discountTotal
                    : 0;

                $sellerOrder = SellerOrder::create([
                    'order_id' => $order->id,
                    'shop_id' => $shopId,
                    'seller_user_id' => $listing->shop->user_id,
                    'seller_order_number' => 'SO-'.strtoupper(Str::random(10)),
                    'shop_name' => $listing->shop->name,
                    'subtotal' => $shopSubtotal,
                    'shipping_fee' => $sellerShipping['shipping_fee'] ?? 0,
                    'shipping_details' => $sellerShipping['shipping_details'] ?? null,
                    'discount_amount' => $shopVoucherDiscount,
                    'total_amount' => $shopSubtotal,
                    'status' => 'pending',
                ]);

                SellerOrderStatusHistory::create([
                    'seller_order_id' => $sellerOrder->id,
                    'old_status' => null,
                    'new_status' => 'pending',
                    'note' => 'Pesanan baru diterima.',
                ]);

                foreach ($shopItems as $item) {
                    $orderItem = $sellerOrder->items()->create([
                        'listing_id' => $item->listing_id,
                        'listing_type' => $item->listing->type,
                        'listing_title' => $item->listing->title,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->listing->price,
                        'subtotal' => (int) round(
                            (float) $item->listing->price * $item->quantity,
                            0,
                            PHP_ROUND_HALF_UP
                        ),
                        'attributes' => $item->variant
                            ? ['variant_id' => $item->variant->id] + $item->variant->attributes
                            : [],
                    ]);

                    if ($item->listing->type === 'service') {
                        $serviceSubtotal = (int) round((float) $orderItem->subtotal);
                        $dpPercentage = (float) $item->listing->serviceDetail->dp_percentage;
                        $dpAmount = (int) round(
                            $serviceSubtotal * $dpPercentage / 100,
                            0,
                            PHP_ROUND_HALF_UP
                        );
                        $serviceOrder = ServiceOrder::query()->create([
                            'order_item_id' => $orderItem->id,
                            'seller_user_id' => $sellerOrder->seller_user_id,
                            'buyer_user_id' => $request->user()->id,
                            'agreed_price' => $serviceSubtotal,
                            'dp_percentage' => $dpPercentage,
                            'dp_amount' => $dpAmount,
                            'remaining_amount' => $serviceSubtotal - $dpAmount,
                            'free_revision_limit' => $item->listing->serviceDetail->free_revision_limit,
                            'agreed_scope' => $item->listing->description,
                            'status' => 'awaiting_dp',
                        ]);
                        $serviceOrder->milestones()->createMany([
                            [
                                'milestone_type' => 'dp',
                                'amount' => $dpAmount,
                                'payment_status' => 'pending',
                            ],
                            [
                                'milestone_type' => 'final',
                                'amount' => $serviceSubtotal - $dpAmount,
                                'payment_status' => 'pending',
                            ],
                        ]);
                        ServiceOrderStatusHistory::query()->create([
                            'service_order_id' => $serviceOrder->id,
                            'actor_user_id' => $request->user()->id,
                            'old_status' => null,
                            'new_status' => 'awaiting_dp',
                            'note' => 'Pesanan layanan dibuat dan menunggu pembayaran DP.',
                        ]);
                    }

                    if ($item->listing->type === 'product' && $checkoutType !== 'property_booking_fee') {
                        if ($item->variant) {
                            $item->variant->decrement('stock', $item->quantity);
                        }
                        $item->listing->productDetail->decrement('stock', $item->quantity);
                    }
                }

                PlatformCommission::create([
                    'seller_order_id' => $sellerOrder->id,
                    'commission_rate' => 0,
                    'commission_base' => $shopSubtotal,
                    'commission_amount' => 0,
                    'status' => 'pending',
                    'calculated_at' => now(),
                ]);
            }

            if ($checkoutType === 'property_booking_fee') {
                $survey->update([
                    'status' => 'booking_payment_pending',
                    'booking_order_id' => $order->id,
                ]);
            } elseif ($checkoutType === 'property_purchase') {
                $survey->update([
                    'status' => 'final_payment_pending',
                    'final_order_id' => $order->id,
                ]);
            }

            $order->payments()->create([
                'payment_number' => 'PAY-'.strtoupper(Str::random(10)),
                'provider' => match ($paymentMethod) {
                    'manual_transfer' => 'manual_transfer',
                    'cod' => 'cod',
                    default => 'midtrans',
                },
                'provider_reference' => $orderNumber,
                'amount' => $paymentAmount,
                'currency' => 'IDR',
                'payment_method' => match ($paymentMethod) {
                    'manual_transfer' => 'bank_transfer',
                    'cod' => 'cash_on_delivery',
                    default => 'snap',
                },
                'status' => 'pending',
                'expired_at' => $paymentMethod === 'cod' ? null : now()->addDay(),
                'provider_response' => [],
            ]);

            return [
                'order' => $order,
                'payment_amount' => $paymentAmount,
            ];
        }, 3);

        $order = $checkoutResult['order'];
        $paymentAmount = $checkoutResult['payment_amount'];

        if (in_array($paymentMethod, ['manual_transfer', 'cod'], true)) {
            if ($cart) {
                $cart->items()->whereIn('id', $cartItemIds)->delete();
            }

            return response()->json([
                'message' => $paymentMethod === 'cod'
                    ? 'Pesanan COD berhasil dibuat. Pembayaran dilakukan saat barang diterima.'
                    : 'Pesanan berhasil dibuat. Lanjutkan pembayaran melalui Transfer Manual SiTOKO.',
                'order' => $order->load([
                    'sellerOrders.items',
                    'payments.transferProofs',
                ]),
                'payment_method' => $paymentMethod,
                'payment_page_url' => '/payment/'.$order->id,
            ], 201);
        }

        $customerName = trim((string) $request->user()->name);
        $profilePhone = $request->user()->profile?->phone;
        $payload = [
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => $paymentAmount,
            ],
            'customer_details' => [
                'first_name' => $customerName !== '' ? $customerName : 'Pembeli',
                'email' => $request->user()->email,
            ],
        ];
        if ($profilePhone) {
            $payload['customer_details']['phone'] = $profilePhone;
        }

        try {
            $providerResponse = $midtrans->createSnapTransaction(
                $credentials,
                $gateway->environment,
                $payload
            );
        } catch (ConnectionException) {
            $order->payments()->firstOrFail()->update(['status' => 'provider_unknown']);

            return response()->json([
                'message' => 'Status pembuatan pembayaran belum dapat dipastikan. Periksa riwayat pesanan sebelum mencoba lagi.',
                'order_number' => $order->order_number,
            ], 502);
        }

        $redirectUrl = $providerResponse->json('redirect_url');
        $redirectHost = is_string($redirectUrl) ? parse_url($redirectUrl, PHP_URL_HOST) : null;
        $expectedHost = $gateway->environment === 'production'
            ? 'app.midtrans.com'
            : 'app.sandbox.midtrans.com';
        $redirectPath = is_string($redirectUrl)
            ? parse_url($redirectUrl, PHP_URL_PATH)
            : null;
        $redirectPathIsSnap = is_string($redirectPath)
            && str_starts_with($redirectPath, '/snap/')
            && strlen($redirectPath) > strlen('/snap/');

        $responseToken = $providerResponse->json('token');
        if (
            $providerResponse->successful()
            && is_string($responseToken)
            && trim($responseToken) !== ''
            && is_string($clientKey)
            && trim($clientKey) !== ''
        ) {
            $order->payments()->firstOrFail()->update([
                'provider_response' => [
                    'snap_token' => $responseToken,
                    'client_key' => $clientKey,
                    'environment' => $gateway->environment,
                ],
            ]);
            if ($cart) {
                $cart->items()->whereIn('id', $cartItemIds)->delete();
            }

            return response()->json([
                'message' => 'Pesanan berhasil dibuat. Selesaikan pembayaran melalui Midtrans.',
                'order' => $order->load(['sellerOrders.items', 'payments']),
                'payment_page_url' => '/payment/'.$order->id,
            ], 201);
        }

        $providerStatus = $providerResponse->status();
        $diagnostics = [
            'order_number' => $order->order_number,
            'http_status' => $providerStatus,
            'midtrans_status_code' => $providerResponse->json('status_code'),
            'token_present' => is_string($responseToken) && $responseToken !== '',
            'redirect_url_present' => is_string($redirectUrl) && $redirectUrl !== '',
            'redirect_host' => $redirectHost,
            'expected_redirect_host' => $expectedHost,
            'redirect_path_valid' => $redirectPathIsSnap,
        ];

        if ($providerStatus >= 500) {
            Log::warning('Midtrans SNAP payment response is uncertain.', $diagnostics + [
                'reason' => 'provider_http_error',
            ]);
            $order->payments()->firstOrFail()->update(['status' => 'provider_unknown']);

            return response()->json([
                'message' => 'Midtrans belum mengonfirmasi status pembayaran. Periksa riwayat pesanan sebelum mencoba lagi.',
                'order_number' => $order->order_number,
            ], 502);
        }

        if ($providerResponse->successful()) {
            Log::warning('Midtrans SNAP response did not contain a valid payment URL.', $diagnostics + [
                'reason' => 'invalid_snap_response',
            ]);
            $order->payments()->firstOrFail()->update(['status' => 'provider_unknown']);

            return response()->json([
                'message' => 'Midtrans merespons tetapi SiTOKO - Serba Ada tidak menerima link pembayaran yang valid. Periksa riwayat pesanan sebelum mencoba lagi.',
                'order_number' => $order->order_number,
            ], 502);
        }

        $httpStatus = $providerResponse->status();
        $errorMessages = $providerResponse->json('error_messages', []);
        Log::warning('Midtrans SNAP payment request was rejected.', [
            'order_number' => $order->order_number,
            'http_status' => $httpStatus,
            'midtrans_status_code' => $providerResponse->json('status_code'),
            'error_message_count' => is_array($errorMessages) ? count($errorMessages) : 0,
        ]);

        $this->cancelUnpaidOrder($order, $voucherResolver);

        $message = match ($httpStatus) {
            401, 403 => 'Midtrans menolak Server Key. Pastikan key aktif dan cocok dengan lingkungan Sandbox yang dipilih.',
            400 => 'Midtrans menolak detail transaksi. Periksa kembali data transaksi dan dashboard Midtrans.',
            default => "Midtrans menolak pembuatan pembayaran (HTTP {$httpStatus}). Periksa konfigurasi dan dashboard Midtrans.",
        };

        return response()->json([
            'message' => $message,
        ], 502);
    }

    public function cancel(
        Request $request,
        CheckoutVoucherResolver $voucherResolver,
        int $orderId
    ): JsonResponse {
        $userId = $request->user()->id;
        abort_unless(
            Order::query()->whereKey($orderId)->where('user_id', $userId)->exists(),
            404
        );

        $cancelled = DB::transaction(function () use ($orderId, $userId, $voucherResolver): bool {
            $payment = Payment::query()
                ->where('order_id', $orderId)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $order = Order::query()
                ->whereKey($orderId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $order->status !== 'pending'
                || $order->payment_status !== 'pending'
                || $payment?->status !== 'pending'
                || $order->sellerOrders()->where('status', '!=', 'pending')->exists()
                || $order->sellerOrders()->whereHas('shipments')->exists()
            ) {
                return false;
            }

            $this->cancelLockedOrder($order, $voucherResolver);

            return true;
        });

        if (! $cancelled) {
            return response()->json([
                'message' => 'Pesanan tidak dapat dibatalkan karena sudah diproses, dikirim, atau status pembayaran berubah.',
            ], 409);
        }

        return response()->json(['message' => 'Pesanan berhasil dibatalkan.']);
    }

    public function confirmBuyerReceipt(
        Request $request,
        int $orderId,
        int $sellerOrderId
    ): JsonResponse {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = (int) $request->user()->id;

        $order = DB::transaction(function () use ($orderId, $sellerOrderId, $userId, $validated) {
            $order = Order::query()
                ->whereKey($orderId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $sellerOrder = SellerOrder::query()
                ->whereKey($sellerOrderId)
                ->where('order_id', $order->id)
                ->with(['items.serviceOrder', 'shipments'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status === 'cancelled' || $sellerOrder->status === 'cancelled') {
                abort(409, 'Pesanan yang dibatalkan tidak dapat dikonfirmasi.');
            }

            if ($sellerOrder->buyer_received_at !== null) {
                abort(409, 'Pesanan sudah dikonfirmasi diterima oleh pembeli.');
            }

            $hasProductItems = $sellerOrder->items->contains(fn ($item) => $item->listing_type === 'product');
            $hasServiceItems = $sellerOrder->items->contains(fn ($item) => $item->listing_type === 'service');
            $isPropertyPurchase = $order->order_type === 'property_purchase';

            if ($hasProductItems && ! $isPropertyPurchase) {
                if (! in_array($sellerOrder->status, ['shipped', 'completed'], true)) {
                    abort(422, 'Pesanan barang hanya dapat dikonfirmasi diterima setelah resi dikirim oleh toko.');
                }
            } elseif ($hasServiceItems) {
                $serviceReady = $sellerOrder->status === 'completed'
                    || $sellerOrder->items->every(
                        fn ($item) => ! $item->serviceOrder
                            || in_array($item->serviceOrder->status, ['delivered', 'completed'], true)
                    );
                if (! $serviceReady || ! in_array($order->payment_status, ['paid', 'partially_paid'], true)) {
                    abort(422, 'Konfirmasi selesai layanan tersedia setelah hasil layanan diunggah dan pembayaran terkonfirmasi.');
                }
            } elseif (! in_array($sellerOrder->status, ['shipped', 'completed'], true)) {
                abort(422, 'Pesanan belum dapat dikonfirmasi selesai.');
            }

            $sellerOrder->forceFill([
                'buyer_received_at' => now(),
                'buyer_received_note' => isset($validated['note']) && trim((string) $validated['note']) !== ''
                    ? trim((string) $validated['note'])
                    : null,
            ])->save();

            $sellerOrder->shipments()
                ->where('status', '!=', 'delivered')
                ->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                ]);

            SellerOrderStatusHistory::create([
                'seller_order_id' => $sellerOrder->id,
                'old_status' => $sellerOrder->status,
                'new_status' => $sellerOrder->status,
                'note' => 'Pembeli mengonfirmasi pesanan telah diterima. Menunggu ACC penyelesaian oleh penjual.',
            ]);

            return $order->fresh([
                'sellerOrders.shop:id,name,slug',
                'sellerOrders.reviews' => fn ($reviews) => $reviews->where('reviewer_user_id', $userId),
                'sellerOrders.shipments',
                'sellerOrders.items.serviceOrder.milestones',
                'sellerOrders.items.serviceOrder.deliverables',
                'payments.transferProofs',
            ]);
        });

        $this->attachPaymentActionData($order);

        return response()->json([
            'message' => 'Terima kasih! Konfirmasi pesanan diterima tercatat dan menunggu ACC penjual agar saldo dapat dicairkan.',
            'order' => $order,
        ]);
    }

    private function attachPaymentActionData(Order $order): void
    {
        $payment = $order->payments
            ->where('status', 'pending')
            ->sortByDesc('id')
            ->first();
        $providerResponse = $payment?->provider_response;
        $snapToken = is_array($providerResponse)
            ? ($providerResponse['snap_token'] ?? null)
            : null;
        $clientKey = is_array($providerResponse)
            ? ($providerResponse['client_key'] ?? null)
            : null;
        $hasProgressedSellerOrder = $order->sellerOrders->contains(
            fn (SellerOrder $sellerOrder) => $sellerOrder->status !== 'pending'
                || $sellerOrder->shipments->isNotEmpty()
        );
        $canCancel = $order->status === 'pending'
            && $order->payment_status === 'pending'
            && $payment?->status === 'pending'
            && ! $hasProgressedSellerOrder;
        $canContinuePayment = $payment?->status === 'pending'
            && $payment->expired_at?->isFuture()
            && $payment->provider === 'midtrans'
            && is_string($snapToken)
            && $snapToken !== ''
            && is_string($clientKey)
            && $clientKey !== '';

        $order->setAttribute('can_cancel', $canCancel);
        $order->setAttribute('payment_token', $canContinuePayment ? $snapToken : null);
        $order->setAttribute('payment_client_key', $canContinuePayment ? $clientKey : null);
        $order->setAttribute(
            'payment_environment',
            $canContinuePayment && ($providerResponse['environment'] ?? null) === 'production'
                ? 'production'
                : 'sandbox'
        );
        $order->setAttribute('payment_expires_at', $payment?->expired_at);
    }

    private function cancelUnpaidOrder(
        Order $order,
        CheckoutVoucherResolver $voucherResolver
    ): void {
        DB::transaction(function () use ($order, $voucherResolver) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->cancelLockedOrder($lockedOrder, $voucherResolver);
        });
    }

    private function cancelLockedOrder(
        Order $order,
        CheckoutVoucherResolver $voucherResolver
    ): void {
        if ($order->payment_status === 'paid' || $order->status === 'cancelled') {
            return;
        }

        $order->load('sellerOrders.items.listing.productDetail');
        foreach ($order->sellerOrders as $sellerOrder) {
            if ($order->order_type !== 'property_booking_fee') {
                foreach ($sellerOrder->items as $item) {
                    if ($item->listing?->type === 'product' && $item->listing->productDetail) {
                        $variantId = $item->attributes['variant_id'] ?? null;
                        if ($variantId) {
                            $variant = ListingVariant::query()
                                ->where('listing_id', $item->listing_id)
                                ->lockForUpdate()
                                ->find($variantId);
                            $variant?->increment('stock', $item->quantity);
                        }
                        $item->listing->productDetail()->increment('stock', $item->quantity);
                    }
                }
            }
            $sellerOrder->update(['status' => 'cancelled']);
        }

        if ($order->order_type === 'property_booking_fee') {
            PropertySurveyRequest::query()
                ->whereKey($order->property_survey_request_id)
                ->where('status', 'booking_payment_pending')
                ->update([
                    'status' => 'survey_completed',
                    'booking_order_id' => null,
                ]);
        } elseif ($order->order_type === 'property_purchase') {
            PropertySurveyRequest::query()
                ->whereKey($order->property_survey_request_id)
                ->where('status', 'final_payment_pending')
                ->update([
                    'status' => 'booked',
                    'final_order_id' => null,
                ]);
        }

        $order->payments()->update(['status' => 'failed']);
        $order->update([
            'status' => 'cancelled',
            'payment_status' => 'failed',
        ]);

        $voucherResolver->releaseForOrder((int) $order->id);
    }

    public function midtransNotification(
        Request $request,
        MidtransService $midtrans,
        SellerWalletService $wallets,
        CheckoutVoucherResolver $voucherResolver,
        ServiceOrderPaymentSettlement $paymentSettlement
    ): JsonResponse {
        $payload = $request->all();
        if (! $midtrans->notificationSignatureIsValid($payload)) {
            return response()->json(['message' => 'Signature not valid.'], 403);
        }

        $orderNumber = $payload['order_id'] ?? null;
        $payment = is_string($orderNumber)
            ? Payment::query()
                ->where('provider', 'midtrans')
                ->where(fn ($query) => $query
                    ->where('provider_reference', $orderNumber)
                    ->orWhere('payment_number', $orderNumber)
                    ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_number', $orderNumber)))
                ->first()
            : null;
        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        if (abs((float) ($payload['gross_amount'] ?? 0) - (float) $payment->amount) >= 0.01) {
            return response()->json(['message' => 'Payment amount mismatch.'], 422);
        }

        $transactionId = (string) ($payload['transaction_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $eventId = hash('sha256', implode('|', [
            $orderNumber,
            $transactionId,
            $statusCode,
            $transactionStatus,
            (string) ($payload['gross_amount'] ?? ''),
        ]));

        DB::transaction(function () use (
            $payload,
            $payment,
            $eventId,
            $wallets,
            $voucherResolver,
            $paymentSettlement
        ) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $event = PaymentWebhookEvent::query()->firstOrCreate(
                ['provider' => 'midtrans', 'event_id' => $eventId],
                [
                    'payment_id' => $payment->id,
                    'event_type' => $payload['transaction_status'] ?? null,
                    'signature_verified' => true,
                    'processing_status' => 'received',
                    'payload' => array_intersect_key($payload, array_flip([
                        'order_id', 'transaction_id', 'transaction_status', 'status_code',
                        'gross_amount', 'payment_type', 'fraud_status',
                    ])),
                ]
            );

            if ($event->wasRecentlyCreated) {
                $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
                $transactionStatus = $payload['transaction_status'] ?? '';
                $isPaid = $transactionStatus === 'settlement'
                    || ($transactionStatus === 'capture' && ($payload['fraud_status'] ?? '') === 'accept');

                if ($isPaid && ($payment->status === 'failed' || $order->status === 'cancelled')) {
                    $payment->update([
                        'status' => 'paid',
                        'provider_reference' => (string) ($payload['transaction_id'] ?? $payment->provider_reference),
                        'payment_method' => $payload['payment_type'] ?? $payment->payment_method,
                        'paid_at' => now(),
                    ]);
                    $order->update(['payment_status' => 'paid']);

                    $refundReason = 'Pembayaran terkonfirmasi setelah pesanan dibatalkan; perlu pengembalian manual.';
                    if (! Refund::query()
                        ->where('payment_id', $payment->id)
                        ->where('reason', $refundReason)
                        ->exists()) {
                        Refund::query()->create([
                            'order_id' => $order->id,
                            'payment_id' => $payment->id,
                            'refund_number' => 'RF-'.strtoupper(Str::random(16)),
                            'amount' => $payment->amount,
                            'currency' => $payment->currency,
                            'reason' => $refundReason,
                            'status' => 'pending',
                        ]);
                    }

                    $event->update([
                        'processing_status' => 'manual_review',
                        'processing_error' => $refundReason,
                        'processed_at' => now(),
                    ]);
                } elseif ($isPaid) {
                    $payment->update([
                        'status' => 'paid',
                        'provider_reference' => (string) ($payload['transaction_id'] ?? $payment->provider_reference),
                        'payment_method' => $payload['payment_type'] ?? $payment->payment_method,
                        'paid_at' => now(),
                    ]);
                    $order = $paymentSettlement->settle($payment);
                    if (! $payment->service_milestone_id) {
                        $voucherResolver->markUsedForOrder((int) $order->id);
                    }
                    $order->load('sellerOrders.commission', 'sellerOrders.order');
                    foreach ($order->sellerOrders as $sellerOrder) {
                        $wallets->creditCompletedOrder($sellerOrder);
                    }
                } elseif (in_array($transactionStatus, ['deny', 'cancel', 'expire'], true)
                    && $payment->status !== 'paid') {
                    $payment->update(['status' => 'failed']);
                    if (! $payment->service_milestone_id) {
                        $this->cancelLockedOrder($order, $voucherResolver);
                    }
                }

                $event->update([
                    'processing_status' => 'processed',
                    'processed_at' => now(),
                ]);
            }
        });

        return response()->json(['message' => 'Notification processed.']);
    }

    public function sellerOrders(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        if (! $shop) {
            return response()->json(['message' => 'Toko belum tersedia.', 'data' => []], 404);
        }

        $orders = SellerOrder::query()
            ->where('shop_id', $shop->id)
            ->whereNull('seller_hidden_at')
            ->whereHas('order', fn ($query) => $query->whereNotIn('order_type', [
                'property_booking_fee',
                'property_external_payment',
            ]))
            ->with([
                'order.user:id,name,email',
                'order.payments:id,order_id,provider,status',
                'items.serviceOrder.milestones',
                'items.serviceOrder.deliverables',
                'items',
                'shipments',
                'statusHistories',
            ])
            ->latest()
            ->paginate(20);

        return response()->json($orders);
    }

    public function hideSellerOrder(Request $request, int $sellerOrderId): JsonResponse
    {
        $shop = $request->user()->shop;
        abort_unless($shop?->isAvailable(), 403, 'Toko tidak aktif atau sedang ditangguhkan.');

        DB::transaction(function () use ($sellerOrderId, $shop) {
            $sellerOrder = SellerOrder::query()
                ->whereKey($sellerOrderId)
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                in_array($sellerOrder->status, ['pending', 'cancelled'], true),
                422,
                'Riwayat hanya dapat dihapus untuk pesanan pending atau dibatalkan.'
            );

            $sellerOrder->forceFill(['seller_hidden_at' => now()])->save();
        });

        return response()->json(['message' => 'Riwayat pesanan berhasil dihapus.']);
    }

    public function updateSellerStatus(
        Request $request,
        int $sellerOrderId,
        SellerWalletService $wallets,
        CheckoutVoucherResolver $voucherResolver
    ): JsonResponse {
        $shop = $request->user()->shop;
        if (! $shop?->isAvailable()) {
            abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:processing,shipped,completed,cancelled'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'carrier' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $sellerOrder = DB::transaction(function () use ($sellerOrderId, $shop, $validated, $wallets, $voucherResolver) {
            $lockedShop = Shop::query()->lockForUpdate()->find($shop->id);
            if (! $lockedShop?->isAvailable()) {
                abort(403, 'Toko tidak aktif atau sedang ditangguhkan.');
            }

            $sellerOrder = SellerOrder::query()
                ->whereKey($sellerOrderId)
                ->where('shop_id', $shop->id)
                ->with(['order', 'commission'])
                ->lockForUpdate()
                ->firstOrFail();

            $isCodOrder = $sellerOrder->order?->payments()
                ->where('provider', 'cod')
                ->exists() ?? false;
            if (
                in_array($validated['status'], ['processing', 'shipped', 'completed'], true)
                && ! in_array($sellerOrder->order?->payment_status, ['paid', 'partially_paid'], true)
                && ! $isCodOrder
            ) {
                abort(422, 'Pesanan hanya dapat diproses setelah pembayaran terkonfirmasi.');
            }

            $hasServiceItems = $sellerOrder->items()->where('listing_type', 'service')->exists();
            $hasProductItems = $sellerOrder->items()->where('listing_type', 'product')->exists();
            $isPropertyPurchase = $sellerOrder->order?->order_type === 'property_purchase';
            if ($hasServiceItems && ! $hasProductItems && $validated['status'] === 'shipped') {
                abort(422, 'Pesanan layanan diselesaikan dengan mengunggah file hasil, bukan mengirim barang.');
            }
            if ($hasProductItems && $validated['status'] === 'shipped'
                && (trim((string) ($validated['tracking_number'] ?? '')) === ''
                    || trim((string) ($validated['carrier'] ?? '')) === '')) {
                abort(422, 'Pilih kurir dan masukkan nomor resi sebelum mengirim pesanan.');
            }
            if (
                $hasProductItems
                && $validated['status'] === 'completed'
                && $sellerOrder->status !== 'shipped'
                && ! $isPropertyPurchase
            ) {
                abort(422, 'Pesanan barang hanya dapat diselesaikan setelah nomor resi disimpan dan barang dikirim.');
            }
            if (
                $hasServiceItems
                && ! $hasProductItems
                && $validated['status'] === 'completed'
                && $sellerOrder->serviceOrders()->where('status', '!=', 'completed')->exists()
            ) {
                abort(422, 'Layanan baru dapat diselesaikan setelah customer melunasi pembayaran.');
            }

            if ($sellerOrder->status === 'completed' && $validated['status'] !== 'completed') {
                abort(422, 'Pesanan selesai tidak dapat dibuka kembali melalui perubahan status.');
            }

            $oldStatus = $sellerOrder->status;
            $updatePayload = ['status' => $validated['status']];
            if ($validated['status'] === 'completed' && $sellerOrder->seller_accepted_at === null) {
                $updatePayload['seller_accepted_at'] = now();
            }

            $sellerOrder->update($updatePayload);

            $historyNote = $validated['note'] ?? null;
            if ($historyNote === null && $validated['status'] === 'completed') {
                $historyNote = 'Pesanan diselesaikan dan di-ACC oleh penjual.';
            }

            if ($oldStatus !== $validated['status'] || $historyNote !== null) {
                SellerOrderStatusHistory::create([
                    'seller_order_id' => $sellerOrder->id,
                    'old_status' => $oldStatus,
                    'new_status' => $validated['status'],
                    'note' => $historyNote,
                ]);
            }

            if ($validated['status'] === 'shipped') {
                $shippingDetails = $sellerOrder->shipping_details ?? [];
                $selectedCarrier = $shippingDetails['carrier'] ?? null;
                if (
                    is_string($selectedCarrier)
                    && trim($selectedCarrier) !== ''
                    && strcasecmp(trim($selectedCarrier), trim($validated['carrier'])) !== 0
                ) {
                    abort(422, 'Kurir harus sesuai dengan pilihan pengiriman saat checkout.');
                }
                $sellerOrder->shipments()->create([
                    'carrier' => trim($validated['carrier']),
                    'shipping_service' => $shippingDetails['service'] ?? null,
                    'tracking_number' => trim($validated['tracking_number']),
                    'status' => 'shipped',
                    'shipped_at' => now(),
                ]);
            }

            $order = $sellerOrder->order;
            if ($order) {
                if (in_array($validated['status'], ['processing', 'shipped'], true) && $order->status === 'pending') {
                    $order->update(['status' => 'processing']);
                }

                if ($validated['status'] === 'completed') {
                    $order->update([
                        'status' => $order->sellerOrders()->where('status', '!=', 'completed')->doesntExist()
                            ? 'completed'
                            : 'processing',
                    ]);
                }
            }

            if ($validated['status'] === 'completed') {
                $sellerOrder->shipments()->update(['status' => 'delivered', 'delivered_at' => now()]);
                $codPayment = $order?->payments()->where('provider', 'cod')->first();
                if ($codPayment && $order->sellerOrders()->where('status', '!=', 'completed')->doesntExist()) {
                    $codPayment->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                        'provider_reference' => 'COD-'.$order->order_number,
                    ]);
                    $order->update(['payment_status' => 'paid']);
                    $voucherResolver->markUsedForOrder((int) $order->id);
                    $order->load('sellerOrders.commission', 'sellerOrders.order');
                    foreach ($order->sellerOrders as $completedSellerOrder) {
                        $wallets->creditCompletedOrder($completedSellerOrder);
                    }
                } else {
                    $wallets->creditCompletedOrder($sellerOrder->fresh(['order', 'commission']));
                }

                if ($isPropertyPurchase) {
                    PropertySurveyRequest::query()
                        ->whereKey($sellerOrder->order?->property_survey_request_id)
                        ->update([
                            'status' => 'sold',
                            'sold_at' => now(),
                        ]);
                }
            }

            return $sellerOrder;
        });

        return response()->json([
            'message' => 'Status pesanan berhasil diperbarui.',
            'order' => $sellerOrder->fresh(['items', 'shipments', 'statusHistories']),
        ]);
    }
}
