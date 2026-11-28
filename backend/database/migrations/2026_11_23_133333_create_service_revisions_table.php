<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_revisions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('requested_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->unsignedInteger('revision_number');

            $table->text('description');

            $table->string('status', 30)
                ->default('requested');

            // Menyimpan kesepakatan revisi gratis atau berbayar
            $table->boolean('is_free')->default(true);

            $table->text('response_note')->nullable();

            $table->timestamp('requested_at')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['service_order_id', 'revision_number'],
                'service_revisions_order_number_unique'
            );

            $table->index(
                ['service_order_id', 'status'],
                'service_revisions_order_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_revisions');
    }
};
