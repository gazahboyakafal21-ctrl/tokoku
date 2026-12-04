<?php

namespace Tests\Feature;

use App\Models\PaymentGatewayConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentGatewaySecurityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin', 'status' => 'active'])->save();

        return $user;
    }

    public function test_non_admin_cannot_access_gateway_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/admin/payment-gateways')
            ->assertForbidden();
    }

    public function test_gateway_secret_is_never_returned_and_is_encrypted(): void
    {
        $this->actingAs($this->admin());

        $secret = 'secret-test-value';

        $response = $this->postJson('/api/admin/payment-gateways', [
            'provider' => 'xendit',
            'display_name' => 'Xendit',
            'credentials' => ['secret_key' => $secret],
        ]);

        $response->assertCreated()
            ->assertJsonPath('gateway.credentials_configured', true)
            ->assertJsonMissing(['secret_key' => $secret]);

        $gateway = PaymentGatewayConfig::firstOrFail();

        $this->assertNotSame($secret, $gateway->getRawOriginal('credentials'));
        $this->assertSame($secret, $gateway->credentials['secret_key']);
    }

    public function test_gateway_without_credentials_cannot_be_activated(): void
    {
        $this->actingAs($this->admin());

        $gateway = PaymentGatewayConfig::create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'environment' => 'sandbox',
            'credentials' => [],
            'is_active' => false,
        ]);

        $this->putJson("/api/admin/payment-gateways/{$gateway->id}", [
            'is_active' => true,
        ])->assertUnprocessable();

        $this->assertFalse($gateway->fresh()->is_active);
    }

    public function test_midtrans_requires_both_snap_keys_to_be_configured(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson('/api/admin/payment-gateways', [
                'provider' => 'midtrans',
                'display_name' => 'Midtrans',
                'credentials' => ['secret_key' => 'test-secret'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Midtrans memerlukan field server_key dan client_key.');

        $gateway = PaymentGatewayConfig::create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'environment' => 'sandbox',
            'credentials' => ['secret_key' => 'test-secret'],
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->putJson("/api/admin/payment-gateways/{$gateway->id}", [
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Midtrans tidak dapat diaktifkan sebelum Server Key dan Client Key disimpan.'
            );

        $this->assertFalse($gateway->fresh()->is_active);
    }

    public function test_gateway_list_reports_midtrans_server_key_status_without_exposing_it(): void
    {
        $this->actingAs($this->admin());

        PaymentGatewayConfig::create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'environment' => 'sandbox',
            'credentials' => [
                'server_key' => 'test-server-key',
                'client_key' => 'test-client-key',
            ],
            'is_active' => false,
        ]);

        $this->getJson('/api/admin/payment-gateways')
            ->assertOk()
            ->assertJsonPath('gateways.0.server_key_configured', true)
            ->assertJsonPath('gateways.0.client_key_configured', true)
            ->assertJsonMissing(['server_key' => 'test-server-key']);
    }

    public function test_environment_change_deactivates_gateway_and_resets_test_status(): void
    {
        $this->actingAs($this->admin());

        $gateway = PaymentGatewayConfig::create([
            'provider' => 'tripay',
            'display_name' => 'Tripay',
            'environment' => 'sandbox',
            'credentials' => ['api_key' => 'test-key'],
            'is_active' => true,
            'connection_status' => 'connected',
            'last_tested_at' => now(),
        ]);

        $this->putJson("/api/admin/payment-gateways/{$gateway->id}", [
            'environment' => 'production',
        ])->assertOk();

        $gateway->refresh();

        $this->assertFalse($gateway->is_active);
        $this->assertSame('not_tested', $gateway->connection_status);
        $this->assertNull($gateway->last_tested_at);
    }
}
