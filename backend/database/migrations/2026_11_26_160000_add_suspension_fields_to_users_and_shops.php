<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $this->addFields('users', [
            'suspended_at' => fn (Blueprint $t) => $t->timestamp('suspended_at')->nullable(),
            'suspended_by' => fn (Blueprint $t) => $t->foreignId('suspended_by')->nullable(),
            'suspension_reason' => fn (Blueprint $t) => $t->text('suspension_reason')->nullable(),
        ]);

        $this->addFields('shops', [
            'suspended_at' => fn (Blueprint $t) => $t->timestamp('suspended_at')->nullable(),
            'suspended_by' => fn (Blueprint $t) => $t->foreignId('suspended_by')->nullable(),
            'suspension_reason' => fn (Blueprint $t) => $t->text('suspension_reason')->nullable(),
            'suspended_from_status' => fn (Blueprint $t) => $t->string('suspended_from_status', 20)->nullable(),
            'suspended_due_to_user' => fn (Blueprint $t) => $t->boolean('suspended_due_to_user')->default(false),
        ]);

        $this->ensureForeignKey('users', 'suspended_by');
        $this->ensureForeignKey('shops', 'suspended_by');
    }

    private function addFields(string $tableName, array $fields): void
    {
        foreach ($fields as $column => $definition) {
            if (!Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, fn (Blueprint $table) => $definition($table));
            }
        }
    }

    private function ensureForeignKey(string $tableName, string $column): void
    {
        $exists = collect(Schema::getForeignKeys($tableName))
            ->contains(fn ($fk) => in_array($column, $fk['columns'] ?? [], true));

        if (!$exists) {
            Schema::table($tableName, fn (Blueprint $table) =>
                $table->foreign($column)->references('id')->on('users')->nullOnDelete()
            );
        }
    }

    public function down(): void
    {
        foreach (['shops', 'users'] as $tableName) {
            if (Schema::hasColumn($tableName, 'suspended_by')) {
                $exists = collect(Schema::getForeignKeys($tableName))
                    ->contains(fn ($fk) => in_array('suspended_by', $fk['columns'] ?? [], true));
                if ($exists) Schema::table($tableName, fn (Blueprint $t) => $t->dropForeign(['suspended_by']));
            }

            $columns = $tableName === 'shops'
                ? ['suspended_at', 'suspended_by', 'suspension_reason', 'suspended_from_status', 'suspended_due_to_user']
                : ['suspended_at', 'suspended_by', 'suspension_reason'];

            $columns = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($tableName, $c)));
            if ($columns) Schema::table($tableName, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }
};
