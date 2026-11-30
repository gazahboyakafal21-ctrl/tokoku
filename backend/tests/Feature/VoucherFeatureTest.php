<?php

namespace Tests\Feature;

use App\Models\Order;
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
}
