<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_configs', function (Blueprint $table) {
            $table->id();

            $table->string('provider', 50)->unique();
            $table->string('display_name', 100);
            $table->string('environment', 20)->default('sandbox');

            $table->boolean('is_active')->default(false);

            // Seluruh kredensial akan dienkripsi melalui Laravel.
            $table->text('credentials')->nullable();

            // Daftar metode pembayaran yang diizinkan.
            $table->json('payment_methods')->nullable();

            $table->timestamp('last_tested_at')->nullable();
            $table->string('connection_status', 30)->default('not_tested');

            $table->timestamps();

            $table->index(['is_active', 'environment']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_configs');
    }
};
