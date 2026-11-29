<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('withdrawal_requests', 'destination_details_encrypted')) {
            Schema::table('withdrawal_requests', fn (Blueprint $table) =>
                $table->text('destination_details_encrypted')->nullable()
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('withdrawal_requests', 'destination_details_encrypted')) {
            Schema::table('withdrawal_requests', fn (Blueprint $table) => $table->dropColumn('destination_details_encrypted'));
        }
    }
};
