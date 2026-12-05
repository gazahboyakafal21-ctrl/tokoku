<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualShippingTest extends TestCase
{
    use RefreshDatabase;

    private function createSellerWithShop(array $shopOverrides = []): array
    {
        $seller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $seller->profile()->create([
            'phone' => '+628111111111',
            'phone_verified_at' => now(),
        ]);
        $shop = $seller->shop()->create(array_merge([
            'name' => 'Toko Jakarta Test',
            'slug' => 'toko-jakarta-test-'.uniqid(),
            'status' => 'active',
            'province' => 'DKI JAKARTA',
            'city' => 'KOTA JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'subdistrict' => 'GAMBIR',
            'postal_code' => '10110',
            'address_line' => 'Jl. Merdeka No. 1',
        ], $shopOverrides));

        return [$seller, $shop];
    }

    private function createBuyerWithAddress(array $addressOverrides = []): array
    {
        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $address = $buyer->addresses()->create(array_merge([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Uji',
            'phone' => '+628222222222',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA BANDUNG',
            'district' => 'COBLONG',
            'subdistrict' => 'DAGO',
            'postal_code' => '40135',
            'address_line' => 'Jl. Dago No. 10',
            'is_default' => true,
        ], $addressOverrides));

        return [$buyer, $address];
    }

    public function test_weight_is_required_for_non_asset_product_and_optional_for_asset_product(): void
    {
        [$seller] = $this->createSellerWithShop();
        $booksCategory = Category::query()->firstOrCreate(
            ['slug' => 'books-manual-ship'],
            ['name' => 'Buku', 'type' => 'product', 'is_active' => true, 'sort_order' => 1]
        );
        $assetCategory = Category::query()->where('slug', 'assets')->firstOrFail();

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Buku Tanpa Berat',
                'description' => 'Harus ditolak karena berat wajib diisi.',
                'category_id' => $booksCategory->id,
                'type' => 'product',
                'price' => 50000,
                'status' => 'active',
                'condition' => 'new',
                'stock' => 5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weight_grams');

        $created = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Buku Dengan Berat',
                'description' => 'Produk fisik dengan berat valid.',
                'category_id' => $booksCategory->id,
                'type' => 'product',
                'price' => 50000,
                'status' => 'active',
                'condition' => 'new',
                'stock' => 5,
                'weight_grams' => 750,
            ])
            ->assertCreated()
            ->assertJsonPath('listing.product_detail.weight_grams', 750);

        $this->actingAs($seller, 'sanctum')
            ->putJson('/api/seller/listings/'.$created->json('listing.id'), [
                'weight_grams' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weight_grams');

        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Tanah Kavling',
                'description' => 'Kategori aset tidak memerlukan berat.',
                'category_id' => $assetCategory->id,
                'type' => 'product',
                'price' => 500000000,
                'status' => 'active',
                'condition' => 'good',
                'stock' => 1,
                'property_type' => 'land',
                'land_area_sqm' => 150,
                'location' => 'Bandung, Jawa Barat',
            ])
            ->assertCreated();
    }

    public function test_shipping_quotes_return_only_jne_jnt_and_tiki_scaled_by_weight_and_distance(): void
    {
        [, $shop] = $this->createSellerWithShop();
        $category = Category::query()->firstOrCreate(
            ['slug' => 'perlengkapan-test'],
            ['name' => 'Perlengkapan', 'type' => 'product', 'is_active' => true, 'sort_order' => 2]
        );
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Tas Kerja Kulit',
            'slug' => 'tas-kerja-kulit',
            'description' => 'Tas kerja untuk uji ongkir.',
            'price' => 200000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 10,
            'weight_grams' => 1200,
        ]);

        [$buyer, $nearAddress] = $this->createBuyerWithAddress([
            'province' => 'DKI JAKARTA',
            'city' => 'KOTA JAKARTA PUSAT',
            'district' => 'MENTENG',
            'postal_code' => '10310',
        ]);
        $farAddress = $buyer->addresses()->create([
            'label' => 'Kantor Surabaya',
            'recipient_name' => 'Pembeli Surabaya',
            'phone' => '+628333333333',
            'province' => 'JAWA TIMUR',
            'city' => 'KOTA SURABAYA',
            'district' => 'GENTENG',
            'subdistrict' => 'EMBONG KALIASIN',
            'postal_code' => '60271',
            'address_line' => 'Jl. Tunjungan No. 5',
            'is_default' => false,
        ]);

        $nearQuote = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/shipping/quotes', [
                'address_id' => $nearAddress->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('requires_shipping', true)
            ->assertJsonCount(3, 'groups.0.options');

        $optionsNear = collect($nearQuote->json('groups.0.options'));
        $this->assertSame(['JNE', 'JNT', 'TIKI'], $optionsNear->pluck('carrier')->all());
        $this->assertSame(['jne', 'jnt', 'tiki'], $optionsNear->pluck('carrier_code')->all());
        $this->assertSame(2000, $nearQuote->json('groups.0.billable_weight_grams'));

        $farQuote1Qty = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/shipping/quotes', [
                'address_id' => $farAddress->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertOk();

        $farQuote2Qty = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/shipping/quotes', [
                'address_id' => $farAddress->id,
                'listing_id' => $listing->id,
                'quantity' => 2,
            ])
            ->assertOk();

        $jneNear = $optionsNear->firstWhere('carrier_code', 'jne')['shipping_fee'];
        $jneFar1 = collect($farQuote1Qty->json('groups.0.options'))->firstWhere('carrier_code', 'jne')['shipping_fee'];
        $jneFar2 = collect($farQuote2Qty->json('groups.0.options'))->firstWhere('carrier_code', 'jne')['shipping_fee'];

        $this->assertGreaterThan($nearQuote->json('groups.0.distance_km'), $farQuote1Qty->json('groups.0.distance_km'));
        $this->assertGreaterThan($jneNear, $jneFar1);
        $this->assertGreaterThan($jneFar1, $jneFar2);
    }

    public function test_checkout_with_manual_courier_selection_and_seller_manual_shipment(): void
    {
        [$seller, $shop] = $this->createSellerWithShop();
        $category = Category::query()->firstOrCreate(
            ['slug' => 'aksesoris-test'],
            ['name' => 'Aksesoris', 'type' => 'product', 'is_active' => true, 'sort_order' => 3]
        );
        $listing = $shop->listings()->create([
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Jam Meja Kayu',
            'slug' => 'jam-meja-kayu',
            'description' => 'Produk untuk checkout kurir manual.',
            'price' => 100000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 5,
            'weight_grams' => 1000,
        ]);

        [$buyer, $address] = $this->createBuyerWithAddress();

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shop->id => 'sicepat'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors("shipping_carriers.{$shop->id}");

        $quote = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/shipping/quotes', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
            ])
            ->assertOk();
        $jntFee = collect($quote->json('groups.0.options'))->firstWhere('carrier_code', 'jnt')['shipping_fee'];

        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shop->id => 'jnt'],
            ])
            ->assertCreated()
            ->assertJsonPath('order.shipping_total', number_format($jntFee, 2, '.', ''))
            ->assertJsonPath('order.seller_orders.0.shipping_details.carrier', 'JNT')
            ->assertJsonPath('order.seller_orders.0.shipping_details.mode', 'manual');

        $sellerOrderId = $checkout->json('order.seller_orders.0.id');

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrderId}/status", ['status' => 'processing'])
            ->assertOk();

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrderId}/status", [
                'status' => 'shipped',
                'carrier' => 'JNE',
                'tracking_number' => 'RESI-SALAH',
            ])
            ->assertUnprocessable();

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrderId}/status", [
                'status' => 'shipped',
                'carrier' => 'JNT',
                'tracking_number' => 'JP1234567890',
            ])
            ->assertOk()
            ->assertJsonPath('order.shipments.0.carrier', 'JNT')
            ->assertJsonPath('order.shipments.0.tracking_number', 'JP1234567890');
    }
}
