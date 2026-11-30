<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'tokoku:make-admin {email : Email akun yang akan dijadikan admin}';

    protected $description = 'Mengangkat akun terverifikasi menjadi administrator SiTOKO - Serba Ada';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        if (
            $user->status !== 'active' ||
            ! $user->email_verified_at ||
            ! $user->profile?->phone
        ) {
            $this->error('Akun harus aktif serta email dan nomor HP harus tersedia.');

            return self::FAILURE;
        }

        if ($user->role === 'admin') {
            $this->info('Akun tersebut sudah menjadi admin.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Nama', 'Email', 'Role saat ini'],
            [[$user->id, $user->name, $user->email, $user->role]]
        );

        if (! $this->confirm('Yakin menjadikan akun ini administrator SiTOKO - Serba Ada?')) {
            $this->warn('Tidak ada perubahan.');

            return self::SUCCESS;
        }

        $user->forceFill(['role' => 'admin'])->save();

        $this->info('Role admin berhasil diberikan.');

        return self::SUCCESS;
    }
}
