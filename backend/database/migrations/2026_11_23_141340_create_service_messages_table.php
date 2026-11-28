<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_order_id')
                ->constrained('service_orders')
                ->restrictOnDelete();

            $table->foreignId('sender_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            // text, system, atau attachment
            $table->string('message_type', 30)->default('text');

            // Boleh kosong untuk pesan yang hanya berisi lampiran
            $table->text('body')->nullable();

            // Data tambahan untuk pesan sistem
            $table->json('metadata')->nullable();

            // Waktu pesan dibaca oleh penerima
            $table->timestamp('read_at')->nullable();

            $table->timestamps();

            $table->index(
                ['service_order_id', 'created_at'],
                'service_messages_order_created_index'
            );

            $table->index(
                ['sender_user_id', 'created_at'],
                'service_messages_sender_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_messages');
    }
};
