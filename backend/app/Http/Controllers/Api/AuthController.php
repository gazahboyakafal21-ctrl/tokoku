<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Services\OtpDeliveryService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

class AuthController extends Controller
{
    public function login(
        Request $request,
        OtpService $otpService,
        OtpDeliveryService $delivery
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'channel' => ['sometimes', 'in:email'],
        ]);

        $channel = $validated['channel'] ?? 'email';

        $user = User::query()
            ->where('email', strtolower($validated['email']))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        if ($user->status === 'suspended') {
            return response()->json([
                'message' => 'Akun ditangguhkan oleh administrator.',
                'account_status' => 'suspended',
                'suspension_reason' => $user->suspension_reason,
                'appeal_submitted' => $user->suspensionAppeals()
                    ->where('target_type', 'user')
                    ->where('status', 'submitted')
                    ->exists(),
            ], 403);
        }

        if (
            $user->status === 'pending_verification' &&
            ! $user->email_verified_at
        ) {
            try {
                $challenge = $otpService->issueAndSend(
                    userId: $user->id,
                    purpose: 'registration',
                    channel: 'email',
                    destination: $user->email,
                    delivery: $delivery
                );

                return response()->json([
                    'message' => 'Akun belum diverifikasi. Kode OTP registrasi telah dikirim ke email.',
                    'challenge_id' => $challenge->id,
                    'next_step' => 'verify_registration_email',
                    'account_status' => 'pending_verification',
                    'token' => null,
                ]);
            } catch (Throwable $exception) {
                $reason = strtolower($exception->getMessage());

                if (
                    str_contains($reason, 'cooldown') ||
                    str_contains($reason, 'resend') ||
                    str_contains($reason, 'tunggu') ||
                    str_contains($reason, '60 detik')
                ) {
                    return response()->json([
                        'message' => 'Kode OTP baru saja dikirim. Tunggu 60 detik sebelum meminta kode berikutnya.',
                        'next_step' => 'verify_registration_email',
                    ], 429);
                }

                report($exception);

                return response()->json([
                    'message' => 'OTP belum dapat dikirim. Silakan coba kembali nanti.',
                ], 503);
            }
        }

        if ($user->status !== 'active') {
            return response()->json([
                'message' => 'Akun belum aktif atau belum menyelesaikan verifikasi.',
                'next_step' => 'verify_account',
            ], 403);
        }

        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Email belum diverifikasi.',
                'next_step' => 'verify_email',
            ], 403);
        }

        $profile = $user->profile;

        if (! $profile || ! $profile->phone) {
            return response()->json([
                'message' => 'Nomor HP belum tersedia pada akun.',
                'next_step' => 'verify_account',
            ], 403);
        }

        $destination = $user->email;

        try {
            $challenge = $otpService->issueAndSend(
                userId: $user->id,
                purpose: 'login',
                channel: $channel,
                destination: $destination,
                delivery: $delivery
            );

            return response()->json([
                'message' => 'Kode OTP login telah dikirim ke email.',
                'challenge_id' => $challenge->id,
                'channel' => $channel,
                'next_step' => 'verify_login_otp',
                'token' => null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'OTP belum dapat dikirim. Tunggu sebentar lalu coba kembali.',
            ], 503);
        }
    }

    public function verifyLoginOtp(
        Request $request,
        OtpService $otpService
    ): JsonResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $challenge = OtpChallenge::query()
            ->whereKey($validated['challenge_id'])
            ->where('purpose', 'login')
            ->where('channel', 'email')
            ->first();

        if (! $challenge) {
            return response()->json([
                'message' => 'Permintaan OTP login tidak ditemukan.',
            ], 422);
        }

        $user = User::query()->find($challenge->user_id);

        if ($user?->status === 'suspended') {
            return response()->json([
                'message' => 'Akun ditangguhkan oleh administrator.',
                'account_status' => 'suspended',
                'suspension_reason' => $user->suspension_reason,
                'appeal_submitted' => $user->suspensionAppeals()
                    ->where('target_type', 'user')
                    ->where('status', 'submitted')
                    ->exists(),
            ], 403);
        }

        if (! $user || $user->status !== 'active') {
            return response()->json([
                'message' => 'Akun tidak dapat digunakan untuk login.',
            ], 403);
        }

        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Email belum diverifikasi.',
                'next_step' => 'verify_email',
            ], 403);
        }

        $profile = $user->profile;

        if (! $profile || ! $profile->phone) {
            return response()->json([
                'message' => 'Nomor HP belum tersedia pada akun.',
                'next_step' => 'verify_account',
            ], 403);
        }

        $destinationMatches = strtolower($user->email) ===
            strtolower($challenge->destination);

        if (! $destinationMatches) {
            return response()->json([
                'message' => 'Tujuan OTP tidak sesuai dengan data akun.',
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

        $token = $user->createToken('tokoku-api')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'user' => $user->fresh(),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }
}
