<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Services\OtpDeliveryService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function requestEmail(
        Request $request,
        OtpService $otpService,
        OtpDeliveryService $delivery
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower($validated['email']);
        $challengeId = (string) Str::uuid();

        $user = User::query()
            ->where('email', $email)
            ->where('status', 'active')
            ->whereNotNull('email_verified_at')
            ->first();

        if ($user) {
            try {
                $challenge = $otpService->issueAndSend(
                    userId: $user->id,
                    purpose: 'password_recovery',
                    channel: 'email',
                    destination: $user->email,
                    delivery: $delivery
                );

                $challengeId = $challenge->id;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return response()->json([
            'message' => 'Jika akun memenuhi syarat, kode pemulihan akan dikirim ke email terdaftar.',
            'challenge_id' => $challengeId,
        ], 202);
    }

    public function verifyEmail(
        Request $request,
        OtpService $otpService
    ): JsonResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $challenge = OtpChallenge::query()
            ->whereKey($validated['challenge_id'])
            ->where('purpose', 'password_recovery')
            ->where('channel', 'email')
            ->first();

        if (! $challenge) {
            return response()->json([
                'message' => 'Permintaan pemulihan password tidak ditemukan.',
            ], 422);
        }

        $user = User::query()
            ->whereKey($challenge->user_id)
            ->where('status', 'active')
            ->whereNotNull('email_verified_at')
            ->first();

        if (! $user || strtolower($user->email) !== strtolower($challenge->destination)) {
            return response()->json([
                'message' => 'Verifikasi pemulihan tidak dapat diproses.',
            ], 422);
        }

        $result = $otpService->verify(
            challengeId: $challenge->id,
            userId: $user->id,
            code: $validated['code']
        );

        if (! $result['verified']) {
            return response()->json([
                'message' => $result['message'],
                'remaining_attempts' => $result['remaining_attempts'] ?? 0,
            ], 422);
        }

        return response()->json([
            'message' => 'Email berhasil diverifikasi. Silakan buat password baru.',
            'challenge_id' => $challenge->id,
            'next_step' => 'reset_password',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $reset = DB::transaction(function () use ($validated) {
            $challenge = OtpChallenge::query()
                ->whereKey($validated['challenge_id'])
                ->where('purpose', 'password_recovery')
                ->where('channel', 'email')
                ->whereNotNull('verified_at')
                ->whereNull('proof_used_at')
                ->lockForUpdate()
                ->first();

            if (
                ! $challenge ||
                $challenge->verified_at->lt(now()->subMinutes(15))
            ) {
                return false;
            }

            $user = User::query()
                ->whereKey($challenge->user_id)
                ->where('status', 'active')
                ->whereNotNull('email_verified_at')
                ->lockForUpdate()
                ->first();

            if (
                ! $user ||
                strtolower($user->email) !== strtolower($challenge->destination)
            ) {
                return false;
            }

            $challenge->update([
                'proof_used_at' => now(),
            ]);

            // Model User menggunakan hashed cast untuk password.
            $user->forceFill([
                'password' => $validated['password'],
            ])->save();

            // Cabut seluruh token Sanctum lama setelah password berubah.
            $user->tokens()->delete();

            return true;
        });

        if (! $reset) {
            return response()->json([
                'message' => 'Verifikasi sudah kedaluwarsa atau telah digunakan. Silakan ulangi pemulihan password.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password berhasil diperbarui. Silakan login menggunakan password baru.',
            'next_step' => 'login',
        ]);
    }
}
