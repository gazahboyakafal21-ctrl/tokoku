<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->cascadeOnDelete();

            $table->foreignId('shop_id')
                ->nullable()
                ->constrained('shops')
                ->nullOnDelete();

            $table->foreignId('seller_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('seller_order_number', 50)->unique();
            $table->string('shop_name', 100);

            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('shipping_fee', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);

            // Status proses barang atau penyelesaian jasa.
            $table->string('status', 30)->default('pending');

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(['order_id', 'shop_id']);
            $table->index(['seller_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_orders');
    }
};
