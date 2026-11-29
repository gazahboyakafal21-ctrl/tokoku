<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('otp_challenges')) {
            Schema::create('otp_challenges', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('purpose', 32);
                $table->string('channel', 10);
                $table->string('destination', 255);
                $table->char('code_hash', 64);
                $table->unsignedTinyInteger('attempt_count')->default(0);
                $table->unsignedTinyInteger('max_attempts')->default(5);
                $table->timestamp('expires_at');
                $table->timestamp('resend_available_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
                $table->index(
                    ['user_id', 'purpose', 'created_at'],
                    'otp_user_purpose_created_index'
                );
                $table->index(
                    ['destination', 'created_at'],
                    'otp_destination_created_index'
                );
                $table->index('expires_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
