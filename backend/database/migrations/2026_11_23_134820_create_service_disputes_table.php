<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_disputes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('opened_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('reason', 100);
            $table->text('description');

            $table->string('status', 30)
                ->default('open');

            $table->text('resolution')->nullable();
            $table->text('admin_note')->nullable();

            $table->foreignId('handled_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->index(
                ['service_order_id', 'status'],
                'service_disputes_order_status_index'
            );

            $table->index(
                ['status', 'created_at'],
                'service_disputes_status_created_index'
            );

            $table->index('opened_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_disputes');
    }
};
