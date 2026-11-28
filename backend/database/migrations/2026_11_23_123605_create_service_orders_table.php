<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_item_id')
                ->unique()
                ->constrained('order_items')
                ->restrictOnDelete();

            $table->foreignId('seller_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('buyer_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Snapshot kesepakatan transaksi
            $table->decimal('agreed_price', 15, 2);
            $table->decimal('dp_percentage', 5, 2);
            $table->decimal('dp_amount', 15, 2);
            $table->decimal('remaining_amount', 15, 2);

            $table->unsignedInteger('free_revision_limit')
                ->default(0);

            $table->text('agreed_scope');

            // Jadwal dan proses pengerjaan
            $table->timestamp('deadline')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('complaint_deadline_at')->nullable();

            $table->string('status', 30)
                ->default('awaiting_dp');

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->index(['seller_user_id', 'status']);
            $table->index(['buyer_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_orders');
    }
};
