<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProtectedRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_profile_or_seller_routes(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();
        $this->getJson('/api/seller/shop')->assertUnauthorized();
        $this->getJson('/api/admin/shops')->assertUnauthorized();
        $this->getJson('/api/messages/conversations')->assertUnauthorized();
    }

    public function test_member_cannot_access_admin_routes(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/admin/shops')
            ->assertForbidden();
    }

    public function test_suspended_member_cannot_access_member_routes(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'suspended',
        ]);
        $reason = 'Akun sedang ditinjau oleh administrator.';
        $user->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ])->save();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/profile')
            ->assertForbidden()
            ->assertJsonPath('suspension_reason', $reason);

        $this->actingAs($user, 'sanctum')->getJson('/api/cart')->assertForbidden();
        $this->actingAs($user, 'sanctum')->postJson('/api/orders/checkout')->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson('/api/messages/conversations')->assertForbidden();
    }

    public function test_suspended_member_login_displays_the_admin_reason(): void
    {
        $reason = 'Akun perlu memberikan informasi verifikasi tambahan.';
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('account_status', 'suspended')
            ->assertJsonPath('suspension_reason', $reason)
            ->assertJsonPath('appeal_submitted', false);

        $this->postJson('/api/suspension-appeals/account', [
            'email' => $user->email,
            'password' => 'wrong-password',
            'message' => 'Saya ingin menjelaskan situasi akun saya.',
        ])->assertUnauthorized();

        $this->postJson('/api/suspension-appeals/account', [
            'email' => $user->email,
            'password' => 'password',
            'message' => 'Saya ingin menjelaskan situasi akun saya secara lengkap.',
        ])
            ->assertCreated()
            ->assertJsonPath('appeal_submitted', true);

        $this->postJson('/api/suspension-appeals/account', [
            'email' => $user->email,
            'password' => 'password',
            'message' => 'Saya ingin menjelaskan situasi akun saya secara lengkap.',
        ])
            ->assertConflict()
            ->assertJsonPath('appeal_submitted', true);

        $this->assertDatabaseHas('suspension_appeals', [
            'user_id' => $user->id,
            'target_type' => 'user',
            'suspension_reason' => $reason,
            'status' => 'submitted',
        ]);
    }

    public function test_restoring_a_suspended_member_resolves_the_pending_account_appeal(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => 'Perlu peninjauan administrator.',
        ]);
        $user->suspensionAppeals()->create([
            'target_type' => 'user',
            'suspension_reason' => 'Perlu peninjauan administrator.',
            'message' => 'Saya telah memperbarui informasi akun dan meminta peninjauan kembali.',
            'status' => 'submitted',
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/moderation/users/{$user->id}/restore")
            ->assertOk();

        $this->assertDatabaseHas('suspension_appeals', [
            'user_id' => $user->id,
            'target_type' => 'user',
            'status' => 'resolved',
        ]);
    }

    public function test_seller_creation_requires_complete_address(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $user->profile()->create([
            'phone' => '+628123456789',
        ]);
        $user->profile->forceFill(['phone_verified_at' => now()])->save();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/shop', [
                'name' => 'Toko Lengkap',
                'slug' => 'toko-lengkap',
                'province' => 'JAWA BARAT',
                'city' => 'KOTA SERANG',
                'district' => 'SERANG',
                'subdistrict' => 'CIPARE',
                'postal_code' => '42111',
                'address_line' => 'Jl. Contoh No. 12',
                'payout_bank_code' => 'bca',
                'payout_account_holder' => 'Pemilik Toko',
                'payout_account_number' => '1234567890',
            ])
            ->assertCreated()
            ->assertJsonPath('shop.province', 'JAWA BARAT')
            ->assertJsonPath('shop.postal_code', '42111')
            ->assertJsonPath('payout_account.bank_code', 'bca')
            ->assertJsonPath('payout_account.masked_account_number', '******7890');

        $this->assertDatabaseHas('shops', [
            'user_id' => $user->id,
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
        ]);
        $payoutAccount = $user->shop->payoutAccount;
        $this->assertSame('1234567890', $payoutAccount->account_number);
        $this->assertStringNotContainsString('1234567890', $payoutAccount->getRawOriginal('account_number'));
    }

    public function test_seller_can_create_shop_with_gopay_payout_details(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $user->profile()->create([
            'phone' => '+628123456789',
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/shop', [
                'name' => 'Toko GoPay',
                'slug' => 'toko-gopay',
                'province' => 'JAWA BARAT',
                'city' => 'KOTA SERANG',
                'district' => 'SERANG',
                'subdistrict' => 'CIPARE',
                'postal_code' => '42111',
                'address_line' => 'Jl. Contoh No. 12',
                'payout_bank_code' => 'gopay',
                'payout_account_holder' => 'Pemilik GoPay',
                'payout_account_number' => '081234567890',
            ])
            ->assertCreated()
            ->assertJsonPath('payout_account.bank_code', 'gopay')
            ->assertJsonPath('payout_account.masked_account_number', '********7890');
    }

    public function test_seller_creation_rejects_incomplete_address(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $user->profile()->create([
            'phone' => '+628123456789',
        ]);
        $user->profile->forceFill(['phone_verified_at' => now()])->save();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/seller/shop', [
                'name' => 'Toko Tidak Lengkap',
                'slug' => 'toko-tidak-lengkap',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'province',
                'city',
                'district',
                'subdistrict',
                'postal_code',
                'address_line',
            ]);
    }

    public function test_profile_can_update_phone_as_contact_without_sms(): void
    {
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $user->profile()->create(['phone' => '+628111111111']);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/profile/phone', ['phone' => '081234567890'])
            ->assertOk()
            ->assertJsonPath('phone', '+6281234567890');

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'phone' => '+6281234567890',
        ]);
    }

    public function test_member_can_upload_and_remove_profile_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/profile/avatar', [
                'avatar' => UploadedFile::fake()->createWithContent(
                    'profile.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r9sAAAAASUVORK5CYII='),
                ),
            ]);

        $path = $response->json('profile.avatar_path');
        $response->assertOk()
            ->assertJsonPath('message', 'Foto profil berhasil diperbarui.')
            ->assertJsonPath('profile.avatar_path', $path);

        $this->assertNotEmpty($path);

        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'avatar_path' => $path,
        ]);

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/profile/avatar')
            ->assertOk()
            ->assertJsonPath('avatar_url', null);

        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'avatar_path' => null,
        ]);
    }

    public function test_profile_avatar_rejects_non_image_files(): void
    {
        Storage::fake('public');
        $user = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')
            ->post('/api/profile/avatar', [
                'avatar' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }
}
