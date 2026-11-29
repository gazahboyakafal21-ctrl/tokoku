<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            if (!Schema::hasColumn('shops', 'user_id')) {
                $table->foreignId('user_id');
            }
            if (!Schema::hasColumn('shops', 'name')) {
                $table->string('name', 150);
            }
            if (!Schema::hasColumn('shops', 'slug')) {
                $table->string('slug', 170);
            }
            if (!Schema::hasColumn('shops', 'description')) {
                $table->text('description')->nullable();
            }
            if (!Schema::hasColumn('shops', 'logo')) {
                $table->string('logo')->nullable();
            }
            if (!Schema::hasColumn('shops', 'banner')) {
                $table->string('banner')->nullable();
            }
            if (!Schema::hasColumn('shops', 'status')) {
                $table->string('status', 20)->default('pending');
            }
        });

        if (!Schema::hasIndex('shops', ['user_id'], 'unique')) {
            Schema::table('shops', fn (Blueprint $table) => $table->unique('user_id'));
        }

        if (!Schema::hasIndex('shops', ['slug'], 'unique')) {
            Schema::table('shops', fn (Blueprint $table) => $table->unique('slug'));
        }

        if (!$this->hasForeignKey('shops', 'user_id', 'users')) {
            Schema::table('shops', function (Blueprint $table) {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    private function hasForeignKey(string $table, string $column, string $foreignTable): bool
    {
        return collect(Schema::getForeignKeys($table))->contains(
            fn (array $fk) =>
                in_array($column, $fk['columns'] ?? [], true)
                && ($fk['foreign_table'] ?? null) === $foreignTable
        );
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropUnique(['slug']);
            $table->dropColumn([
                'user_id', 'name', 'slug', 'description',
                'logo', 'banner', 'status',
            ]);
        });
    }
};
