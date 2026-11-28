<?php

namespace App\Services;

use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class OtpDeliveryService
{
    public function send(OtpChallenge $challenge, string $code): void
    {
        if ($challenge->channel === 'email') {
            $subject = match ($challenge->purpose) {
                'registration' => 'Verifikasi Pendaftaran SiToko.id',
                'login' => 'Kode Verifikasi Login SiToko.id',
                'phone_recovery_email' => 'Verifikasi Pemulihan Nomor HP SiToko.id',
                'password_recovery' => 'Verifikasi Pemulihan Password SiToko.id',
                default => 'Kode Verifikasi SiToko.id',
            };

            Mail::to($challenge->destination)->send(
                new OtpCodeMail(
                    code: $code,
                    purpose: $challenge->purpose,
                    mailSubject: $subject
                )
            );

            $challenge->forceFill(['delivery_status' => 'sent'])->save();

            return;
        }

        throw new RuntimeException(
            'Kanal pengiriman OTP tidak didukung.'
        );
    }
}
