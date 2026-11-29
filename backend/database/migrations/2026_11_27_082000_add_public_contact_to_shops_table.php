<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('shops', 'public_contact')) {
            Schema::table('shops', fn (Blueprint $table) =>
                $table->string('public_contact', 100)->nullable()->after('description')
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('shops', 'public_contact')) {
            Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('public_contact'));
        }
    }
};
