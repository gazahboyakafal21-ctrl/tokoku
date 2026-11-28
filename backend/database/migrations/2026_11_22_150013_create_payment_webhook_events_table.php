<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('payment_id')
                ->nullable()
                ->constrained('payments')
                ->nullOnDelete();

            $table->string('provider', 50);
            $table->string('event_id', 150);
            $table->string('event_type', 100)->nullable();

            $table->boolean('signature_verified')->default(false);
            $table->string('processing_status', 30)->default('received');

            $table->json('payload')->nullable();

            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();

            $table->timestamps();

            $table->unique(['provider', 'event_id']);
            $table->index(['payment_id', 'processing_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
    }
};
