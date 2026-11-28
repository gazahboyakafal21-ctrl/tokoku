<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_order_status_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);

            $table->text('note')->nullable();

            $table->timestamps();

            $table->index(
                ['service_order_id', 'created_at'],
                'service_order_histories_order_created_index'
            );

            $table->index(
                ['actor_user_id', 'created_at'],
                'service_order_histories_actor_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_status_histories');
    }
};
