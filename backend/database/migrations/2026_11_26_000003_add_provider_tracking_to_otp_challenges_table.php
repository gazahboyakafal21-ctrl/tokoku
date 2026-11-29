<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            if (!Schema::hasColumn('otp_challenges', 'provider_reference')) {
                $table->string('provider_reference', 100)->nullable()->after('destination');
            }
            if (!Schema::hasColumn('otp_challenges', 'delivery_status')) {
                $table->string('delivery_status', 20)->nullable()->after('provider_reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $columns = [];
            foreach (['provider_reference', 'delivery_status'] as $column) {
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
