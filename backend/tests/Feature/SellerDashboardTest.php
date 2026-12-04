<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createSeller(): array
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => 'active', 'role' => 'member'])->save();

        $user->profile()->create([
            'phone' => '+628'.random_int(100000000, 999999999),
            'phone_verified_at' => now(),
        ]);

        $shop = $user->shop()->create([
            'name' => 'Toko Pengujian',
            'slug' => 'toko-'.Str::lower(Str::random(10)),
            'description' => 'Toko untuk pengujian insight',
            'status' => 'active',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Pengujian',
        ]);

        return [$user, $shop];
    }

    private function createSellerOrder(
        User $buyer,
        Shop $shop,
        string $status,
        float $total
    ): int {
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $buyer->id,
            'order_number' => 'ORD-'.Str::upper(Str::random(12)),
            'subtotal' => $total,
            'grand_total' => $total,
            'payment_status' => 'paid',
            'status' => 'processing',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('seller_orders')->insertGetId([
            'order_id' => $orderId,
            'shop_id' => $shop->id,
            'seller_user_id' => $shop->user_id,
            'seller_order_number' => 'SELLER-'.Str::upper(Str::random(12)),
            'shop_name' => $shop->name,
            'subtotal' => $total,
            'total_amount' => $total,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function addItem(int $sellerOrderId, string $title, int $quantity, float $subtotal): void
    {
        DB::table('order_items')->insert([
            'seller_order_id' => $sellerOrderId,
            'listing_id' => null,
            'listing_type' => 'product',
            'listing_title' => $title,
            'quantity' => $quantity,
            'unit_price' => $subtotal / $quantity,
            'subtotal' => $subtotal,
            'attributes' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_active_shop_owner_can_send_heartbeat_and_public_status_hides_timestamp(): void
    {
        [$owner, $shop] = $this->createSeller();

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/seller/shop/heartbeat')
            ->assertOk()
            ->assertJsonPath('online', true);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/seller/shop/heartbeat')
            ->assertOk()
            ->assertJsonPath('online', true);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/seller/shop/heartbeat')
            ->assertOk()
            ->assertJsonPath('online', true);

        $this->assertNotNull($shop->fresh()->owner_last_seen_at);

        $publicResponse = $this->getJson('/api/catalog/shops')
            ->assertOk();

        $publicShop = collect($publicResponse->json('shops'))
            ->firstWhere('id', $shop->id);

        $this->assertNotNull($publicShop);
        $this->assertTrue((bool) $publicShop['is_online']);
        $this->assertArrayNotHasKey('owner_last_seen_at', $publicShop);
    }

    public function test_account_without_shop_cannot_mark_any_shop_online(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => 'active'])->save();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/shop/heartbeat')
            ->assertOk()
            ->assertJsonPath('online', false);
    }

    public function test_insights_are_scoped_to_owner_and_exclude_cancelled_orders_and_wallet_debits(): void
    {
        [$owner, $shop] = $this->createSeller();
        [, $otherShop] = $this->createSeller();
        $buyer = User::factory()->create();

        $completedOrder = $this->createSellerOrder($buyer, $shop, 'completed', 150000);
        $processingOrder = $this->createSellerOrder($buyer, $shop, 'processing', 50000);
        $cancelledOrder = $this->createSellerOrder($buyer, $shop, 'cancelled', 90000);
        $otherShopOrder = $this->createSellerOrder($buyer, $otherShop, 'completed', 700000);

        $this->addItem($completedOrder, 'Kamera', 2, 100000);
        $this->addItem($processingOrder, 'Kabel', 1, 50000);
        $this->addItem($cancelledOrder, 'Pesanan batal', 9, 90000);
        $this->addItem($otherShopOrder, 'Produk toko lain', 7, 700000);

        $walletId = DB::table('seller_wallets')->insertGetId([
            'shop_id' => $shop->id,
            'pending_balance' => 0,
            'available_balance' => 90000,
            'currency' => 'IDR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('seller_ledger_entries')->insert([
            [
                'wallet_id' => $walletId,
                'seller_order_id' => $completedOrder,
                'entry_type' => 'seller_order_settlement',
                'balance_bucket' => 'available',
                'direction' => 'credit',
                'amount' => 120000,
                'balance_after' => 120000,
                'source_type' => 'seller_order',
                'source_id' => (string) $completedOrder,
                'idempotency_key' => 'test-settlement-'.Str::random(12),
                'description' => 'Settlement test',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'wallet_id' => $walletId,
                'seller_order_id' => null,
                'entry_type' => 'withdrawal_debit',
                'balance_bucket' => 'available',
                'direction' => 'debit',
                'amount' => 30000,
                'balance_after' => 90000,
                'source_type' => 'withdrawal',
                'source_id' => 'test-withdrawal',
                'idempotency_key' => 'test-withdrawal-'.Str::random(12),
                'description' => 'Withdrawal test',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/seller/insights')
            ->assertOk()
            ->assertJsonPath('sales.paid_order_count', 2)
            ->assertJsonPath('sales.paid_sales_total', 200000)
            ->assertJsonPath('sales.items_sold', 3)
            ->assertJsonPath('sales.completed_order_count', 1)
            ->assertJsonPath('income.settled_total', 120000)
            ->assertJsonPath('income.available_balance', 90000);

        $this->assertCount(2, $response->json('top_items'));
        $this->assertSame(
            ['Kamera', 'Kabel'],
            collect($response->json('top_items'))->pluck('listing_title')->all()
        );
    }

    public function test_account_without_shop_cannot_access_seller_insights(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => 'active'])->save();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/seller/insights')
            ->assertForbidden();
    }

    public function test_seller_can_hide_only_pending_or_cancelled_orders_from_their_order_history(): void
    {
        [$owner, $shop] = $this->createSeller();
        [, $otherShop] = $this->createSeller();
        $buyer = User::factory()->create();
        $pendingOrderId = $this->createSellerOrder($buyer, $shop, 'pending', 25000);
        $cancelledOrderId = $this->createSellerOrder($buyer, $shop, 'cancelled', 30000);
        $processingOrderId = $this->createSellerOrder($buyer, $shop, 'processing', 40000);
        $otherShopOrderId = $this->createSellerOrder($buyer, $otherShop, 'pending', 50000);

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/seller/orders/{$pendingOrderId}")
            ->assertOk()
            ->assertJsonPath('message', 'Riwayat pesanan berhasil dihapus.');

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/seller/orders/{$cancelledOrderId}")
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/seller/orders/{$processingOrderId}")
            ->assertUnprocessable();

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/seller/orders/{$otherShopOrderId}")
            ->assertNotFound();

        $this->assertDatabaseHas('seller_orders', [
            'id' => $pendingOrderId,
        ]);
        $this->assertNotNull(DB::table('seller_orders')->where('id', $pendingOrderId)->value('seller_hidden_at'));
        $this->assertNotNull(DB::table('seller_orders')->where('id', $cancelledOrderId)->value('seller_hidden_at'));

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/seller/orders')
            ->assertOk();

        $visibleOrderIds = collect($response->json('data'))->pluck('id')->all();
        $this->assertNotContains($pendingOrderId, $visibleOrderIds);
        $this->assertNotContains($cancelledOrderId, $visibleOrderIds);
        $this->assertContains($processingOrderId, $visibleOrderIds);
        $this->assertArrayNotHasKey('seller_hidden_at', $response->json('data.0'));
    }
}
