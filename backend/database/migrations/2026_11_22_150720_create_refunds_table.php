<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('payment_id')
                ->nullable()
                ->constrained('payments')
                ->nullOnDelete();

            $table->foreignId('seller_order_id')
                ->nullable()
                ->constrained('seller_orders')
                ->nullOnDelete();

            $table->string('refund_number', 50)->unique();
            $table->string('provider_reference', 150)->nullable();

            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');

            $table->string('reason', 255)->nullable();
            $table->string('status', 30)->default('pending');

            $table->timestamp('processed_at')->nullable();
            $table->json('provider_response')->nullable();

            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index('provider_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
