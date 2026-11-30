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
                'registration' => 'Verifikasi Pendaftaran SiTOKO - Serba Ada',
                'login' => 'Kode Verifikasi Login SiTOKO - Serba Ada',
                'phone_recovery_email' => 'Verifikasi Pemulihan Nomor HP SiTOKO - Serba Ada',
                'password_recovery' => 'Verifikasi Pemulihan Password SiTOKO - Serba Ada',
                'password_change' => 'Verifikasi Perubahan Password SiTOKO - Serba Ada',
                default => 'Kode Verifikasi SiTOKO - Serba Ada',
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
