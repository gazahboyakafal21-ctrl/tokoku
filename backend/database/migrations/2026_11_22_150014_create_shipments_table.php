<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('seller_order_id')
                ->constrained('seller_orders')
                ->cascadeOnDelete();

            $table->string('carrier', 100)->nullable();
            $table->string('shipping_service', 100)->nullable();
            $table->string('tracking_number', 150)->nullable();

            $table->string('status', 30)->default('pending');

            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['seller_order_id', 'status']);
            $table->index('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
