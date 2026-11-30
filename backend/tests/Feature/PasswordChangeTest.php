<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function requestOtp(User $user): array
    {
        $user->forceFill([
            'email_verified_at' => now(),
            'status' => 'active',
        ])->save();

        Mail::fake();

        $response = $this->actingAs($user)
            ->postJson('/api/profile/password/change/request')
            ->assertAccepted();

        $code = null;

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code) {
            if ($mail->purpose !== 'password_change') {
                return false;
            }

            $code = $mail->code;
            return true;
        });

        $this->assertNotNull($code);

        return [$response->json('challenge_id'), $code];
    }

    private function verifyOtp(User $user, string $challengeId, string $code): void
    {
        $this->actingAs($user)
            ->postJson('/api/profile/password/change/verify', [
                'challenge_id' => $challengeId,
                'code' => $code,
            ])
            ->assertOk()
            ->assertJsonPath('next_step', 'confirm_password');
    }

    public function test_authenticated_user_can_change_password_after_email_otp_and_old_password_check(): void
    {
        $user = User::factory()->create([
            'password' => 'old-password-123',
        ]);

        $user->createToken('session-one');
        $user->createToken('session-two');

        [$challengeId, $code] = $this->requestOtp($user);
        $this->verifyOtp($user, $challengeId, $code);

        $this->actingAs($user)
            ->postJson('/api/profile/password/change/confirm', [
                'challenge_id' => $challengeId,
                'current_password' => 'old-password-123',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertOk()
            ->assertJsonPath('next_step', 'login');

        $user->refresh();

        $this->assertTrue(Hash::check('new-password-456', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull(OtpChallenge::findOrFail($challengeId)->proof_used_at);
    }

    public function test_wrong_otp_is_rejected_and_attempt_is_counted(): void
    {
        $user = User::factory()->create();
        [$challengeId] = $this->requestOtp($user);

        $this->actingAs($user)
            ->postJson('/api/profile/password/change/verify', [
                'challenge_id' => $challengeId,
                'code' => '000000',
            ])
            ->assertUnprocessable();

        $this->assertSame(1, OtpChallenge::findOrFail($challengeId)->attempt_count);
    }

    public function test_wrong_old_password_does_not_change_password_or_consume_verified_proof(): void
    {
        $user = User::factory()->create([
            'password' => 'old-password-123',
        ]);

        [$challengeId, $code] = $this->requestOtp($user);
        $this->verifyOtp($user, $challengeId, $code);

        $this->actingAs($user)
            ->postJson('/api/profile/password/change/confirm', [
                'challenge_id' => $challengeId,
                'current_password' => 'incorrect-password',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
        $this->assertNull(OtpChallenge::findOrFail($challengeId)->proof_used_at);
    }

    public function test_expired_verified_otp_proof_cannot_change_password(): void
    {
        $user = User::factory()->create([
            'password' => 'old-password-123',
        ]);

        [$challengeId, $code] = $this->requestOtp($user);
        $this->verifyOtp($user, $challengeId, $code);

        OtpChallenge::findOrFail($challengeId)->update([
            'verified_at' => now()->subMinutes(16),
        ]);

        $this->actingAs($user)
            ->postJson('/api/profile/password/change/confirm', [
                'challenge_id' => $challengeId,
                'current_password' => 'old-password-123',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertUnprocessable();

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_unverified_email_cannot_request_password_change_otp(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();

        $this->actingAs($user)
            ->postJson('/api/profile/password/change/request')
            ->assertForbidden();

        Mail::assertNothingSent();
    }
}
