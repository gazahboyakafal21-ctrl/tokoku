<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminInsightTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_insights_include_paid_customer_metrics_and_monthly_account_growth(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        $firstCustomer = User::factory()->create(['role' => 'member']);
        $secondCustomer = User::factory()->create(['role' => 'member']);
        $outsidePeriodCustomer = User::factory()->create(['role' => 'member']);

        DB::table('users')->whereIn('id', [
            $firstCustomer->id,
            $secondCustomer->id,
        ])->update(['created_at' => '2026-11-10 12:00:00']);
        DB::table('users')->where('id', $outsidePeriodCustomer->id)
            ->update(['created_at' => '2026-10-10 12:00:00']);

        $now = now();
        DB::table('orders')->insert([
            [
                'user_id' => $firstCustomer->id,
                'order_number' => 'INSIGHT-PAID-1',
                'subtotal' => 50000,
                'grand_total' => 52500,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => '2026-11-12 12:00:00',
                'updated_at' => $now,
            ],
            [
                'user_id' => $firstCustomer->id,
                'order_number' => 'INSIGHT-PAID-2',
                'subtotal' => 25000,
                'grand_total' => 26250,
                'payment_status' => 'paid',
                'status' => 'processing',
                'created_at' => '2026-11-20 12:00:00',
                'updated_at' => $now,
            ],
            [
                'user_id' => $secondCustomer->id,
                'order_number' => 'INSIGHT-UNPAID',
                'subtotal' => 70000,
                'grand_total' => 73500,
                'payment_status' => 'pending',
                'status' => 'pending',
                'created_at' => '2026-11-22 12:00:00',
                'updated_at' => $now,
            ],
            [
                'user_id' => $outsidePeriodCustomer->id,
                'order_number' => 'INSIGHT-OUTSIDE',
                'subtotal' => 100000,
                'grand_total' => 105000,
                'payment_status' => 'paid',
                'status' => 'completed',
                'created_at' => '2026-10-20 12:00:00',
                'updated_at' => $now,
            ],
        ]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/insights?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('overview.paid_order_count', 2)
            ->assertJsonPath('overview.paid_sales_total', 78750)
            ->assertJsonPath('overview.unique_customers', 1)
            ->assertJsonPath('overview.new_accounts', 2);

        $this->assertSame(
            [['period' => '2026-11', 'new_customers' => 2]],
            $response->json('customer_growth')
        );
    }
}
