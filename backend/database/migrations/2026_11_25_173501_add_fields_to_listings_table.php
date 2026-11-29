<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            if (!Schema::hasColumn('listings', 'shop_id')) {
                $table->foreignId('shop_id');
            }
            if (!Schema::hasColumn('listings', 'category_id')) {
                $table->foreignId('category_id');
            }
            if (!Schema::hasColumn('listings', 'type')) {
                $table->string('type', 20);
            }
            if (!Schema::hasColumn('listings', 'title')) {
                $table->string('title', 200);
            }
            if (!Schema::hasColumn('listings', 'slug')) {
                $table->string('slug', 220);
            }
            if (!Schema::hasColumn('listings', 'description')) {
                $table->text('description');
            }
            if (!Schema::hasColumn('listings', 'price')) {
                $table->decimal('price', 15, 2);
            }
            if (!Schema::hasColumn('listings', 'status')) {
                $table->string('status', 20)->default('draft');
            }
        });

        if (!$this->hasForeignKey('listings', 'shop_id', 'shops')) {
            Schema::table('listings', function (Blueprint $table) {
                $table->foreign('shop_id')->references('id')->on('shops')->restrictOnDelete();
            });
        }

        if (!$this->hasForeignKey('listings', 'category_id', 'categories')) {
            Schema::table('listings', function (Blueprint $table) {
                $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
            });
        }

        if (!Schema::hasIndex('listings', ['shop_id', 'slug'], 'unique')) {
            Schema::table('listings', fn (Blueprint $table) => $table->unique(['shop_id', 'slug']));
        }

        if (!Schema::hasIndex('listings', ['category_id', 'type'])) {
            Schema::table('listings', fn (Blueprint $table) => $table->index(['category_id', 'type']));
        }

        if (!Schema::hasIndex('listings', ['status', 'created_at'])) {
            Schema::table('listings', fn (Blueprint $table) => $table->index(['status', 'created_at']));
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
        Schema::table('listings', function (Blueprint $table) {
            $table->dropForeign(['shop_id']);
            $table->dropForeign(['category_id']);
            $table->dropUnique(['shop_id', 'slug']);
            $table->dropIndex(['category_id', 'type']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn([
                'shop_id', 'category_id', 'type', 'title',
                'slug', 'description', 'price', 'status',
            ]);
        });
    }
};
