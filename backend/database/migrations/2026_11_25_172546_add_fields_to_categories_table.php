<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'parent_id')) {
                $table->foreignId('parent_id')->nullable();
            }

            if (! Schema::hasColumn('categories', 'name')) {
                $table->string('name', 100);
            }

            if (! Schema::hasColumn('categories', 'slug')) {
                $table->string('slug', 120);
            }

            if (! Schema::hasColumn('categories', 'type')) {
                $table->string('type', 20);
            }

            if (! Schema::hasColumn('categories', 'description')) {
                $table->text('description')->nullable();
            }

            if (! Schema::hasColumn('categories', 'image')) {
                $table->string('image')->nullable();
            }

            if (! Schema::hasColumn('categories', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }

            if (! Schema::hasColumn('categories', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0);
            }
        });

        if (! Schema::hasIndex('categories', ['slug'], 'unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unique('slug');
            });
        }

        $hasParentForeignKey = collect(
            Schema::getForeignKeys('categories')
        )->contains(
            fn (array $foreignKey) =>
                in_array('parent_id', $foreignKey['columns'] ?? [], true)
                && ($foreignKey['foreign_table'] ?? null) === 'categories'
        );

        if (! $hasParentForeignKey) {
            Schema::table('categories', function (Blueprint $table) {
                $table->foreign('parent_id')
                    ->references('id')
                    ->on('categories')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropUnique(['slug']);

            $table->dropColumn([
                'parent_id',
                'name',
                'slug',
                'type',
                'description',
                'image',
                'is_active',
                'sort_order',
            ]);
        });
    }
};
