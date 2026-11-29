<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('buyer_seller_conversations')) {
            Schema::create('buyer_seller_conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['buyer_id', 'shop_id']);
                $table->index('updated_at');
            });
        }

        if (!Schema::hasTable('buyer_seller_messages')) {
            Schema::create('buyer_seller_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('buyer_seller_conversations')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['conversation_id', 'id']);
                $table->index(['conversation_id', 'sender_id', 'read_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_seller_messages');
        Schema::dropIfExists('buyer_seller_conversations');
    }
};
