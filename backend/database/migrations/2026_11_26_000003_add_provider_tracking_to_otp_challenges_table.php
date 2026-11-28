<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->string('provider_reference', 100)->nullable()->after('destination');
            $table->string('delivery_status', 20)->nullable()->after('provider_reference');
        });
    }

    public function down(): void
    {
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->dropColumn(['provider_reference', 'delivery_status']);
        });
    }
};
