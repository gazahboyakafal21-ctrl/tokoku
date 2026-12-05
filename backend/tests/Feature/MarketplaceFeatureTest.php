<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\PaymentGatewayConfig;
use App\Models\PlatformCommission;
use App\Models\Review;
use App\Models\SellerOrder;
use App\Models\SellerWallet;
use App\Models\ShippingCarrier;
use App\Models\ShippingRate;
use App\Models\ShippingService;
use App\Models\ShippingZone;
use App\Models\ShippingZonePostcode;
use App\Models\Shop;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketplaceFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function enableMidtrans(): void
    {
        PaymentGatewayConfig::query()->create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'environment' => 'sandbox',
            'is_active' => true,
            'credentials' => [
                'server_key' => 'sandbox-server-key',
                'client_key' => 'sandbox-client-key',
                'iris_creator_key' => 'sandbox-iris-creator',
                'iris_approver_key' => 'sandbox-iris-approver',
            ],
            'payment_methods' => ['snap'],
        ]);
    }

    private function attachReservedVoucher(Order $order, User $buyer): VoucherClaim
    {
        $voucher = Voucher::query()->create([
            'code' => 'TEST'.Str::upper(Str::random(10)),
            'name' => 'Voucher Test 50%',
            'discount_type' => 'shipping_percent',
            'discount_value' => 50,
            'max_discount_amount' => 5000,
            'max_claims' => 100,
            'new_user_only' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        return VoucherClaim::query()->create([
            'voucher_id' => $voucher->id,
            'user_id' => $buyer->id,
            'claimed_at' => now(),
            'used_order_id' => $order->id,
            'shipping_amount' => 20000,
            'discount_amount' => 5000,
        ]);
    }

    private function activeSeller(): array
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $user->profile()->create([
            'phone' => '+628123456789',
            'phone_verified_at' => now(),
        ]);

        $shop = $user->shop()->create([
            'name' => 'Toko Test',
            'slug' => 'toko-test',
            'description' => 'Toko untuk pengujian',
            'status' => 'active',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Test No. 1',
        ]);

        $category = Category::query()->firstOrCreate(
            ['slug' => 'electronics'],
            [
                'name' => 'Elektronik',
                'type' => 'product',
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        return [$user, $shop, $category];
    }

    private function shippingRateFor(Shop $shop): int
    {
        // Pastikan produk dalam fixture memiliki berat yang valid.
        foreach ($shop->listings()->where('type', 'product')->with('productDetail')->get() as $listing) {
            $detail = $listing->productDetail;

            if ($detail && (int) $detail->weight_grams <= 0) {
                $detail->forceFill(['weight_grams' => 1000])->save();
            }
        }

        $zone = ShippingZone::query()->create([
            'code' => 'TEST-'.Str::upper(Str::random(8)),
            'name' => 'Zona Pengiriman Test',
            'is_active' => true,
        ]);

        ShippingZonePostcode::query()->create([
            'shipping_zone_id' => $zone->id,
            'postal_code' => '42111',
        ]);

        $carrier = ShippingCarrier::query()->create([
            'code' => 'test-'.Str::lower(Str::random(8)),
            'name' => 'Kurir Test',
            'is_active' => true,
        ]);

        $service = ShippingService::query()->create([
            'carrier_id' => $carrier->id,
            'code' => 'REG',
            'name' => 'Reguler Test',
            'weight_rounding_grams' => 500,
            'is_active' => true,
        ]);

        $rate = ShippingRate::query()->create([
            'shipping_service_id' => $service->id,
            'origin_zone_id' => $zone->id,
            'destination_zone_id' => $zone->id,
            'min_weight_grams' => 0,
            'max_weight_grams' => null,
            'price' => 20000,
            'effective_from' => today()->toDateString(),
            'effective_until' => null,
            'source_url' => 'https://example.com/test-shipping-rate',
            'verified_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        return $rate->id;
    }

    private function sellerOrderFor(User $buyer, Shop $shop, string $status = 'completed'): int
    {
        $now = now();
        $suffix = Str::upper(Str::random(12));
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $buyer->id,
            'order_number' => 'ORDER-'.$suffix,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('seller_orders')->insertGetId([
            'order_id' => $orderId,
            'shop_id' => $shop->id,
            'seller_user_id' => $shop->user_id,
            'seller_order_number' => 'SELLER-'.$suffix,
            'shop_name' => $shop->name,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_seller_can_create_listing_and_public_catalog_shows_it(): void
    {
        [$user, $shop, $category] = $this->activeSeller();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Laptop Bekas',
                'description' => 'Laptop dalam kondisi baik',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 3500000,
                'status' => 'active',
                'condition' => 'good',
                'brand' => 'Acer',
                'stock' => 3,
                'weight_grams' => 1500,
            ])
            ->assertCreated()
            ->assertJsonPath('listing.title', 'Laptop Bekas');

        $this->getJson('/api/catalog/listings')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Laptop Bekas']);
    }

    public function test_checkout_charges_products_in_full_and_services_by_seller_dp_percentage(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [$seller, $shop, $category] = $this->activeSeller();

        $product = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk checkout',
            'slug' => 'produk-checkout',
            'description' => 'Produk yang dibayar penuh.',
            'price' => 100000,
            'status' => 'active',
        ]);
        $product->productDetail()->create([
            'condition' => 'good',
            'stock' => 2,
        ]);

        $service = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'service',
            'title' => 'Layanan checkout',
            'slug' => 'layanan-checkout',
            'description' => 'Layanan dengan DP 50 persen.',
            'price' => 200000,
            'status' => 'active',
        ]);
        $service->serviceDetail()->create(['dp_percentage' => 50]);

        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $product->id])
            ->assertOk();
        $cart = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $service->id])
            ->assertOk()
            ->assertJsonPath('items.1.listing.type', 'service')
            ->assertJsonPath('items.1.listing.service_detail.dp_percentage', '50.00');

        $shippingRateId = $this->shippingRateFor($shop);
        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
            ])
            ->assertCreated()
            ->assertJsonPath('order.subtotal', '300000.00')
            ->assertJsonPath('order.service_fee_total', '5000.00')
            ->assertJsonPath('order.grand_total', '325000.00')
            ->assertJsonPath('order.payments.0.amount', '225000.00');

        $this->assertDatabaseHas('service_orders', [
            'order_item_id' => DB::table('order_items')
                ->where('listing_id', $service->id)
                ->value('id'),
            'dp_percentage' => 50,
            'dp_amount' => 100000,
            'remaining_amount' => 100000,
            'status' => 'awaiting_dp',
        ]);
        $this->assertDatabaseCount('service_milestones', 2);

        Http::assertSent(fn ($request) => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request['transaction_details']['gross_amount'] === 225000);
        $this->assertSame(0, $buyer->cart->items()->count());
    }

    public function test_cod_checkout_requires_manual_tracking_and_settles_after_seller_completion(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Barang COD',
            'slug' => 'barang-cod',
            'description' => 'Produk untuk menguji COD.',
            'price' => 75000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 3,
            'weight_grams' => 500,
        ]);
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli COD',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. COD No. 1',
            'is_default' => true,
        ]);
        $rateId = $this->shippingRateFor($shop);

        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'shipping_rate_ids' => [$shop->id => $rateId],
                'payment_method' => 'cod',
            ])
            ->assertCreated()
            ->assertJsonPath('payment_method', 'cod');
        $order = Order::query()->findOrFail($checkout->json('order.id'));
        $sellerOrder = $order->sellerOrders()->firstOrFail();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('cod', $order->payments()->firstOrFail()->provider);

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/orders/'.$sellerOrder->id.'/status', ['status' => 'processing'])
            ->assertOk();
        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/orders/'.$sellerOrder->id.'/status', ['status' => 'shipped'])
            ->assertUnprocessable();
        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/orders/'.$sellerOrder->id.'/status', [
                'status' => 'shipped',
                'carrier' => 'Kurir Test',
                'tracking_number' => 'COD-RESI-123',
            ])
            ->assertOk()
            ->assertJsonPath('order.shipments.0.tracking_number', 'COD-RESI-123');

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/'.$order->id.'/cancel')
            ->assertStatus(409);

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/orders/'.$sellerOrder->id.'/status', ['status' => 'completed'])
            ->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $order->payments()->firstOrFail()->status);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'seller_order_id' => $sellerOrder->id,
            'entry_type' => 'seller_order_settlement',
        ]);
    }

    public function test_checkout_recalculates_shipping_and_voucher_from_database(): void
    {
        $this->enableMidtrans();

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'shipping-voucher-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/shipping-voucher-token',
            ], 201),
        ]);

        [$seller, $shop, $category] = $this->activeSeller();

        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Checkout Ongkir',
            'slug' => 'produk-checkout-ongkir',
            'description' => 'Produk untuk pengujian ongkir dan voucher.',
            'price' => 100000,
            'status' => 'active',
        ]);

        $listing->productDetail()->create([
            'condition' => 'good',
            'stock' => 3,
            'weight_grams' => 1001,
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42112',
            'address_line' => 'Jl. Checkout No. 1',
            'is_default' => true,
        ]);

        $origin = ShippingZone::query()->create([
            'code' => 'CHECKOUT-ORIGIN',
            'name' => 'Zona Asal Checkout',
            'is_active' => true,
        ]);

        $destination = ShippingZone::query()->create([
            'code' => 'CHECKOUT-DESTINATION',
            'name' => 'Zona Tujuan Checkout',
            'is_active' => true,
        ]);

        ShippingZonePostcode::query()->create([
            'shipping_zone_id' => $origin->id,
            'postal_code' => '42111',
        ]);

        ShippingZonePostcode::query()->create([
            'shipping_zone_id' => $destination->id,
            'postal_code' => '42112',
        ]);

        $carrier = ShippingCarrier::query()->create([
            'code' => 'checkout-carrier',
            'name' => 'Kurir Checkout Test',
            'is_active' => true,
        ]);

        $service = ShippingService::query()->create([
            'carrier_id' => $carrier->id,
            'code' => 'REG',
            'name' => 'Reguler',
            'weight_rounding_grams' => 500,
            'is_active' => true,
        ]);

        $rate = ShippingRate::query()->create([
            'shipping_service_id' => $service->id,
            'origin_zone_id' => $origin->id,
            'destination_zone_id' => $destination->id,
            'min_weight_grams' => 1500,
            'max_weight_grams' => 2000,
            'price' => 20000,
            'effective_from' => today()->toDateString(),
            'effective_until' => null,
            'source_url' => 'https://carrier.example/verified-tariff',
            'verified_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        $voucher = Voucher::query()->create([
            'code' => 'CHECKOUT50',
            'name' => 'Voucher Gratis Ongkir 50%',
            'discount_type' => 'shipping_percent',
            'discount_value' => 50,
            'max_discount_amount' => 5000,
            'max_claims' => 100,
            'new_user_only' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        $claim = VoucherClaim::query()->create([
            'voucher_id' => $voucher->id,
            'user_id' => $buyer->id,
            'claimed_at' => now(),
            'discount_amount' => 0,
        ]);

        $response = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'shipping_rate_ids' => [
                    $shop->id => $rate->id,
                ],
                'voucher_claim_id' => $claim->id,
            ])
            ->assertCreated()
            ->assertJsonPath('order.subtotal', '100000.00')
            ->assertJsonPath('order.shipping_total', '20000.00')
            ->assertJsonPath('order.discount_total', '5000.00')
            ->assertJsonPath('order.voucher_code', 'CHECKOUT50')
            ->assertJsonPath('order.voucher_discount_total', '5000.00')
            ->assertJsonPath('order.service_fee_total', '5000.00')
            ->assertJsonPath('order.grand_total', '120000.00')
            ->assertJsonPath('order.seller_orders.0.shipping_fee', '20000.00')
            ->assertJsonPath('order.seller_orders.0.shipping_details.rate_id', $rate->id)
            ->assertJsonPath('order.seller_orders.0.total_amount', '100000.00')
            ->assertJsonPath('order.payments.0.amount', '120000.00');

        $orderId = $response->json('order.id');

        $this->assertDatabaseHas('voucher_claims', [
            'id' => $claim->id,
            'used_order_id' => $orderId,
            'shipping_amount' => 20000,
            'discount_amount' => 5000,
            'used_at' => null,
        ]);

        Http::assertSent(fn ($request) => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request['transaction_details']['gross_amount'] === 120000
        );
    }

    public function test_public_catalog_search_finds_active_shops_and_hides_suspended_or_pending_shops(): void
    {
        [, $shop] = $this->activeSeller();

        $pendingSeller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $pendingSeller->shop()->create([
            'name' => 'Toko Test Pending',
            'slug' => 'toko-test-pending',
            'status' => 'pending',
        ]);

        $suspendedSeller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $suspendedShop = $suspendedSeller->shop()->create([
            'name' => 'Toko Test Suspended',
            'slug' => 'toko-test-suspended',
            'status' => 'active',
        ]);
        $suspendedShop->forceFill(['suspended_at' => now()])->save();

        $this->getJson('/api/catalog/shops?search=Test')
            ->assertOk()
            ->assertJsonCount(1, 'shops')
            ->assertJsonPath('shops.0.id', $shop->id)
            ->assertJsonPath('shops.0.name', 'Toko Test')
            ->assertJsonPath('shops.0.active_listings_count', 0);
    }

    public function test_public_catalog_can_filter_active_listings_by_shop(): void
    {
        [, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Laptop Toko',
            'slug' => 'laptop-toko',
            'description' => 'Laptop untuk pengujian',
            'price' => 3500000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'good',
            'stock' => 2,
            'weight_grams' => 500,
        ]);

        $this->getJson('/api/catalog/listings?shop_id='.$shop->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id);
    }

    public function test_public_catalog_can_sort_available_listings_by_completed_sales(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $popularListing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Terlaris',
            'slug' => 'produk-terlaris',
            'description' => 'Produk dengan pesanan selesai terbanyak',
            'price' => 100000,
            'status' => 'active',
        ]);
        $popularListing->productDetail()->create([
            'condition' => 'good',
            'stock' => 5,
            'weight_grams' => 500,
        ]);

        $availableListing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Tersedia',
            'slug' => 'produk-tersedia',
            'description' => 'Produk dengan stok tersedia',
            'price' => 200000,
            'status' => 'active',
        ]);
        $availableListing->productDetail()->create([
            'condition' => 'good',
            'stock' => 2,
            'weight_grams' => 500,
        ]);

        $unavailableListing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Habis',
            'slug' => 'produk-habis',
            'description' => 'Produk yang stoknya habis',
            'price' => 300000,
            'status' => 'active',
        ]);
        $unavailableListing->productDetail()->create([
            'condition' => 'good',
            'stock' => 0,
            'weight_grams' => 500,
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $buyer->id,
            'order_number' => 'ORDER-POPULAR-TEST',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sellerOrderId = DB::table('seller_orders')->insertGetId([
            'order_id' => $orderId,
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SELLER-POPULAR-TEST',
            'shop_name' => $shop->name,
            'status' => 'completed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('order_items')->insert([
            'seller_order_id' => $sellerOrderId,
            'listing_id' => $popularListing->id,
            'listing_type' => 'product',
            'listing_title' => $popularListing->title,
            'quantity' => 4,
            'unit_price' => $popularListing->price,
            'subtotal' => 400000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->getJson('/api/catalog/listings?sort=popular')
            ->assertOk()
            ->assertJsonPath('data.0.id', $popularListing->id)
            ->assertJsonPath('data.0.sold_quantity', 4)
            ->assertJsonMissing(['title' => 'Produk Habis']);
    }

    public function test_listing_detail_includes_public_shop_info_reviews_and_recommendations(): void
    {
        [, $shop, $category] = $this->activeSeller();
        $shop->forceFill(['public_contact' => '@tokotest'])->save();

        $createListing = function (Shop $listingShop, string $title, string $slug) use ($category) {
            $listing = $listingShop->listings()->create([
                'category_id' => $category->id,
                'type' => 'product',
                'title' => $title,
                'slug' => $slug,
                'description' => 'Produk untuk pengujian detail toko',
                'price' => 100000,
                'status' => 'active',
            ]);
            $listing->productDetail()->create([
                'condition' => 'good',
                'stock' => 5,
                'weight_grams' => 500,
            ]);

            return $listing;
        };

        $listing = $createListing($shop, 'Produk Detail', 'produk-detail');
        $sameShopListing = $createListing($shop, 'Produk Serupa Toko Sama', 'produk-serupa-toko-sama');

        $otherSeller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $otherShop = $otherSeller->shop()->create([
            'name' => 'Toko Rekomendasi',
            'slug' => 'toko-rekomendasi',
            'description' => 'Toko aktif lain',
            'status' => 'active',
        ]);
        $otherShopListing = $createListing($otherShop, 'Produk Serupa Toko Lain', 'produk-serupa-toko-lain');

        $reviewer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        Review::query()->create([
            'seller_order_id' => $this->sellerOrderFor($reviewer, $shop),
            'reviewer_user_id' => $reviewer->id,
            'shop_id' => $shop->id,
            'listing_id' => null,
            'rating' => 4,
            'comment' => 'Pengiriman cepat.',
            'status' => 'published',
        ]);

        $hiddenReviewer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        Review::query()->create([
            'seller_order_id' => $this->sellerOrderFor($hiddenReviewer, $shop),
            'reviewer_user_id' => $hiddenReviewer->id,
            'shop_id' => $shop->id,
            'listing_id' => null,
            'rating' => 1,
            'comment' => 'Ulasan yang disembunyikan.',
            'status' => 'hidden',
        ]);

        $listing->images()->createMany([
            [
                'image_path' => 'listings/second.jpg',
                'alt_text' => 'Gambar kedua',
                'sort_order' => 2,
                'is_primary' => false,
            ],
            [
                'image_path' => 'listings/first.jpg',
                'alt_text' => 'Gambar utama',
                'sort_order' => 1,
                'is_primary' => true,
            ],
        ]);

        $this->getJson('/api/catalog/listings/'.$listing->slug)
            ->assertOk()
            ->assertJsonPath('listing.shop.public_contact', '@tokotest')
            ->assertJsonCount(2, 'listing.images')
            ->assertJsonPath('listing.images.0.image_path', 'listings/first.jpg')
            ->assertJsonPath('shop_rating.average', 4)
            ->assertJsonPath('shop_rating.count', 1)
            ->assertJsonCount(1, 'shop_reviews')
            ->assertJsonPath('shop_reviews.0.comment', 'Pengiriman cepat.')
            ->assertJsonPath('recommendations.same_shop.0.id', $sameShopListing->id)
            ->assertJsonPath('recommendations.other_shops.0.id', $otherShopListing->id)
            ->assertJsonMissing(['phone' => '+628123456789'])
            ->assertJsonMissing(['comment' => 'Ulasan yang disembunyikan.']);
    }

    public function test_only_a_buyer_with_a_completed_order_can_review_a_shop_once(): void
    {
        [, $shop] = $this->activeSeller();
        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $sellerOrderId = $this->sellerOrderFor($buyer, $shop, 'pending');
        $eligibilityUrl = '/api/catalog/shops/'.$shop->id.'/review-eligibility';
        $reviewUrl = '/api/catalog/shops/'.$shop->id.'/reviews';

        $this->actingAs($buyer, 'sanctum')
            ->getJson($eligibilityUrl)
            ->assertOk()
            ->assertJsonPath('can_review', false);

        DB::table('seller_orders')->where('id', $sellerOrderId)->update(['status' => 'completed']);

        $this->actingAs($buyer, 'sanctum')
            ->getJson($eligibilityUrl)
            ->assertOk()
            ->assertJsonPath('can_review', true)
            ->assertJsonPath('seller_order_id', $sellerOrderId);

        $this->actingAs($buyer, 'sanctum')
            ->postJson($reviewUrl, [
                'seller_order_id' => $sellerOrderId,
                'rating' => 5,
                'comment' => 'Toko ramah dan responsif.',
            ])
            ->assertCreated()
            ->assertJsonPath('review.rating', 5)
            ->assertJsonPath('review.comment', 'Toko ramah dan responsif.');

        $this->actingAs($buyer, 'sanctum')
            ->getJson($eligibilityUrl)
            ->assertOk()
            ->assertJsonPath('can_review', false)
            ->assertJsonPath('already_reviewed', true);

        $this->actingAs($buyer, 'sanctum')
            ->postJson($reviewUrl, [
                'seller_order_id' => $sellerOrderId,
                'rating' => 5,
            ])
            ->assertConflict();
    }

    public function test_customer_can_review_each_completed_seller_order(): void
    {
        [, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $firstSellerOrderId = $this->sellerOrderFor($buyer, $shop);
        $secondSellerOrderId = $this->sellerOrderFor($buyer, $shop);
        $reviewUrl = '/api/catalog/shops/'.$shop->id.'/reviews';

        foreach ([$firstSellerOrderId, $secondSellerOrderId] as $sellerOrderId) {
            $this->actingAs($buyer, 'sanctum')
                ->getJson('/api/catalog/shops/'.$shop->id.'/review-eligibility?seller_order_id='.$sellerOrderId)
                ->assertOk()
                ->assertJsonPath('can_review', true);

            $this->actingAs($buyer, 'sanctum')
                ->postJson($reviewUrl, [
                    'seller_order_id' => $sellerOrderId,
                    'rating' => 4,
                    'comment' => 'Pesanan sesuai deskripsi.',
                ])
                ->assertCreated();
        }

        $this->assertDatabaseCount('reviews', 2);
    }

    public function test_seller_can_set_and_clear_public_shop_contact(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $url = '/api/seller/shop/public-contact';

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, ['public_contact' => '  @tokoku  '])
            ->assertOk()
            ->assertJsonPath('public_contact', '@tokoku');

        $this->assertSame('@tokoku', $shop->fresh()->public_contact);

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, ['public_contact' => ''])
            ->assertOk()
            ->assertJsonPath('public_contact', null);

        $this->assertNull($shop->fresh()->public_contact);
    }

    public function test_seller_can_use_supported_ewallets_and_must_provide_a_phone_number(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $url = '/api/seller/shop/payout-account';

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, [
                'bank_code' => 'gopay',
                'account_holder' => 'Pemilik GoPay',
                'account_number' => '081234567890',
            ])
            ->assertOk()
            ->assertJsonPath('payout_account.bank_code', 'gopay')
            ->assertJsonPath('payout_account.masked_account_number', '********7890');

        $replacement = [
            'bank_code' => 'ovo',
            'account_holder' => 'Pemilik OVO',
            'account_number' => '6281234567890',
        ];

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, $replacement)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, [...$replacement, 'current_password' => 'password-salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertSame('081234567890', $shop->payoutAccount->fresh()->account_number);

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, [...$replacement, 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('payout_account.bank_code', 'ovo')
            ->assertJsonPath('payout_account.masked_account_number', '*********7890');

        $this->actingAs($seller, 'sanctum')
            ->putJson($url, [
                'bank_code' => 'ovo',
                'account_holder' => 'Pemilik OVO',
                'account_number' => '1234567890',
                'current_password' => 'password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('account_number');

        $this->assertSame('6281234567890', $shop->payoutAccount->fresh()->account_number);
    }

    public function test_seller_can_update_shop_details_and_replace_or_remove_logo(): void
    {
        Storage::fake('public');
        [$seller, $shop] = $this->activeSeller();
        $previousLogo = 'shops/logos/previous.png';
        Storage::disk('public')->put($previousLogo, 'previous logo');
        $shop->forceFill(['logo' => $previousLogo])->save();

        $details = [
            'name' => 'Toko Diperbarui',
            'description' => 'Cerita usaha yang baru.',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG BARU',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42112',
            'address_line' => 'Jl. Usaha No. 8',
        ];

        $response = $this->actingAs($seller, 'sanctum')
            ->put('/api/seller/shop/details', [
                ...$details,
                'logo' => UploadedFile::fake()->createWithContent(
                    'shop-logo.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r9sAAAAASUVORK5CYII='),
                ),
            ])
            ->assertOk()
            ->assertJsonPath('shop.name', 'Toko Diperbarui')
            ->assertJsonPath('shop.province', 'BANTEN')
            ->assertJsonPath('shop.address_line', 'Jl. Usaha No. 8');

        $newLogo = $response->json('shop.logo');
        $this->assertNotEmpty($newLogo);
        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'name' => 'Toko Diperbarui',
            'city' => 'KOTA SERANG',
            'postal_code' => '42112',
        ]);
        Storage::disk('public')->assertExists($newLogo);
        Storage::disk('public')->assertMissing($previousLogo);

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/shop/details', [
                ...$details,
                'remove_logo' => true,
            ])
            ->assertOk()
            ->assertJsonPath('shop.logo', null);

        Storage::disk('public')->assertMissing($newLogo);
    }

    public function test_shop_owner_cannot_review_their_own_shop(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $sellerOrderId = $this->sellerOrderFor($seller, $shop);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/catalog/shops/'.$shop->id.'/review-eligibility')
            ->assertOk()
            ->assertJsonPath('can_review', false);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/catalog/shops/'.$shop->id.'/reviews', [
                'seller_order_id' => $sellerOrderId,
                'rating' => 5,
            ])
            ->assertUnprocessable();
    }

    public function test_fashion_variant_stock_is_tracked_per_size_and_color_through_cart_and_checkout(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [$seller, $shop, $electronics] = $this->activeSeller();
        $fashion = Category::query()->firstOrCreate(
            ['slug' => 'fashion'],
            [
                'name' => 'Fashion',
                'type' => 'product',
                'is_active' => true,
                'sort_order' => 20,
            ]
        );

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Kaos Varian',
                'description' => 'Kaos dengan pilihan ukuran dan warna.',
                'category_id' => $fashion->id,
                'type' => 'product',
                'price' => 50000,
                'status' => 'active',
                'condition' => 'new',
                'stock' => 10,
                'weight_grams' => 300,
                'variant_options' => [
                    'size' => ['S', 'M'],
                    'color' => ['Hitam', 'Putih'],
                ],
                'variants' => [
                    ['size' => 'S', 'color' => 'Hitam', 'stock' => 2],
                    ['size' => 'S', 'color' => 'Putih', 'stock' => 3],
                    ['size' => 'M', 'color' => 'Hitam', 'stock' => 4],
                    ['size' => 'M', 'color' => 'Putih', 'stock' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('listing.product_detail.stock', 10)
            ->assertJsonCount(4, 'listing.variants');

        $listing = Shop::query()->findOrFail($shop->id)->listings()->where('title', 'Kaos Varian')->firstOrFail();
        $sizeSBlack = $listing->variants()->where('attributes->size', 'S')->where('attributes->color', 'Hitam')->firstOrFail();
        $sizeMWhite = $listing->variants()->where('attributes->size', 'M')->where('attributes->color', 'Putih')->firstOrFail();

        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $listing->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variant_id');

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', [
                'listing_id' => $listing->id,
                'variant_id' => $sizeSBlack->id,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'items');
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', [
                'listing_id' => $listing->id,
                'variant_id' => $sizeMWhite->id,
            ])
            ->assertOk()
            ->assertJsonCount(2, 'items');
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', [
                'listing_id' => $listing->id,
                'variant_id' => $sizeMWhite->id,
                'quantity' => 2,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $shippingRateId = $this->shippingRateFor($shop);
        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
            ])
            ->assertCreated()
            ->assertJsonPath('order.seller_orders.0.items.0.attributes.size', 'S')
            ->assertJsonPath('order.seller_orders.0.items.0.attributes.color', 'Hitam');

        $this->assertSame(1, $sizeSBlack->fresh()->stock);
        $this->assertSame(0, $sizeMWhite->fresh()->stock);
        $this->assertSame(8, $listing->fresh()->productDetail->stock);
        $this->assertSame(0, $buyer->cart->items()->count());
        $storedProviderResponse = json_decode(
            DB::table('payments')->where('order_id', $checkout->json('order.id'))->value('provider_response'),
            true
        );
        $this->assertSame('sandbox-token', $storedProviderResponse['snap_token']);
        $this->assertArrayNotHasKey('payment_url', $checkout->json());

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('variant_id');

        $directCheckout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $listing->id,
                'variant_id' => $sizeSBlack->id,
                'quantity' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('order.seller_orders.0.items.0.attributes.size', 'S')
            ->assertJsonPath('order.seller_orders.0.items.0.attributes.color', 'Hitam');
        $this->assertSame(0, $sizeSBlack->fresh()->stock);
        $this->assertSame(7, $listing->fresh()->productDetail->stock);

        $expiryPayload = [
            'order_id' => $directCheckout->json('order.order_number'),
            'transaction_id' => 'MIDTRANS-VARIANT-EXPIRY-1',
            'transaction_status' => 'expire',
            'status_code' => '200',
            'gross_amount' => '72500.00',
        ];
        $expiryPayload['signature_key'] = hash(
            'sha512',
            $expiryPayload['order_id'].$expiryPayload['status_code'].$expiryPayload['gross_amount'].'sandbox-server-key'
        );
        $this->postJson('/api/payments/midtrans/notification', $expiryPayload)->assertOk();
        $expiryPayload['transaction_id'] = 'MIDTRANS-VARIANT-EXPIRY-2';
        $expiryPayload['signature_key'] = hash(
            'sha512',
            $expiryPayload['order_id'].$expiryPayload['status_code'].$expiryPayload['gross_amount'].'sandbox-server-key'
        );
        $this->postJson('/api/payments/midtrans/notification', $expiryPayload)->assertOk();
        $this->assertSame(1, $sizeSBlack->fresh()->stock);
        $this->assertSame(8, $listing->fresh()->productDetail->stock);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Elektronik tanpa merek',
                'description' => 'Produk elektronik.',
                'category_id' => $electronics->id,
                'type' => 'product',
                'price' => 10000,
                'condition' => 'new',
                'stock' => 1,
                'weight_grams' => 500,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('brand');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Elektronik bermerek',
                'description' => 'Produk elektronik.',
                'category_id' => $electronics->id,
                'type' => 'product',
                'price' => 10000,
                'condition' => 'new',
                'brand' => 'Contoh Brand',
                'stock' => 1,
                'weight_grams' => 500,
            ])
            ->assertCreated()
            ->assertJsonPath('listing.product_detail.brand', 'Contoh Brand');
    }

    public function test_cart_and_checkout_work_with_real_stock_and_address(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [$seller, $shop, $category] = $this->activeSeller();

        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Headphone',
            'slug' => 'headphone',
            'description' => 'Headphone bekas berkualitas',
            'price' => 250000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'like_new',
            'stock' => 5,
            'weight_grams' => 300,
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $buyer->profile()->create([
            'phone' => '+628111111111',
            'phone_verified_at' => now(),
        ]);

        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', [
                'listing_id' => $listing->id,
                'quantity' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('count', 2);

        DB::table('platform_settings')->updateOrInsert(
            ['setting_key' => 'manual_transfer_account'],
            [
                'setting_value' => json_encode([
                    'bank_name' => 'Bank Test',
                    'account_number' => '1234567890',
                    'account_holder' => 'SiTOKO Test',
                ]),
                'description' => 'Rekening dummy untuk pengujian.',
                'updated_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $shippingRateId = $this->shippingRateFor($shop);
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'payment_method' => 'manual',
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 'pending');

        $this->assertSame(3, $listing->fresh()->productDetail->stock);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('seller_orders', 1);
    }

    public function test_buy_now_checks_out_only_the_selected_listing_and_keeps_cart_items(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [, $shop, $category] = $this->activeSeller();
        $createListing = function (string $title, string $slug) use ($shop, $category) {
            $listing = $shop->listings()->create([
                'category_id' => $category->id,
                'type' => 'product',
                'title' => $title,
                'slug' => $slug,
                'description' => 'Listing untuk checkout langsung.',
                'price' => 100000,
                'status' => 'active',
            ]);
            $listing->productDetail()->create([
                'condition' => 'good',
                'stock' => 5,
                'weight_grams' => 500,
            ]);

            return $listing;
        };
        $buyNowListing = $createListing('Checkout Langsung', 'checkout-langsung');
        $cartListing = $createListing('Tetap di Keranjang', 'tetap-di-keranjang');

        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $cartListing->id])
            ->assertOk();

        $shippingRateId = $this->shippingRateFor($shop);
        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $buyNowListing->id,
                'quantity' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('order.seller_orders.0.items.0.listing_id', $buyNowListing->id)
            ->assertJsonPath('order.seller_orders.0.items.0.quantity', 2)
            ->assertJsonMissingPath('payment_url')
            ->assertJsonStructure(['payment_page_url']);

        $this->assertSame(
            '/payment/'.$checkout->json('order.id'),
            $checkout->json('payment_page_url')
        );
        $this->assertSame(3, $buyNowListing->fresh()->productDetail->stock);
        $this->assertSame(5, $cartListing->fresh()->productDetail->stock);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', ['listing_id' => $cartListing->id]);
    }

    public function test_midtrans_notification_only_credits_completed_paid_orders_once(): void
    {
        $this->enableMidtrans();
        [$seller, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $order = $buyer->orders()->create([
            'order_number' => 'ORD-PAID-TEST',
            'grand_total' => 100000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $voucherClaim = $this->attachReservedVoucher($order, $buyer);
        $sellerOrder = SellerOrder::query()->create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SO-PAID-TEST',
            'shop_name' => $shop->name,
            'subtotal' => 100000,
            'total_amount' => 100000,
            'status' => 'completed',
        ]);
        PlatformCommission::query()->create([
            'seller_order_id' => $sellerOrder->id,
            'commission_rate' => 5,
            'commission_base' => 100000,
            'commission_amount' => 5000,
            'status' => 'pending',
        ]);
        $order->payments()->create([
            'payment_number' => 'PAY-PAID-TEST',
            'provider' => 'midtrans',
            'provider_reference' => $order->order_number,
            'amount' => 100000,
            'currency' => 'IDR',
            'status' => 'pending',
        ]);
        $payload = [
            'order_id' => $order->order_number,
            'transaction_id' => 'MIDTRANS-TRANSACTION-1',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'payment_type' => 'bank_transfer',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'sandbox-server-key'
        );

        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();
        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($voucherClaim->fresh()->used_at);
        $this->assertSame($order->id, $voucherClaim->fresh()->used_order_id);
        $this->assertSame('paid', $order->payments()->firstOrFail()->status);
        $this->assertSame(95000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));
        $this->assertDatabaseCount('seller_ledger_entries', 1);
        $this->assertDatabaseCount('payment_webhook_events', 1);

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/insights')
            ->assertOk()
            ->assertJsonStructure([
                'top_listings',
                'top_shops',
                'seller_growth',
                'wallets' => ['available_balance', 'pending_balance'],
                'payouts',
                'pending_refunds' => ['request_count', 'amount'],
            ]);
    }

    public function test_late_midtrans_success_after_cancellation_creates_refund_instead_of_crediting_seller(): void
    {
        $this->enableMidtrans();
        [$seller, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $order = $buyer->orders()->create([
            'order_number' => 'ORD-LATE-PAID',
            'grand_total' => 100000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $voucherClaim = $this->attachReservedVoucher($order, $buyer);
        $sellerOrder = SellerOrder::query()->create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SO-LATE-PAID',
            'shop_name' => $shop->name,
            'subtotal' => 100000,
            'total_amount' => 100000,
            'status' => 'pending',
        ]);
        $order->payments()->create([
            'payment_number' => 'PAY-LATE-PAID',
            'provider' => 'midtrans',
            'provider_reference' => $order->order_number,
            'amount' => 100000,
            'currency' => 'IDR',
            'status' => 'pending',
        ]);
        $basePayload = [
            'order_id' => $order->order_number,
            'transaction_id' => 'MIDTRANS-LATE-TRANSACTION',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'payment_type' => 'bank_transfer',
        ];
        $failurePayload = $basePayload + ['transaction_status' => 'expire'];
        $failurePayload['signature_key'] = hash(
            'sha512',
            $failurePayload['order_id'].$failurePayload['status_code'].$failurePayload['gross_amount'].'sandbox-server-key'
        );
        $successPayload = $basePayload + ['transaction_status' => 'settlement'];
        $successPayload['signature_key'] = hash(
            'sha512',
            $successPayload['order_id'].$successPayload['status_code'].$successPayload['gross_amount'].'sandbox-server-key'
        );

        $this->postJson('/api/payments/midtrans/notification', $failurePayload)->assertOk();
        $this->postJson('/api/payments/midtrans/notification', $successPayload)->assertOk();

        $this->assertSame('cancelled', $sellerOrder->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNull($voucherClaim->fresh()->used_at);
        $this->assertNull($voucherClaim->fresh()->used_order_id);
        $this->assertDatabaseHas('refunds', [
            'order_id' => $order->id,
            'payment_id' => $order->payments()->firstOrFail()->id,
            'status' => 'pending',
            'amount' => 100000,
        ]);
        $this->assertDatabaseMissing('seller_ledger_entries', [
            'seller_order_id' => $sellerOrder->id,
            'entry_type' => 'seller_order_settlement',
        ]);
    }

    public function test_seller_request_can_be_approved_by_admin_and_sent_to_midtrans(): void
    {
        $this->enableMidtrans();
        [$seller, $shop] = $this->activeSeller();
        $shop->payoutAccount()->create([
            'bank_code' => 'gopay',
            'account_holder' => 'Pemilik Toko',
            'account_number' => '081234567890',
        ]);
        SellerWallet::query()->create([
            'shop_id' => $shop->id,
            'available_balance' => 100000,
            'pending_balance' => 0,
            'currency' => 'IDR',
        ]);

        $requestResponse = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/payouts', ['amount' => 50000])
            ->assertCreated()
            ->assertJsonPath('withdrawal.status', 'pending');
        $withdrawalId = $requestResponse->json('withdrawal.id');

        $this->assertSame(100000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));
        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $withdrawalId,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/iris/api/v1/payouts' => Http::response([
                'payouts' => [['reference_no' => 'IRIS-SELLER-REQUEST']],
            ], 201),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve')
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'awaiting_approval');

        $this->assertSame(50000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));
        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $withdrawalId,
            'provider_reference' => 'IRIS-SELLER-REQUEST',
            'status' => 'awaiting_approval',
        ]);
    }

    public function test_admin_can_confirm_manual_transfer_payout_without_midtrans(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $shop->payoutAccount()->create([
            'bank_code' => 'bca',
            'account_holder' => 'Pemilik Toko',
            'account_number' => '123456789012',
        ]);
        SellerWallet::query()->create([
            'shop_id' => $shop->id,
            'available_balance' => 100000,
            'pending_balance' => 0,
            'currency' => 'IDR',
        ]);

        $withdrawalId = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/payouts', ['amount' => 50000])
            ->assertCreated()
            ->json('withdrawal.id');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve', [
                'payout_method' => 'manual_transfer',
                'transfer_reference' => 'BANK-TRANSFER-REF-01',
            ])
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'paid')
            ->assertJsonPath('withdrawal.payout_provider', 'manual_transfer')
            ->assertJsonPath('withdrawal.provider_reference', 'BANK-TRANSFER-REF-01')
            ->assertJsonMissing(['account_number' => '123456789012']);

        $this->assertSame(
            50000.0,
            (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance')
        );
        $this->assertDatabaseHas('seller_ledger_entries', [
            'entry_type' => 'seller_payout',
            'source_type' => 'withdrawal_request',
            'idempotency_key' => 'withdrawal:'.$withdrawalId.':debit',
        ]);
    }

    public function test_admin_can_create_and_confirm_manual_payout(): void
    {
        [, $shop] = $this->activeSeller();
        $shop->payoutAccount()->create([
            'bank_code' => 'bca',
            'account_holder' => 'Pemilik Toko',
            'account_number' => '123456789012',
        ]);
        SellerWallet::query()->create([
            'shop_id' => $shop->id,
            'available_balance' => 100000,
            'pending_balance' => 0,
            'currency' => 'IDR',
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $withdrawalId = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts', [
                'shop_id' => $shop->id,
                'amount' => 50000,
                'payout_method' => 'manual_transfer',
            ])
            ->assertCreated()
            ->assertJsonPath('withdrawal.status', 'pending')
            ->assertJsonPath('withdrawal.payout_provider', 'manual_transfer')
            ->json('withdrawal.id');

        $this->assertSame(
            100000.0,
            (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance')
        );
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve')
            ->assertStatus(409);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve', [
                'payout_method' => 'manual_transfer',
                'transfer_reference' => 'MANUAL-TRANSFER-REF-01',
            ])
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'paid')
            ->assertJsonPath('withdrawal.provider_reference', 'MANUAL-TRANSFER-REF-01');

        $this->assertSame(
            50000.0,
            (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance')
        );
    }

    public function test_admin_can_create_approve_and_confirm_midtrans_ewallet_payout_without_exposing_account_number(): void
    {
        $this->enableMidtrans();
        [$seller, $shop] = $this->activeSeller();
        $accountNumber = '081234567890';
        $shop->payoutAccount()->create([
            'bank_code' => 'gopay',
            'account_holder' => 'Pemilik Toko',
            'account_number' => $accountNumber,
        ]);
        SellerWallet::query()->create([
            'shop_id' => $shop->id,
            'available_balance' => 100000,
            'pending_balance' => 0,
            'currency' => 'IDR',
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        Http::fake([
            'https://app.sandbox.midtrans.com/iris/api/v1/payouts' => Http::response([
                'payouts' => [['reference_no' => 'IRIS-TEST-REF']],
            ], 201),
            'https://app.sandbox.midtrans.com/iris/api/v1/payouts/approve' => Http::response([
                'status' => 'ok',
            ], 200),
            'https://app.sandbox.midtrans.com/iris/api/v1/payouts/IRIS-TEST-REF' => Http::sequence()
                ->push(['status' => 'queued'], 200)
                ->push(['status' => 'completed'], 200),
        ]);

        $createResponse = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts', [
                'shop_id' => $shop->id,
                'amount' => 50000,
            ])
            ->assertCreated()
            ->assertJsonPath('withdrawal.status', 'awaiting_approval')
            ->assertJsonPath('withdrawal.payout_account.masked_account_number', '********7890')
            ->assertJsonMissing(['account_number' => $accountNumber]);
        $withdrawalId = $createResponse->json('withdrawal.id');

        Http::assertSent(fn ($request) => data_get(
            $request->data(),
            'payouts.0.beneficiary_bank'
        ) === 'gopay' && data_get(
            $request->data(),
            'payouts.0.beneficiary_account'
        ) === $accountNumber);

        $this->assertSame(50000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));
        $this->assertDatabaseHas('seller_payout_accounts', [
            'shop_id' => $shop->id,
        ]);
        $this->assertStringNotContainsString(
            $accountNumber,
            $shop->payoutAccount->getRawOriginal('account_number')
        );

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/refresh')
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'awaiting_approval');
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve', ['otp' => '123456'])
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'processing');
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/approve', ['otp' => '123456'])
            ->assertConflict();
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/payouts/'.$withdrawalId.'/refresh')
            ->assertOk()
            ->assertJsonPath('withdrawal.status', 'paid');

        $this->assertSame(50000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));
    }

    public function test_suspended_shop_items_cannot_be_added_to_cart_or_checked_out(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Toko',
            'slug' => 'produk-toko',
            'description' => 'Produk untuk uji penangguhan toko',
            'price' => 100000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'good',
            'stock' => 5,
            'weight_grams' => 500,
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $buyer->profile()->create([
            'phone' => '+628111111111',
            'phone_verified_at' => now(),
        ]);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $cartResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $listing->id]);
        $cartResponse->assertOk()->assertJsonPath('count', 1);
        $cartItemId = $cartResponse->json('items.0.id');

        $shop->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($buyer->fresh(), 'sanctum')
            ->postJson('/api/cart/items', ['listing_id' => $listing->id])
            ->assertUnprocessable();

        $this->actingAs($buyer->fresh(), 'sanctum')
            ->putJson('/api/cart/items/'.$cartItemId, ['quantity' => 2])
            ->assertUnprocessable();

        $this->actingAs($buyer->fresh(), 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'payment_method' => 'manual',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_suspended_shop_owner_cannot_update_listings_or_seller_orders(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Listing Sebelum Suspensi',
            'slug' => 'listing-sebelum-suspensi',
            'description' => 'Listing untuk uji penangguhan toko',
            'price' => 100000,
            'status' => 'active',
        ]);

        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $buyer->id,
            'order_number' => 'ORDER-SUSPENDED-TEST',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sellerOrderId = DB::table('seller_orders')->insertGetId([
            'order_id' => $orderId,
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SELLER-SUSPENDED-TEST',
            'shop_name' => $shop->name,
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $shop->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($seller->fresh(), 'sanctum')
            ->putJson('/api/seller/listings/'.$listing->id, ['title' => 'Judul Dilarang'])
            ->assertForbidden();

        $this->actingAs($seller->fresh(), 'sanctum')
            ->deleteJson('/api/seller/listings/'.$listing->id)
            ->assertForbidden();

        $this->actingAs($seller->fresh(), 'sanctum')
            ->putJson('/api/seller/orders/'.$sellerOrderId.'/status', ['status' => 'processing'])
            ->assertForbidden();

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'title' => 'Listing Sebelum Suspensi',
        ]);
        $this->assertDatabaseHas('seller_orders', [
            'id' => $sellerOrderId,
            'status' => 'pending',
        ]);
    }

    public function test_admin_shop_suspension_marks_shop_unavailable_and_shows_reason_to_owner(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $reason = 'Informasi produk, layanan, harga, atau foto menyesatkan. Rincian admin: Foto produk tidak sesuai deskripsi.';

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/moderation/reason-templates')
            ->assertOk()
            ->assertJsonPath('shops.misleading_listing', 'Informasi produk, layanan, harga, atau foto menyesatkan.');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/moderation/shops/{$shop->id}/suspend", [
                'reason_code' => 'misleading_listing',
                'reason_detail' => 'Foto produk tidak sesuai deskripsi.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'suspended',
            'suspended_from_status' => 'active',
            'suspension_reason' => $reason,
            'suspension_reason_code' => 'misleading_listing',
        ]);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/seller/shop')
            ->assertOk()
            ->assertJsonPath('shop.status', 'suspended')
            ->assertJsonPath('shop.suspension_reason', $reason)
            ->assertJsonPath('appeal_submitted', false);

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/shop/public-contact', ['public_contact' => '081234567890'])
            ->assertForbidden()
            ->assertJsonPath('suspension_reason', $reason);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Produk yang tidak boleh dibuat',
                'description' => 'Toko sedang ditangguhkan.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 10000,
                'condition' => 'good',
                'brand' => 'Merek Uji',
                'stock' => 1,
            ])
            ->assertForbidden()
            ->assertJsonPath('suspension_reason', $reason);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/shop/suspension-appeals', [
                'message' => 'Saya telah memperbaiki informasi produk di toko.',
            ])
            ->assertCreated()
            ->assertJsonPath('appeal_submitted', true);

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/seller/shop')
            ->assertOk()
            ->assertJsonPath('appeal_submitted', true);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/shop/suspension-appeals', [
                'message' => 'Saya telah memperbaiki informasi produk di toko.',
            ])
            ->assertConflict()
            ->assertJsonPath('appeal_submitted', true);

        $this->assertDatabaseHas('suspension_appeals', [
            'user_id' => $seller->id,
            'shop_id' => $shop->id,
            'target_type' => 'shop',
            'suspension_reason' => $reason,
            'status' => 'submitted',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/moderation/appeals')
            ->assertOk()
            ->assertJsonPath('data.0.target_type', 'shop')
            ->assertJsonPath('data.0.shop.id', $shop->id);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/moderation/shops/{$shop->id}/restore")
            ->assertOk();

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'active',
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);
        $this->assertDatabaseHas('suspension_appeals', [
            'shop_id' => $shop->id,
            'target_type' => 'shop',
            'status' => 'resolved',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/moderation/appeals')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'resolved');
    }

    public function test_buyer_and_shop_owner_can_exchange_private_messages(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $stranger = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $conversationId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/messages/conversations', ['shop_id' => $shop->id])
            ->assertCreated()
            ->json('conversation.id');

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/messages/conversations/{$conversationId}/messages", [
                'message' => 'Apakah produk ini masih tersedia?',
            ])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Apakah produk ini masih tersedia?');

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/messages/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.other_party.name', $buyer->name);

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/messages/conversations/{$conversationId}/messages")
            ->assertNotFound();

        $this->actingAs($seller, 'sanctum')
            ->getJson("/api/messages/conversations/{$conversationId}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.sender_name', $buyer->name)
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('data.0.body', 'Apakah produk ini masih tersedia?');

        $this->assertDatabaseHas('buyer_seller_messages', [
            'conversation_id' => $conversationId,
            'sender_id' => $buyer->id,
            'body' => 'Apakah produk ini masih tersedia?',
        ]);
        $this->assertNotNull(DB::table('buyer_seller_messages')
            ->where('conversation_id', $conversationId)
            ->where('sender_id', $buyer->id)
            ->value('read_at'));

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/messages/conversations/{$conversationId}/messages", [
                'message' => 'Masih tersedia, silakan lihat detail varian.',
            ])
            ->assertCreated();

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/messages/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1);
    }

    public function test_chat_accepts_only_jpg_jpeg_or_png_image_attachments(): void
    {
        Storage::fake('local');
        [$seller, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $conversationId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/messages/conversations', ['shop_id' => $shop->id])
            ->assertCreated()
            ->json('conversation.id');

        $response = $this->actingAs($buyer, 'sanctum')
            ->post("/api/messages/conversations/{$conversationId}/messages", [
                'image' => UploadedFile::fake()->create('bukti.png', 10, 'image/png'),
            ])
            ->assertCreated()
            ->assertJsonPath('message.body', '')
            ->assertJsonPath('message.image_name', 'bukti.png');

        $messageId = $response->json('message.id');
        $this->assertSame(
            "/api/messages/conversations/{$conversationId}/messages/{$messageId}/image",
            $response->json('message.image_url'),
        );
        $this->actingAs($seller, 'sanctum')
            ->get("/api/messages/conversations/{$conversationId}/messages/{$messageId}/image")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($buyer, 'sanctum')
            ->post("/api/messages/conversations/{$conversationId}/messages", [
                'image' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
            ])
            ->assertUnprocessable();
    }

    public function test_customer_support_chat_is_visible_to_admin_and_private_to_customer(): void
    {
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $stranger = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $conversationId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/support/conversations')
            ->assertCreated()
            ->json('conversation.id');

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/support/conversations/{$conversationId}/messages", [
                'message' => 'Saya perlu bantuan dengan pesanan.',
            ])
            ->assertCreated();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/support/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.buyer.id', $buyer->id)
            ->assertJsonPath('data.0.latest_message', 'Saya perlu bantuan dengan pesanan.');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/support/conversations/{$conversationId}/messages", [
                'message' => 'Kami akan membantu memeriksa pesanan Anda.',
            ])
            ->assertCreated();

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/support/conversations/{$conversationId}/messages")
            ->assertNotFound();

        $this->actingAs($buyer, 'sanctum')
            ->getJson("/api/support/conversations/{$conversationId}/messages")
            ->assertOk()
            ->assertJsonPath('data.1.sender_name', $admin->name);
    }

    public function test_chat_rejects_self_contact_and_suspended_shop_messages(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/messages/conversations', ['shop_id' => $shop->id])
            ->assertUnprocessable();

        $conversationId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/messages/conversations', ['shop_id' => $shop->id])
            ->assertCreated()
            ->json('conversation.id');

        $shop->forceFill([
            'status' => 'suspended',
            'suspended_at' => now(),
        ])->save();

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/messages/conversations/{$conversationId}/messages", [
                'message' => 'Pesan yang tidak dapat dikirim.',
            ])
            ->assertConflict();

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/messages/conversations', ['shop_id' => $shop->id])
            ->assertConflict();
    }

    public function test_suspending_member_restores_the_original_shop_status(): void
    {
        [$seller, $shop] = $this->activeSeller();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $reason = 'Informasi identitas atau kontak tidak valid atau menyesatkan. Rincian admin: Pemilik belum memverifikasi akun.';

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/moderation/users/{$seller->id}/suspend", [
                'reason_code' => 'false_identity',
                'reason_detail' => 'Pemilik belum memverifikasi akun.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'suspended',
            'suspended_from_status' => 'active',
            'suspension_reason' => 'Akun pemilik ditangguhkan: '.$reason,
            'suspension_reason_code' => 'false_identity',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/moderation/users/{$seller->id}/restore")
            ->assertOk();

        $this->assertDatabaseHas('shops', [
            'id' => $shop->id,
            'status' => 'active',
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);
    }

    public function test_checkout_reports_midtrans_credential_rejection_without_exposing_provider_response(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'error_messages' => ['Access denied'],
                'status_code' => '401',
            ], 401),
        ]);
        [$seller, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Uji Pembayaran',
            'slug' => 'produk-uji-pembayaran',
            'description' => 'Produk untuk menguji penolakan kredensial Midtrans.',
            'price' => 50000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 2,
            'weight_grams' => 500,
        ]);
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $shippingRateId = $this->shippingRateFor($shop);
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Midtrans menolak Server Key. Pastikan key aktif dan cocok dengan lingkungan Sandbox yang dipilih.'
            )
            ->assertJsonMissing(['error_messages' => ['Access denied']]);

        $this->assertDatabaseHas('payments', ['status' => 'failed']);
    }

    public function test_checkout_marks_payment_unknown_when_snap_response_has_no_token(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-token',
            ], 201),
        ]);
        [, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Tanpa Link Pembayaran',
            'slug' => 'produk-tanpa-link-pembayaran',
            'description' => 'Produk untuk menguji respons Snap yang tidak lengkap.',
            'price' => 50000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 2,
            'weight_grams' => 500,
        ]);
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $shippingRateId = $this->shippingRateFor($shop);
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Midtrans merespons tetapi SiTOKO - Serba Ada tidak menerima link pembayaran yang valid. Periksa riwayat pesanan sebelum mencoba lagi.'
            )
            ->assertJsonStructure(['order_number']);

        $this->assertDatabaseHas('payments', ['status' => 'provider_unknown']);
    }

    public function test_checkout_returns_snap_token_for_in_page_payment(): void
    {
        $this->enableMidtrans();
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'sandbox-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/sandbox-token',
            ], 201),
        ]);
        [, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk Checkout Sandbox',
            'slug' => 'produk-checkout-sandbox',
            'description' => 'Produk untuk menguji URL redirect Snap.',
            'price' => 50000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 2,
            'weight_grams' => 500,
        ]);
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628111111111',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pembeli No. 1',
            'is_default' => true,
        ]);

        $shippingRateId = $this->shippingRateFor($shop);
        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'shipping_rate_ids' => [$shop->id => $shippingRateId],
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertCreated();
        $checkout->assertJsonPath('payment_page_url', '/payment/'.$checkout->json('order.id'))
            ->assertJsonMissingPath('payment_url');
    }

    public function test_customer_can_cancel_pending_order_and_stock_is_restored(): void
    {
        [$seller, $shop, $category] = $this->activeSeller();
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Produk untuk pembatalan',
            'slug' => 'produk-untuk-pembatalan',
            'description' => 'Produk tes pembatalan.',
            'price' => 50000,
            'status' => 'active',
        ]);
        $productDetail = $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 2,
            'weight_grams' => 500,
        ]);
        $productDetail->decrement('stock');

        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $order = $buyer->orders()->create([
            'order_number' => 'ORD-CANCEL-TEST',
            'grand_total' => 50000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $sellerOrder = $order->sellerOrders()->create([
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SO-CANCEL-TEST',
            'shop_name' => $shop->name,
            'subtotal' => 50000,
            'total_amount' => 50000,
            'status' => 'pending',
        ]);
        $sellerOrder->items()->create([
            'listing_id' => $listing->id,
            'listing_type' => 'product',
            'listing_title' => $listing->title,
            'quantity' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
            'attributes' => [],
        ]);
        $order->payments()->create([
            'payment_number' => 'PAY-CANCEL-TEST',
            'provider' => 'midtrans',
            'provider_reference' => $order->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'status' => 'pending',
        ]);

        $voucherClaim = $this->attachReservedVoucher($order, $buyer);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('message', 'Pesanan berhasil dibatalkan.');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame('cancelled', $sellerOrder->fresh()->status);
        $this->assertSame('failed', $order->payments()->firstOrFail()->status);
        $this->assertSame(2, $productDetail->fresh()->stock);
        $this->assertNull($voucherClaim->fresh()->used_order_id);
        $this->assertNull($voucherClaim->fresh()->used_at);
        $this->assertNull($voucherClaim->fresh()->shipping_amount);
        $this->assertSame(0.0, (float) $voucherClaim->fresh()->discount_amount);
    }

    public function test_customer_cannot_cancel_another_users_order_or_a_paid_order(): void
    {
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $otherUser = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $order = $buyer->orders()->create([
            'order_number' => 'ORD-CANCEL-OWNER',
            'grand_total' => 50000,
            'payment_status' => 'paid',
            'status' => 'processing',
        ]);
        $order->payments()->create([
            'payment_number' => 'PAY-CANCEL-OWNER',
            'provider' => 'midtrans',
            'provider_reference' => $order->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'status' => 'paid',
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertNotFound();

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(409);

        $this->assertSame('paid', $order->fresh()->payments()->firstOrFail()->status);
    }

    public function test_orders_expose_only_valid_pending_payment_links(): void
    {
        $buyer = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $activeOrder = $buyer->orders()->create([
            'order_number' => 'ORD-ACTIVE-LINK',
            'grand_total' => 50000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $activeOrder->payments()->create([
            'payment_number' => 'PAY-ACTIVE-LINK',
            'provider' => 'midtrans',
            'provider_reference' => $activeOrder->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'status' => 'pending',
            'expired_at' => now()->addHour(),
            'provider_response' => [
                'snap_token' => 'test-token',
                'client_key' => 'test-client-key',
                'environment' => 'sandbox',
            ],
        ]);
        $expiredOrder = $buyer->orders()->create([
            'order_number' => 'ORD-EXPIRED-LINK',
            'grand_total' => 50000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $expiredOrder->payments()->create([
            'payment_number' => 'PAY-EXPIRED-LINK',
            'provider' => 'midtrans',
            'provider_reference' => $expiredOrder->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'status' => 'pending',
            'expired_at' => now()->subMinute(),
            'provider_response' => [
                'snap_token' => 'expired-token',
                'client_key' => 'test-client-key',
                'environment' => 'sandbox',
            ],
        ]);
        $unknownOrder = $buyer->orders()->create([
            'order_number' => 'ORD-UNKNOWN-LINK',
            'grand_total' => 50000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $unknownOrder->payments()->create([
            'payment_number' => 'PAY-UNKNOWN-LINK',
            'provider' => 'midtrans',
            'provider_reference' => $unknownOrder->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'status' => 'provider_unknown',
        ]);

        $response = $this->actingAs($buyer, 'sanctum')->getJson('/api/orders')->assertOk();
        $orders = collect($response->json('data'))->keyBy('id');

        $this->assertSame(
            'test-token',
            $orders[$activeOrder->id]['payment_token']
        );
        $this->assertSame('test-client-key', $orders[$activeOrder->id]['payment_client_key']);
        $this->assertNull($orders[$expiredOrder->id]['payment_token']);
        $this->assertArrayNotHasKey('payment_url', $orders[$activeOrder->id]);
        $this->assertArrayNotHasKey('provider_response', $orders[$activeOrder->id]['payments'][0]);
        $this->assertFalse($orders[$unknownOrder->id]['can_cancel']);
    }
}
