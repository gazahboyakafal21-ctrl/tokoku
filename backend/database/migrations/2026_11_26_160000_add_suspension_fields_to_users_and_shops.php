<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
            $table->foreignId('suspended_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->text('suspension_reason')->nullable();
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
            $table->foreignId('suspended_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->text('suspension_reason')->nullable();
            $table->string('suspended_from_status', 20)->nullable();
            $table->boolean('suspended_due_to_user')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropForeign(['suspended_by']);
            $table->dropColumn([
                'suspended_at',
                'suspended_by',
                'suspension_reason',
                'suspended_from_status',
                'suspended_due_to_user',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['suspended_by']);
            $table->dropColumn([
                'suspended_at',
                'suspended_by',
                'suspension_reason',
            ]);
        });
    }
};
