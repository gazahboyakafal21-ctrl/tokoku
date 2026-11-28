<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function requestRecovery(User $user): array
    {
        Mail::fake();

        $response = $this->postJson('/api/password-recovery/request', [
            'email' => $user->email,
        ])->assertAccepted();

        $challengeId = $response->json('challenge_id');
        $code = null;

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code) {
            if ($mail->purpose !== 'password_recovery') {
                return false;
            }

            $code = $mail->code;
            return true;
        });

        $this->assertNotNull($code);

        return [$challengeId, $code];
    }

    public function test_unknown_email_receives_generic_response_without_sending_mail(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/password-recovery/request', [
            'email' => 'not-registered@example.test',
        ])->assertAccepted()
            ->assertJsonStructure(['message', 'challenge_id']);

        $this->assertNotEmpty($response->json('challenge_id'));
        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_wrong_otp_is_rejected(): void
    {
        $user = User::factory()->create();
        [$challengeId] = $this->requestRecovery($user);

        $this->postJson('/api/password-recovery/verify', [
            'challenge_id' => $challengeId,
            'code' => '000000',
        ])->assertUnprocessable();

        $this->assertSame(1, OtpChallenge::findOrFail($challengeId)->attempt_count);
    }

    public function test_expired_otp_is_rejected(): void
    {
        $user = User::factory()->create();
        [$challengeId, $code] = $this->requestRecovery($user);

        OtpChallenge::findOrFail($challengeId)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/password-recovery/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertUnprocessable();
    }

    public function test_verified_otp_resets_password_and_revokes_all_tokens(): void
    {
        $user = User::factory()->create([
            'password' => 'old-password-123',
        ]);

        $user->createToken('old-session');
        $user->createToken('another-session');

        [$challengeId, $code] = $this->requestRecovery($user);

        $this->postJson('/api/password-recovery/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertOk()
            ->assertJsonPath('next_step', 'reset_password');

        $this->postJson('/api/password-recovery/reset', [
            'challenge_id' => $challengeId,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertOk()
            ->assertJsonPath('next_step', 'login');

        $user->refresh();

        $this->assertTrue(Hash::check('new-password-456', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull(OtpChallenge::findOrFail($challengeId)->proof_used_at);

        $this->postJson('/api/password-recovery/reset', [
            'challenge_id' => $challengeId,
            'password' => 'another-password-789',
            'password_confirmation' => 'another-password-789',
        ])->assertUnprocessable();

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_unverified_email_cannot_start_password_recovery(): void
    {
        $user = User::factory()->unverified()->create();
        Mail::fake();

        $this->postJson('/api/password-recovery/request', [
            'email' => $user->email,
        ])->assertAccepted();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('otp_challenges', 0);
    }
}
