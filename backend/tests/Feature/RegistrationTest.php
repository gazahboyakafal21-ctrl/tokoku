<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_otp_verification_authenticates_the_new_account(): void
    {
        Mail::fake();

        $registration = $this->postJson('/api/register', [
            'name' => 'Pengguna Baru',
            'email' => 'pengguna@example.test',
            'phone' => '081234567890',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertCreated();

        $challengeId = $registration->json('challenge_id');
        $code = null;

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code): bool {
            if ($mail->purpose !== 'registration') {
                return false;
            }

            $code = $mail->code;

            return true;
        });

        $this->assertNotNull($code);

        $response = $this->postJson('/api/registration/verify-email', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertOk()
            ->assertJsonPath('next_step', 'authenticated')
            ->assertJsonPath('user.status', 'active')
            ->assertJsonStructure(['token']);

        $token = $response->json('token');
        $this->assertNotEmpty($token);
        $this->assertNotNull(OtpChallenge::findOrFail($challengeId)->consumed_at);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.email', 'pengguna@example.test');

        Mail::assertSent(OtpCodeMail::class, 1);
    }
}
