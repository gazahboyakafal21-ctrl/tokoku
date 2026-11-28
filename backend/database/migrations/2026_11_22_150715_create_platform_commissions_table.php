<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_commissions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('seller_order_id')
                ->unique()
                ->constrained('seller_orders')
                ->restrictOnDelete();

            $table->decimal('commission_rate', 5, 2)->default(5.00);
            $table->decimal('commission_base', 15, 2);
            $table->decimal('commission_amount', 15, 2);

            $table->string('status', 30)->default('pending');
            $table->timestamp('calculated_at')->nullable();

            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_commissions');
    }
};
