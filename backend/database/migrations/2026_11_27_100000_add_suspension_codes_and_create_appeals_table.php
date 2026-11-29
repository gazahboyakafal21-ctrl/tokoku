<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'suspension_reason_code')) {
            Schema::table('users', fn (Blueprint $table) =>
                $table->string('suspension_reason_code', 60)->nullable()->after('suspension_reason')
            );
        }

        if (!Schema::hasColumn('shops', 'suspension_reason_code')) {
            Schema::table('shops', fn (Blueprint $table) =>
                $table->string('suspension_reason_code', 60)->nullable()->after('suspension_reason')
            );
        }

        if (!Schema::hasTable('suspension_appeals')) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('suspension_appeals');

        foreach (['shops', 'users'] as $tableName) {
            if (Schema::hasColumn($tableName, 'suspension_reason_code')) {
                Schema::table($tableName, fn (Blueprint $t) => $t->dropColumn('suspension_reason_code'));
            }
        }
    }
};
