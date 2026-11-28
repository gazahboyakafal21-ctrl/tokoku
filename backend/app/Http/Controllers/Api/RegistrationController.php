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
use Illuminate\Validation\ValidationException;
use Throwable;

class RegistrationController extends Controller
{
    public function register(
        Request $request,
        OtpService $otpService,
        OtpDeliveryService $delivery
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^(?:\+?62|0)?8[0-9]{7,12}$/',
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $digits = preg_replace('/\D+/', '', $validated['phone']);

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        $phone = '+'.$digits;

        if (
            DB::table('user_profiles')
                ->where('phone', $phone)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'phone' => ['Nomor HP sudah digunakan.'],
            ]);
        }

        try {
            $challengeId = DB::transaction(function () use (
                $validated,
                $phone,
                $otpService,
                $delivery
            ) {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => strtolower($validated['email']),
                    'password' => $validated['password'],
                ]);

                $user->forceFill([
                    'status' => 'pending_verification',
                ])->save();

                $user->profile()->create([
                    'phone' => $phone,
                ]);

                $challenge = $otpService->issueAndSend(
                    userId: $user->id,
                    purpose: 'registration',
                    channel: 'email',
                    destination: $user->email,
                    delivery: $delivery
                );

                return $challenge->id;
            });

            return response()->json([
                'message' => 'Pendaftaran berhasil. Silakan periksa email untuk kode OTP.',
                'challenge_id' => $challengeId,
                'next_step' => 'verify_email',
                'account_status' => 'pending_verification',
            ], 201);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Pendaftaran belum berhasil diproses. Silakan coba kembali.',
            ], 503);
        }
    }

    public function verifyEmail(Request $request, OtpService $otpService): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $challenge = OtpChallenge::query()
            ->whereKey($validated['challenge_id'])
            ->where('purpose', 'registration')
            ->where('channel', 'email')
            ->first();

        if (! $challenge) {
            return response()->json([
                'message' => 'Permintaan verifikasi tidak ditemukan.',
            ], 422);
        }

        $user = User::find($challenge->user_id);

        if (! $user || $user->status !== 'pending_verification') {
            return response()->json([
                'message' => 'Akun tidak dapat diverifikasi.',
            ], 422);
        }

        if (
            strtolower($challenge->destination) !==
            strtolower($user->email)
        ) {
            return response()->json([
                'message' => 'Tujuan verifikasi tidak sesuai dengan akun.',
            ], 422);
        }

        if ($user->email_verified_at) {
            return response()->json([
                'message' => 'Email sudah diverifikasi.',
                'next_step' => 'verify_phone',
            ]);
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

        $user->forceFill([
            'email_verified_at' => now(),
        ])->save();

        $profile = $user->profile;
        if ($profile) {
            $profile->forceFill([
                'phone_verified_at' => now(),
            ])->save();
        }

        if ($user->status === 'pending_verification') {
            $user->forceFill([
                'status' => 'active',
            ])->save();
        }

        $token = $user->createToken('tokoku-api')->plainTextToken;

        return response()->json([
            'message' => 'Email berhasil diverifikasi.',
            'email_verified' => true,
            'phone_verified' => true,
            'account_status' => 'active',
            'next_step' => 'authenticated',
            'user' => $user->fresh(),
            'token' => $token,
        ]);
    }
}
