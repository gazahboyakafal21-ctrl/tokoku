<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public string $purpose = 'registration',
        public string $mailSubject = 'Kode OTP SiTOKO - Serba Ada'
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.otp',
            with: [
                'code' => $this->code,
                'purposeLabel' => $this->purposeLabel(),
            ]
        );
    }

    private function purposeLabel(): string
    {
        return match ($this->purpose) {
            'registration' => 'verifikasi pendaftaran akun',
            'login' => 'verifikasi login',
            'password_recovery' => 'pemulihan password akun',
            'password_change' => 'perubahan password akun',
            default => 'verifikasi keamanan akun',
        };
    }
}
