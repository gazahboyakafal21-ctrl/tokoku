<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_milestones', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->enum('milestone_type', ['dp', 'final']);

            $table->decimal('amount', 15, 2);

            $table->string('payment_status', 30)
                ->default('pending');

            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['service_order_id', 'milestone_type'],
                'service_milestones_order_type_unique'
            );

            $table->index(['payment_status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_milestones');
    }
};
