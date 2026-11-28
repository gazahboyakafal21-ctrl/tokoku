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

class PhoneRecoveryController extends Controller
{
    private function normalizePhone(string $phone): ?string
    {
        $phone = preg_replace('/[\s().-]+/', '', trim($phone));

        if (! is_string($phone) || $phone === '') {
            return null;
        }

        if (str_starts_with($phone, '+62')) {
            $digits = substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $digits = $phone;
        } elseif (str_starts_with($phone, '0')) {
            $digits = '62'.substr($phone, 1);
        } else {
            return null;
        }

        return preg_match('/^62[0-9]{8,13}$/', $digits)
            ? '+'.$digits
            : null;
    }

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
                    purpose: 'phone_recovery_email',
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

    public function confirmEmail(
        Request $request,
        OtpService $otpService
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $user = User::query()
            ->where('email', strtolower($validated['email']))
            ->where('status', 'active')
            ->whereNotNull('email_verified_at')
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'Verifikasi pemulihan tidak dapat diproses.',
            ], 422);
        }

        $challenge = OtpChallenge::query()
            ->whereKey($validated['challenge_id'])
            ->where('user_id', $user->id)
            ->where('purpose', 'phone_recovery_email')
            ->where('channel', 'email')
            ->where('destination', $user->email)
            ->first();

        if (! $challenge) {
            return response()->json([
                'message' => 'Minta kode pemulihan email terlebih dahulu.',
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
            'message' => 'Email berhasil diverifikasi untuk pemulihan nomor.',
            'email_challenge_id' => $challenge->id,
            'next_step' => 'enter_new_phone',
        ]);
    }

    public function request(
        Request $request
    ): JsonResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'email_challenge_id' => ['required', 'uuid'],
            'new_phone' => ['required', 'string', 'max:30'],
        ]);

        $email = strtolower($validated['email']);
        $newPhone = $this->normalizePhone($validated['new_phone']);

        if (! $newPhone) {
            return response()->json([
                'message' => 'Format nomor HP tidak valid.',
            ], 422);
        }

        $user = User::query()
            ->where('email', $email)
            ->where('status', 'active')
            ->with('profile')
            ->first();

        if (! $user || ! $user->email_verified_at) {
            return response()->json([
                'message' => 'Akun belum memenuhi syarat pemulihan nomor.',
            ], 422);
        }

        if (DB::table('user_profiles')->where('phone', $newPhone)->exists()) {
            return response()->json([
                'message' => 'Nomor HP tersebut sudah digunakan akun lain.',
            ], 422);
        }

        $proofId = $validated['email_challenge_id'];

        $reserved = DB::transaction(function () use ($proofId, $user) {
            $proof = OtpChallenge::query()
                ->whereKey($proofId)
                ->where('user_id', $user->id)
                ->where('purpose', 'phone_recovery_email')
                ->where('channel', 'email')
                ->where('destination', $user->email)
                ->whereNotNull('verified_at')
                ->whereNull('proof_used_at')
                ->lockForUpdate()
                ->first();

            if (! $proof || $proof->verified_at->lt(now()->subMinutes(15))) {
                return false;
            }

            $proof->update(['proof_used_at' => now()]);

            return true;
        });

        if (! $reserved) {
            return response()->json([
                'message' => 'Verifikasi email perlu dilakukan kembali.',
                'next_step' => 'verify_email',
            ], 422);
        }

        DB::transaction(function () use ($user, $newPhone) {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $profile = $lockedUser->profile()->lockForUpdate()->firstOrNew();
            $profile->forceFill([
                'phone' => $newPhone,
                'phone_verified_at' => now(),
            ])->save();
        });

        return response()->json([
            'message' => 'Nomor HP kontak berhasil diperbarui.',
            'phone' => $newPhone,
            'phone_verified' => true,
            'next_step' => 'login',
        ]);
    }

    public function confirm(
        Request $request
    ): JsonResponse {
        return response()->json([
            'message' => 'Endpoint verifikasi SMS sudah dinonaktifkan. Gunakan verifikasi melalui email.',
        ], 410);
    }
}
