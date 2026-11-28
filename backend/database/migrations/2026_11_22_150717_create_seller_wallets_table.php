<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_wallets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shop_id')
                ->unique()
                ->constrained('shops')
                ->restrictOnDelete();

            // Saldo tertahan menunggu pesanan selesai.
            $table->decimal('pending_balance', 15, 2)->default(0);

            // Saldo yang sudah tersedia untuk diminta pencairannya.
            $table->decimal('available_balance', 15, 2)->default(0);

            $table->char('currency', 3)->default('IDR');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_wallets');
    }
};
