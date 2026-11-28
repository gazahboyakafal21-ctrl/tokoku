<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('wallet_id')
                ->constrained('seller_wallets')
                ->restrictOnDelete();

            $table->string('withdrawal_number', 50)->unique();

            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');

            $table->string('payout_provider', 50)->nullable();
            $table->string('destination_type', 30)->nullable();

            // Simpan data rekening/dompet tujuan dalam bentuk terenkripsi
            // melalui aplikasi sebelum data ditulis ke kolom ini.
            $table->json('destination_details')->nullable();

            $table->string('provider_reference', 150)->nullable();
            $table->string('status', 30)->default('pending');

            $table->text('notes')->nullable();
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->index(['wallet_id', 'status']);
            $table->index('provider_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
    }
};
