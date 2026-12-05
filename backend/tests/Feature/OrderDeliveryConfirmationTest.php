<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Order;
use App\Models\SellerPayoutAccount;
use App\Models\SellerWallet;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderDeliveryConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private function activeMember(): User
    {
        return User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_shipped_cod_order_blocks_cancellation_supports_buyer_confirmation_seller_acc_admin_visibility_and_seller_payout(): void
    {
        $seller = $this->activeMember();
        $buyer = $this->activeMember();
        $admin = $this->admin();

        $shop = Shop::query()->create([
            'user_id' => $seller->id,
            'name' => 'Toko Resi & Konfirmasi',
            'slug' => 'toko-resi-konfirmasi',
            'status' => 'active',
            'province' => 'DKI JAKARTA',
            'city' => 'JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'postal_code' => '10110',
        ]);

        SellerPayoutAccount::query()->create([
            'shop_id' => $shop->id,
            'bank_code' => 'bca',
            'account_holder' => 'Seller Konfirmasi',
            'account_number' => '1234567890',
        ]);

        $category = Category::query()->create([
            'name' => 'Elektronik',
            'slug' => 'elektronik-delivery-test',
            'type' => 'product',
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'shop_id' => $shop->id,
            'category_id' => $category->id,
            'type' => 'product',
            'title' => 'Keyboard Mechanical',
            'slug' => 'keyboard-mechanical-test',
            'description' => 'Produk untuk uji pengiriman dan ACC.',
            'price' => 250000,
            'status' => 'active',
        ]);
        $listing->productDetail()->create([
            'condition' => 'new',
            'stock' => 5,
            'weight_grams' => 800,
            'brand' => 'KeyPro',
        ]);

        $address = $buyer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Konfirmasi',
            'phone' => '+628111111111',
            'province' => 'DKI JAKARTA',
            'city' => 'JAKARTA PUSAT',
            'district' => 'GAMBIR',
            'subdistrict' => 'GAMBIR',
            'postal_code' => '10110',
            'address_line' => 'Jl. Kebon Sirih No. 1',
            'is_default' => true,
        ]);

        $checkout = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing->id,
                'quantity' => 1,
                'payment_method' => 'cod',
                'shipping_carriers' => [$shop->id => 'jne'],
            ])
            ->assertCreated();

        $order = Order::query()->findOrFail($checkout->json('order.id'));
        $sellerOrder = $order->sellerOrders()->firstOrFail();

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrder->id}/status", [
                'status' => 'processing',
            ])
            ->assertOk();

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrder->id}/status", [
                'status' => 'shipped',
                'carrier' => 'JNE',
                'tracking_number' => 'JNE-SHIPPED-999',
            ])
            ->assertOk();

        // Buyer order list must reflect progressed status and block cancellation
        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'processing')
            ->assertJsonPath('data.0.can_cancel', false)
            ->assertJsonPath('data.0.seller_orders.0.status', 'shipped');

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(409);

        // Buyer confirms item has arrived / received
        $confirmRes = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/orders/{$order->id}/seller-orders/{$sellerOrder->id}/confirm-receipt")
            ->assertOk()
            ->assertJsonPath('order.seller_orders.0.status', 'shipped');

        $this->assertNotNull($confirmRes->json('order.seller_orders.0.buyer_received_at'));
        $this->assertSame('delivered', $sellerOrder->fresh()->shipments()->firstOrFail()->status);

        // Seller sees buyer confirmation and clicks ACC / Selesaikan
        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrder->id}/status", [
                'status' => 'completed',
            ])
            ->assertOk();

        $freshOrder = $order->fresh();
        $freshSellerOrder = $sellerOrder->fresh();
        $this->assertSame('completed', $freshOrder->status);
        $this->assertSame('paid', $freshOrder->payment_status);
        $this->assertSame('completed', $freshSellerOrder->status);
        $this->assertNotNull($freshSellerOrder->buyer_received_at);
        $this->assertNotNull($freshSellerOrder->seller_accepted_at);
        $this->assertSame(250000.0, (float) SellerWallet::query()->where('shop_id', $shop->id)->value('available_balance'));

        // Admin SiToko sees confirmed completed order & available shop balance
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/payouts')
            ->assertOk()
            ->assertJsonPath('completed_orders.0.seller_order_number', $sellerOrder->seller_order_number)
            ->assertJsonPath('completed_orders.0.shop_name', $shop->name)
            ->assertJsonPath('shops.0.available_balance', 250000);

        // Seller can immediately request payout of the available balance
        $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/payouts', [
                'amount' => 250000,
            ])
            ->assertCreated()
            ->assertJsonPath('withdrawal.amount', 250000);
    }
}
