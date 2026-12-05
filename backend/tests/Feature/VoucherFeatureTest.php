<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Shop;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoucherFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => 'member',
            'status' => 'active',
        ])->save();

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => 'admin',
            'status' => 'active',
        ])->save();

        return $user;
    }

    private function voucher(array $overrides = []): Voucher
    {
        return Voucher::query()->create(array_merge([
            'code' => 'WELCOME50',
            'name' => 'Gratis Ongkir 50%',
            'description' => 'Voucher ongkir khusus pengguna baru.',
            'discount_type' => 'shipping_percent',
            'discount_value' => 50,
            'max_discount_amount' => 20000,
            'max_claims' => 100,
            'new_user_only' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'is_active' => true,
        ], $overrides));
    }

    public function test_new_user_can_claim_shipping_voucher_once(): void
    {
        $user = $this->activeUser();
        $voucher = $this->voucher();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => 'welcome50',
            ])
            ->assertCreated()
            ->assertJsonPath('claim.voucher.code', 'WELCOME50')
            ->assertJsonPath('claim.voucher.discount_value', '50.00');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => 'WELCOME50',
            ])
            ->assertUnprocessable();

        $this->assertSame(
            1,
            VoucherClaim::query()
                ->where('voucher_id', $voucher->id)
                ->where('user_id', $user->id)
                ->count()
        );
    }

    public function test_user_with_paid_order_cannot_claim_new_user_voucher(): void
    {
        $user = $this->activeUser();
        $this->voucher();

        Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'ORD-PAID-TEST',
            'subtotal' => 50000,
            'shipping_total' => 0,
            'discount_total' => 0,
            'grand_total' => 50000,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => 'WELCOME50',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertSame(0, VoucherClaim::count());
    }

    public function test_voucher_claim_quota_is_enforced(): void
    {
        $voucher = $this->voucher(['max_claims' => 1]);
        $firstUser = $this->activeUser();
        $secondUser = $this->activeUser();

        $this->actingAs($firstUser, 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => $voucher->code,
            ])
            ->assertCreated();

        $this->actingAs($secondUser, 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => $voucher->code,
            ])
            ->assertUnprocessable();

        $this->assertSame(1, $voucher->claims()->count());
    }

    public function test_expired_voucher_cannot_be_claimed(): void
    {
        $this->voucher([
            'ends_at' => now()->subMinute(),
        ]);

        $this->actingAs($this->activeUser(), 'sanctum')
            ->postJson('/api/vouchers/claim', [
                'code' => 'WELCOME50',
            ])
            ->assertUnprocessable();

        $this->assertSame(0, VoucherClaim::count());
    }

    public function test_admin_must_configure_limits_before_activating_voucher(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vouchers', [
                'code' => 'welcome50',
                'name' => 'Gratis Ongkir 50%',
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'max_discount_amount',
                'max_claims',
                'ends_at',
            ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vouchers', [
                'code' => 'welcome50',
                'name' => 'Gratis Ongkir 50%',
                'max_discount_amount' => 20000,
                'max_claims' => 100,
                'starts_at' => now()->subMinute()->toISOString(),
                'ends_at' => now()->addDays(30)->toISOString(),
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('voucher.code', 'WELCOME50')
            ->assertJsonPath('voucher.discount_value', '50.00')
            ->assertJsonPath('voucher.is_active', true);
    }

    public function test_non_admin_cannot_manage_vouchers(): void
    {
        $this->actingAs($this->activeUser(), 'sanctum')
            ->getJson('/api/admin/vouchers')
            ->assertForbidden();
    }

    public function test_admin_can_create_filter_and_delete_custom_category_and_shop_vouchers(): void
    {
        $admin = $this->admin();
        $seller = $this->activeUser();
        $shop = Shop::query()->create([
            'user_id' => $seller->id,
            'name' => 'Toko Ticket Test',
            'slug' => 'toko-ticket-test',
            'status' => 'active',
            'province' => 'DKI JAKARTA',
            'city' => 'JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'postal_code' => '10110',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vouchers', [
                'code' => 'prod20k',
                'name' => 'Potongan Produk 20rb',
                'category' => 'product',
                'category_label' => 'Promo Produk',
                'discount_mode' => 'fixed',
                'discount_value' => 20000,
                'min_order_amount' => 50000,
                'max_claims' => 50,
                'new_user_only' => false,
                'starts_at' => now()->subMinute()->toISOString(),
                'ends_at' => now()->addDays(14)->toISOString(),
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('voucher.code', 'PROD20K')
            ->assertJsonPath('voucher.category', 'product')
            ->assertJsonPath('voucher.category_label', 'Promo Produk')
            ->assertJsonPath('voucher.discount_type', 'product_fixed')
            ->assertJsonPath('voucher.new_user_only', false);

        $shopVoucherResponse = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/vouchers', [
                'code' => 'jasa25',
                'name' => 'Potongan Layanan Toko 25%',
                'category' => 'service',
                'discount_mode' => 'percent',
                'discount_value' => 25,
                'max_discount_amount' => 40000,
                'max_claims' => 20,
                'new_user_only' => false,
                'shop_id' => $shop->id,
                'starts_at' => now()->subMinute()->toISOString(),
                'ends_at' => now()->addDays(14)->toISOString(),
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('voucher.shop_id', $shop->id)
            ->assertJsonPath('voucher.discount_type', 'service_percent');

        $shopVoucherId = $shopVoucherResponse->json('voucher.id');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/vouchers?category=service&scope=shop')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'JASA25');

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/admin/vouchers/{$shopVoucherId}")
            ->assertOk();

        $this->assertDatabaseMissing('vouchers', ['id' => $shopVoucherId]);
    }

    public function test_buyer_can_list_available_admin_and_shop_vouchers_and_claim_any_category(): void
    {
        $seller = $this->activeUser();
        $buyer = $this->activeUser();
        $shop = Shop::query()->create([
            'user_id' => $seller->id,
            'name' => 'Toko Berkah',
            'slug' => 'toko-berkah',
            'status' => 'active',
        ]);

        Voucher::query()->create([
            'code' => 'ADMINPROD10',
            'name' => 'Diskon Admin 10%',
            'category' => 'product',
            'discount_type' => 'product_percent',
            'discount_value' => 10,
            'max_discount_amount' => 15000,
            'max_claims' => 50,
            'new_user_only' => false,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'code' => 'BERKAH15K',
            'name' => 'Potongan Toko 15rb',
            'category' => 'all',
            'discount_type' => 'all_fixed',
            'discount_value' => 15000,
            'max_claims' => 50,
            'new_user_only' => false,
            'shop_id' => $shop->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/vouchers/available')
            ->assertOk()
            ->assertJsonCount(2, 'vouchers')
            ->assertJsonFragment(['code' => 'ADMINPROD10', 'source_type' => 'admin', 'source_name' => 'Admin SiToko'])
            ->assertJsonFragment(['code' => 'BERKAH15K', 'source_type' => 'shop', 'source_name' => 'Toko Berkah']);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/vouchers/claim', ['code' => 'BERKAH15K'])
            ->assertCreated()
            ->assertJsonPath('claim.voucher.shop.name', 'Toko Berkah');

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/vouchers/available')
            ->assertOk()
            ->assertJsonFragment(['code' => 'BERKAH15K', 'already_claimed' => true]);
    }

    public function test_product_service_and_service_fee_vouchers_discount_checkout_and_reject_wrong_shop(): void
    {
        $sellerA = $this->activeUser();
        $sellerB = $this->activeUser();
        $buyer = $this->activeUser();

        $shopA = Shop::query()->create([
            'user_id' => $sellerA->id,
            'name' => 'Toko A',
            'slug' => 'toko-a',
            'status' => 'active',
            'province' => 'DKI JAKARTA',
            'city' => 'JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'postal_code' => '10110',
        ]);

        $shopB = Shop::query()->create([
            'user_id' => $sellerB->id,
            'name' => 'Toko B',
            'slug' => 'toko-b',
            'status' => 'active',
        ]);

        $productCat = Category::query()->create([
            'name' => 'Elektronik Voucher Test',
            'slug' => 'elektronik-voucher-test',
            'type' => 'product',
            'is_active' => true,
        ]);

        $serviceCat = Category::query()->create([
            'name' => 'Jasa Voucher Test',
            'slug' => 'jasa-voucher-test',
            'type' => 'service',
            'is_active' => true,
        ]);

        $product = Listing::query()->create([
            'shop_id' => $shopA->id,
            'category_id' => $productCat->id,
            'type' => 'product',
            'title' => 'Headset Wireless',
            'slug' => 'headset-wireless-voucher',
            'description' => 'Produk test voucher.',
            'price' => 100000,
            'status' => 'active',
        ]);
        $product->productDetail()->create([
            'condition' => 'new',
            'stock' => 10,
            'weight_grams' => 500,
            'brand' => 'AudioPro',
        ]);

        $service = Listing::query()->create([
            'shop_id' => $shopA->id,
            'category_id' => $serviceCat->id,
            'type' => 'service',
            'title' => 'Kelas Desain Grafis',
            'slug' => 'kelas-desain-grafis-voucher',
            'description' => 'Layanan test voucher.',
            'price' => 200000,
            'status' => 'active',
        ]);
        $service->serviceDetail()->create([
            'dp_percentage' => 50,
            'estimated_days' => 3,
            'free_revision_limit' => 2,
        ]);

        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Voucher',
            'phone' => '+628123456789',
            'province' => 'DKI JAKARTA',
            'city' => 'JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'subdistrict' => 'GAMBIR',
            'postal_code' => '10110',
            'address_line' => 'Jl. Merdeka 1',
            'is_default' => true,
        ]);

        PlatformSetting::query()->create([
            'setting_key' => 'manual_transfer_account',
            'setting_value' => [
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'PT SiTOKO Nusantara',
            ],
        ]);

        Voucher::query()->create([
            'code' => 'PROD20K',
            'name' => 'Potongan Produk 20rb',
            'category' => 'product',
            'discount_type' => 'product_fixed',
            'discount_value' => 20000,
            'max_claims' => 10,
            'new_user_only' => false,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'code' => 'SERV25',
            'name' => 'Potongan Layanan 25%',
            'category' => 'service',
            'discount_type' => 'service_percent',
            'discount_value' => 25,
            'max_discount_amount' => 30000,
            'max_claims' => 10,
            'new_user_only' => false,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'code' => 'FEEFREE',
            'name' => 'Bebas Biaya Layanan',
            'category' => 'service_fee',
            'discount_type' => 'service_fee_percent',
            'discount_value' => 100,
            'max_discount_amount' => 10000,
            'max_claims' => 10,
            'new_user_only' => false,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'code' => 'ONLYSHOPB',
            'name' => 'Khusus Toko B',
            'category' => 'product',
            'discount_type' => 'product_fixed',
            'discount_value' => 10000,
            'max_claims' => 10,
            'new_user_only' => false,
            'shop_id' => $shopB->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(10),
            'is_active' => true,
        ]);

        $prodClaimId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/vouchers/claim', ['code' => 'PROD20K'])
            ->assertCreated()
            ->json('claim.id');

        $servClaimId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/vouchers/claim', ['code' => 'SERV25'])
            ->assertCreated()
            ->json('claim.id');

        $feeClaimId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/vouchers/claim', ['code' => 'FEEFREE'])
            ->assertCreated()
            ->json('claim.id');

        $wrongShopClaimId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/vouchers/claim', ['code' => 'ONLYSHOPB'])
            ->assertCreated()
            ->json('claim.id');

        // Wrong shop voucher rejected cleanly
        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $product->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shopA->id => 'jne'],
                'voucher_claim_id' => $wrongShopClaimId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('voucher_claim_id');

        // Product fixed voucher reduces grand_total by Rp20.000
        $productOrderRes = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $product->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shopA->id => 'jne'],
                'voucher_claim_id' => $prodClaimId,
            ])
            ->assertCreated()
            ->assertJsonPath('order.voucher_code', 'PROD20K');

        $this->assertSame(20000.0, (float) $productOrderRes->json('order.voucher_discount_total'));

        // Service percentage voucher reduces DP (50% of 200k = 100k -> 25% = 25k)
        $serviceOrderRes = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $service->id,
                'quantity' => 1,
                'payment_method' => 'manual_transfer',
                'voucher_claim_id' => $servClaimId,
            ])
            ->assertCreated()
            ->assertJsonPath('order.voucher_code', 'SERV25');

        $this->assertSame(25000.0, (float) $serviceOrderRes->json('order.voucher_discount_total'));
        $this->assertSame(175000.0, (float) $serviceOrderRes->json('order.grand_total'));

        // Service fee voucher discounts 5% platform fee (5000)
        $feeOrderRes = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $product->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shopA->id => 'jne'],
                'voucher_claim_id' => $feeClaimId,
            ])
            ->assertCreated()
            ->assertJsonPath('order.voucher_code', 'FEEFREE');

        $this->assertSame(5000.0, (float) $feeOrderRes->json('order.voucher_discount_total'));
    }

    public function test_seller_can_create_and_toggle_shop_voucher(): void
    {
        $seller = $this->activeUser();
        $shop = Shop::query()->create([
            'user_id' => $seller->id,
            'name' => 'Toko Seller Mandiri',
            'slug' => 'toko-seller-mandiri',
            'status' => 'active',
        ]);

        $res = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/vouchers', [
                'code' => 'seller10',
                'name' => 'Diskon Toko 10%',
                'category' => 'product',
                'discount_mode' => 'percent',
                'discount_value' => 10,
                'max_discount_amount' => 25000,
                'max_claims' => 30,
                'ends_at' => now()->addDays(10)->toISOString(),
            ])
            ->assertCreated()
            ->assertJsonPath('voucher.code', 'SELLER10')
            ->assertJsonPath('voucher.shop_id', $shop->id);

        $voucherId = $res->json('voucher.id');

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/vouchers/{$voucherId}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('voucher.is_active', false);
    }
}
