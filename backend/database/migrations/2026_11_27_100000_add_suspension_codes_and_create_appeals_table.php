<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('suspension_reason_code', 60)->nullable()->after('suspension_reason');
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->string('suspension_reason_code', 60)->nullable()->after('suspension_reason');
        });

        Schema::create('suspension_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target_type', 20);
            $table->text('suspension_reason');
            $table->text('message');
            $table->string('status', 20)->default('submitted');
            $table->timestamps();

            $table->index(['user_id', 'target_type', 'status']);
            $table->index(['shop_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suspension_appeals');

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('suspension_reason_code');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('suspension_reason_code');
        });
    }
};
