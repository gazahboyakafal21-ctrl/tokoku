<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('shops', 'reviewed_at')) {
            Schema::table('shops', fn (Blueprint $table) =>
                $table->timestamp('reviewed_at')->nullable()->after('status')
            );
        }

        if (!Schema::hasColumn('shops', 'reviewed_by')) {
            Schema::table('shops', fn (Blueprint $table) =>
                $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')
            );
        }

        $this->ensureForeignKey('shops', 'reviewed_by', 'users', 'id', 'null');

        if (!Schema::hasColumn('shops', 'rejection_reason')) {
            Schema::table('shops', fn (Blueprint $table) =>
                $table->text('rejection_reason')->nullable()->after('reviewed_by')
            );
        }
    }

    private function ensureForeignKey(string $tableName, string $column, string $target, string $targetColumn, string $delete): void
    {
        $exists = collect(Schema::getForeignKeys($tableName))
            ->contains(fn ($fk) => in_array($column, $fk['columns'] ?? [], true));

        if (!$exists) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $target, $targetColumn, $delete) {
                $foreign = $table->foreign($column)->references($targetColumn)->on($target);
                if ($delete === 'null') $foreign->nullOnDelete();
                else $foreign->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            if (Schema::hasColumn('shops', 'reviewed_by')) $table->dropForeign(['reviewed_by']);
        });
        Schema::table('shops', function (Blueprint $table) {
            $columns = array_filter(['reviewed_at', 'reviewed_by', 'rejection_reason'], fn ($c) => Schema::hasColumn('shops', $c));
            if ($columns) $table->dropColumn($columns);
        });
    }
};
