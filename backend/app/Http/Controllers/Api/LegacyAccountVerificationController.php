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
use Throwable;

class LegacyAccountVerificationController extends Controller
{
    public function requestEmail(
        Request $request,
        OtpService $otpService,
        OtpDeliveryService $delivery
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $user = User::query()
                ->where('email', strtolower($validated['email']))
                ->where('status', 'active')
                ->first();

            if ($user && ! $user->email_verified_at) {
                $otpService->issueAndSend(
                    userId: $user->id,
                    purpose: 'email_verify',
                    channel: 'email',
                    destination: $user->email,
                    delivery: $delivery
                );
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'message' => 'Jika akun memenuhi syarat, kode verifikasi akan dikirim ke email terdaftar. Periksa juga folder Spam.',
        ], 202);
    }

    public function confirmEmail(
        Request $request,
        OtpService $otpService
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = User::query()
            ->where('email', strtolower($validated['email']))
            ->where('status', 'active')
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'Verifikasi tidak dapat diproses. Periksa data dan coba kembali.',
            ], 422);
        }

        if ($user->email_verified_at) {
            return response()->json([
                'message' => 'Email sudah terverifikasi.',
                'email_verified' => true,
            ]);
        }

        $challenge = OtpChallenge::query()
            ->where('user_id', $user->id)
            ->where('purpose', 'email_verify')
            ->where('channel', 'email')
            ->where('destination', $user->email)
            ->latest('created_at')
            ->first();

        if (! $challenge) {
            return response()->json([
                'message' => 'Verifikasi tidak dapat diproses. Minta kode OTP terlebih dahulu.',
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

        DB::transaction(function () use ($user) {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedUser->email_verified_at) {
                $lockedUser->forceFill([
                    'email_verified_at' => now(),
                ])->save();
            }

            $profile = $lockedUser->profile()->lockForUpdate()->first();
            if ($profile?->phone) {
                $profile->forceFill([
                    'phone_verified_at' => now(),
                ])->save();
            }

            if ($lockedUser->status === 'pending_verification') {
                $lockedUser->forceFill([
                    'status' => 'active',
                ])->save();
            }
        });

        return response()->json([
            'message' => 'Email akun lama berhasil diverifikasi.',
            'email_verified' => true,
            'email_challenge_id' => $challenge->id,
            'phone_verified' => $user->profile?->phone !== null,
            'account_status' => 'active',
            'next_step' => 'login',
            'token' => null,
        ]);
    }
}
