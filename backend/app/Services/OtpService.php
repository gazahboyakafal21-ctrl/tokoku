<?php

namespace App\Services;

use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class OtpService
{
    public const PURPOSES = [
        'registration',
        'email_verify',
        'login',
        'phone_recovery_email',
        'password_recovery',
        'password_change',
    ];

    public const CHANNELS = [
        'email',
    ];

    public function issue(
        int $userId,
        string $purpose,
        string $channel,
        string $destination
    ): array {
        if (! in_array($purpose, self::PURPOSES, true)) {
            throw new InvalidArgumentException('Jenis OTP tidak valid.');
        }

        if (! in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException('Kanal OTP tidak valid.');
        }

        $destination = trim($destination);

        if ($destination === '') {
            throw new InvalidArgumentException('Tujuan OTP wajib diisi.');
        }

        return DB::transaction(function () use (
            $userId,
            $purpose,
            $channel,
            $destination
        ) {
            $now = now();

            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->first();

            if (! $user) {
                throw new RuntimeException('Akun pengguna tidak ditemukan.');
            }

            $latest = OtpChallenge::query()
                ->where('user_id', $userId)
                ->where('purpose', $purpose)
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            if (
                $latest &&
                $latest->resend_available_at->isFuture()
            ) {
                throw new RuntimeException(
                    'Tunggu sebelum meminta OTP baru.'
                );
            }

            OtpChallenge::query()
                ->where('user_id', $userId)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->update([
                    'consumed_at' => $now,
                    'updated_at' => $now,
                ]);

            $id = (string) Str::uuid();
            $code = (string) random_int(100000, 999999);

            $challenge = OtpChallenge::create([
                'id' => $id,
                'user_id' => $userId,
                'purpose' => $purpose,
                'channel' => $channel,
                'destination' => $destination,
                'code_hash' => $this->makeHash($id, $code),
                'attempt_count' => 0,
                'max_attempts' => 5,
                'expires_at' => $now->copy()->addMinutes(5),
                'resend_available_at' => $now->copy()->addSeconds(60),
            ]);

            return [
                'challenge' => $challenge,
                'code' => $code,
            ];
        });
    }

    public function issueAndSend(
        int $userId,
        string $purpose,
        string $channel,
        string $destination,
        OtpDeliveryService $delivery
    ): OtpChallenge {
        $result = $this->issue(
            $userId,
            $purpose,
            $channel,
            $destination
        );

        $challenge = $result['challenge'];

        try {
            $delivery->send($challenge, $result['code']);
        } catch (\Throwable $exception) {
            $challenge->update([
                'consumed_at' => now(),
            ]);

            throw new RuntimeException(
                'OTP gagal dikirim. Silakan coba kembali nanti.',
                previous: $exception
            );
        }

        return $challenge;
    }

    public function verify(
        string $challengeId,
        int $userId,
        string $code
    ): array {
        return DB::transaction(function () use (
            $challengeId,
            $userId,
            $code
        ) {
            $challenge = OtpChallenge::query()
                ->whereKey($challengeId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (! $challenge) {
                return [
                    'verified' => false,
                    'message' => 'Permintaan OTP tidak ditemukan.',
                ];
            }

            if ($challenge->consumed_at) {
                return [
                    'verified' => false,
                    'message' => 'OTP sudah digunakan atau dinonaktifkan.',
                ];
            }

            if ($challenge->expires_at->isPast()) {
                $challenge->update([
                    'consumed_at' => now(),
                ]);

                return [
                    'verified' => false,
                    'message' => 'OTP sudah kedaluwarsa.',
                ];
            }

            if ($challenge->attempt_count >= $challenge->max_attempts) {
                $challenge->update([
                    'consumed_at' => now(),
                ]);

                return [
                    'verified' => false,
                    'message' => 'Batas percobaan OTP sudah tercapai.',
                ];
            }

            $expectedHash = $this->makeHash(
                $challenge->id,
                $code
            );

            if (! hash_equals($challenge->code_hash, $expectedHash)) {
                $challenge->increment('attempt_count');
                $challenge->refresh();

                if ($challenge->attempt_count >= $challenge->max_attempts) {
                    $challenge->update([
                        'consumed_at' => now(),
                    ]);
                }

                return [
                    'verified' => false,
                    'message' => 'Kode OTP salah.',
                    'remaining_attempts' => max(
                        0,
                        $challenge->max_attempts - $challenge->attempt_count
                    ),
                ];
            }

            $verifiedAt = now();

            $challenge->update([
                'consumed_at' => $verifiedAt,
                'verified_at' => $verifiedAt,
            ]);

            return [
                'verified' => true,
                'message' => 'OTP berhasil diverifikasi.',
                'challenge' => $challenge->fresh(),
            ];
        });
    }

    private function makeHash(string $challengeId, string $code): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException(
                'APP_KEY belum dikonfigurasi.'
            );
        }

        return hash_hmac(
            'sha256',
            $challengeId.'|'.$code,
            $key
        );
    }
}
