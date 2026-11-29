<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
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

        $verifiedUser = \App\Models\User::query()
            ->with('profile')
            ->where('email', 'pengguna@example.test')
            ->firstOrFail();

        $this->assertNotNull($verifiedUser->email_verified_at);
        $this->assertNull($verifiedUser->profile->phone_verified_at);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.email', 'pengguna@example.test');

        Mail::assertSent(OtpCodeMail::class, 1);
    }


    public function test_pending_account_can_resume_registration_through_login(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Pengguna Pending',
            'email' => 'pending@example.test',
            'phone' => '081234567890',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertCreated();

        $this->travel(61)->seconds();

        $response = $this->postJson('/api/login', [
            'email' => 'pending@example.test',
            'password' => 'password-123',
        ])->assertOk()
            ->assertJsonPath('next_step', 'verify_registration_email')
            ->assertJsonPath('account_status', 'pending_verification')
            ->assertJsonPath('token', null)
            ->assertJsonStructure(['challenge_id']);

        $challenge = OtpChallenge::findOrFail(
            $response->json('challenge_id')
        );

        $this->assertSame('registration', $challenge->purpose);
        $this->assertSame('email', $challenge->channel);
        Mail::assertSent(OtpCodeMail::class, 2);
    }

    public function test_registration_otp_resend_obeys_cooldown(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Pengguna Resend',
            'email' => 'resend@example.test',
            'phone' => '081234567890',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ])->assertCreated();

        $payload = ['email' => 'resend@example.test'];

        $this->postJson('/api/registration/resend-email', $payload)
            ->assertStatus(429);

        Mail::assertSent(OtpCodeMail::class, 1);

        $this->travel(61)->seconds();

        $response = $this->postJson(
            '/api/registration/resend-email',
            $payload
        )->assertOk()->assertJsonStructure(['challenge_id']);

        $challenge = OtpChallenge::findOrFail(
            $response->json('challenge_id')
        );

        $this->assertSame('registration', $challenge->purpose);
        Mail::assertSent(OtpCodeMail::class, 2);
    }

}
