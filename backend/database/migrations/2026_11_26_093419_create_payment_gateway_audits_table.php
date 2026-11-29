<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_gateway_audits')) {
            Schema::create('payment_gateway_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('payment_gateway_config_id')
                    ->nullable()
                    ->constrained('payment_gateway_configs')
                    ->nullOnDelete();
                $table->string('provider', 50);
                $table->string('action', 50);
                $table->json('changes')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();
                $table->index(['provider', 'created_at']);
                $table->index(['admin_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_audits');
    }
};
