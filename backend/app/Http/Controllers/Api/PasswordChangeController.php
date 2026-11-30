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
use Illuminate\Support\Facades\Hash;
use Throwable;

class PasswordChangeController extends Controller
{
    public function requestOtp(
        Request $request,
        OtpService $otpService,
        OtpDeliveryService $delivery
    ): JsonResponse {
        $user = $request->user();

        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Email akun harus terverifikasi untuk mengubah password.',
            ], 403);
        }

        try {
            $challenge = $otpService->issueAndSend(
                userId: $user->id,
                purpose: 'password_change',
                channel: 'email',
                destination: $user->email,
                delivery: $delivery
            );
        } catch (Throwable $exception) {
            report($exception);

            $isCooldown = str_contains(
                strtolower($exception->getMessage()),
                'tunggu'
            );

            return response()->json([
                'message' => $isCooldown
                    ? $exception->getMessage()
                    : 'OTP gagal dikirim. Silakan coba kembali nanti.',
            ], $isCooldown ? 429 : 503);
        }

        return response()->json([
            'message' => 'Kode verifikasi telah dikirim ke email akunmu.',
            'challenge_id' => $challenge->id,
        ], 202);
    }

    public function verifyOtp(
        Request $request,
        OtpService $otpService
    ): JsonResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        $challenge = OtpChallenge::query()
            ->whereKey($validated['challenge_id'])
            ->where('user_id', $user->id)
            ->where('purpose', 'password_change')
            ->where('channel', 'email')
            ->first();

        if (
            ! $challenge ||
            ! hash_equals(
                strtolower((string) $user->email),
                strtolower((string) $challenge->destination)
            )
        ) {
            return response()->json([
                'message' => 'Permintaan perubahan password tidak ditemukan.',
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
            'message' => 'Email berhasil diverifikasi. Silakan masukkan password lama dan password baru.',
            'challenge_id' => $challenge->id,
            'next_step' => 'confirm_password',
        ]);
    }

    public function confirmChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'different:current_password',
            ],
        ]);

        $result = DB::transaction(function () use ($request, $validated) {
            $user = User::query()
                ->whereKey($request->user()->id)
                ->where('status', 'active')
                ->whereNotNull('email_verified_at')
                ->lockForUpdate()
                ->first();

            $challenge = OtpChallenge::query()
                ->whereKey($validated['challenge_id'])
                ->where('user_id', $request->user()->id)
                ->where('purpose', 'password_change')
                ->where('channel', 'email')
                ->whereNotNull('verified_at')
                ->whereNull('proof_used_at')
                ->lockForUpdate()
                ->first();

            if (
                ! $user ||
                ! $challenge ||
                ! hash_equals(
                    strtolower((string) $user->email),
                    strtolower((string) $challenge->destination)
                ) ||
                $challenge->verified_at->lt(now()->subMinutes(15))
            ) {
                return 'invalid_proof';
            }

            if (! Hash::check($validated['current_password'], $user->password)) {
                return 'wrong_password';
            }

            $challenge->forceFill([
                'proof_used_at' => now(),
            ])->save();

            $user->forceFill([
                'password' => $validated['password'],
            ])->save();

            $user->tokens()->delete();

            return 'success';
        });

        if ($result === 'wrong_password') {
            return response()->json([
                'message' => 'Password lama tidak sesuai.',
                'errors' => [
                    'current_password' => ['Password lama tidak sesuai.'],
                ],
            ], 422);
        }

        if ($result !== 'success') {
            return response()->json([
                'message' => 'Verifikasi OTP kedaluwarsa atau sudah digunakan. Silakan ulangi proses.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password berhasil diperbarui. Silakan login kembali.',
            'next_step' => 'login',
        ]);
    }
}
