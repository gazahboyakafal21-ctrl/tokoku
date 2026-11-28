<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('consumed_at');
            $table->timestamp('proof_used_at')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->dropColumn(['verified_at', 'proof_used_at']);
        });
    }
};
