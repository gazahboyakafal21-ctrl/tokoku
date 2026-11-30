<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use App\Services\CheckoutVoucherResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CheckoutVoucherResolverTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $voucher = Voucher::query()->create([
            'code' => 'ONGKIR50',
            'name' => 'Gratis Ongkir 50%',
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
            'user_id' => $user->id,
            'claimed_at' => now(),
            'discount_amount' => 0,
        ]);

        return [$user, $voucher, $claim];
    }

    public function test_discount_is_limited_by_admin_cap(): void
    {
        [$user, , $claim] = $this->fixture();

        $result = app(CheckoutVoucherResolver::class)->resolve(
            $claim->id,
            $user->id,
            20000
        );

        $this->assertSame(20000, $result['shipping_amount']);
        $this->assertSame(5000, $result['discount_amount']);
        $this->assertSame('ONGKIR50', $result['code']);
    }

    public function test_claim_cannot_be_used_by_another_user(): void
    {
        [$user, , $claim] = $this->fixture();
        $otherUser = User::factory()->create();

        $this->expectException(ValidationException::class);

        app(CheckoutVoucherResolver::class)->resolve(
            $claim->id,
            $otherUser->id,
            20000
        );
    }

    public function test_new_user_voucher_rejects_user_with_paid_order(): void
    {
        [$user, , $claim] = $this->fixture();

        $user->orders()->create([
            'order_number' => 'PAID-'.Str::upper(Str::random(10)),
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        $this->expectException(ValidationException::class);

        app(CheckoutVoucherResolver::class)->resolve(
            $claim->id,
            $user->id,
            20000
        );
    }

    public function test_claim_is_reserved_then_marked_used(): void
    {
        [$user, , $claim] = $this->fixture();
        $resolver = app(CheckoutVoucherResolver::class);

        $reservation = $resolver->resolve(
            $claim->id,
            $user->id,
            20000
        );

        $order = $user->orders()->create([
            'order_number' => 'TEST-'.Str::upper(Str::random(10)),
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);

        $resolver->reserve($reservation, $order);

        $this->assertDatabaseHas('voucher_claims', [
            'id' => $claim->id,
            'used_order_id' => $order->id,
            'used_at' => null,
            'shipping_amount' => 20000,
            'discount_amount' => 5000,
        ]);

        $resolver->markUsedForOrder($order->id);

        $this->assertNotNull($claim->fresh()->used_at);
    }

    public function test_unpaid_order_reservation_can_be_released(): void
    {
        [$user, , $claim] = $this->fixture();
        $resolver = app(CheckoutVoucherResolver::class);

        $reservation = $resolver->resolve(
            $claim->id,
            $user->id,
            20000
        );

        $order = $user->orders()->create([
            'order_number' => 'TEST-'.Str::upper(Str::random(10)),
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);

        $resolver->reserve($reservation, $order);
        $resolver->releaseForOrder($order->id);

        $this->assertDatabaseHas('voucher_claims', [
            'id' => $claim->id,
            'used_order_id' => null,
            'used_at' => null,
            'discount_amount' => 0,
        ]);
    }

    public function test_voucher_cannot_discount_more_than_available_shipping(): void
    {
        [$user, , $claim] = $this->fixture();

        $this->expectException(ValidationException::class);

        app(CheckoutVoucherResolver::class)->resolve(
            $claim->id,
            $user->id,
            0
        );
    }
}
