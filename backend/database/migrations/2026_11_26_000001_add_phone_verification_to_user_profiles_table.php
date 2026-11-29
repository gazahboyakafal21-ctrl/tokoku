<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_profiles', 'phone_verified_at')) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->timestamp('phone_verified_at')->nullable()->after('phone');
            });
        }

        if (!Schema::hasIndex('user_profiles', ['phone'], 'unique')) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->unique('phone', 'user_profiles_phone_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropUnique('user_profiles_phone_unique');
            $table->dropColumn('phone_verified_at');
        });
    }
};
