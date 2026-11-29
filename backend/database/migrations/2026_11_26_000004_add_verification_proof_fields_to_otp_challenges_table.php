<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            if (!Schema::hasColumn('otp_challenges', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('consumed_at');
            }
            if (!Schema::hasColumn('otp_challenges', 'proof_used_at')) {
                $table->timestamp('proof_used_at')->nullable()->after('verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $columns = [];
            foreach (['verified_at', 'proof_used_at'] as $column) {
                if (Schema::hasColumn('otp_challenges', $column)) {
                    $columns[] = $column;
                }
            }
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
