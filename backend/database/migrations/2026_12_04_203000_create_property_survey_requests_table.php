<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_survey_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('proposed_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('status', 40)->default('requested');
            $table->text('buyer_note')->nullable();
            $table->text('seller_note')->nullable();
            $table->decimal('booking_fee_amount', 15, 2)->nullable();
            $table->foreignId('booking_order_id')->nullable()->unique()->constrained('orders')->nullOnDelete();
            $table->foreignId('final_order_id')->nullable()->unique()->constrained('orders')->nullOnDelete();
            $table->string('external_payment_reference', 150)->nullable();
            $table->timestamp('external_payment_reported_at')->nullable();
            $table->timestamp('external_payment_confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();

            $table->index(['listing_id', 'status']);
            $table->index(['buyer_user_id', 'status']);
            $table->index(['seller_user_id', 'status']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('order_type', 40)->default('standard');
            $table->foreignId('property_survey_request_id')
                ->nullable()
                ->constrained('property_survey_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['property_survey_request_id']);
            $table->dropColumn(['property_survey_request_id', 'order_type']);
        });

        Schema::dropIfExists('property_survey_requests');
    }
};
