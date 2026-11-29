<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_images', function (Blueprint $table) {
            if (!Schema::hasColumn('listing_images', 'listing_id')) {
                $table->foreignId('listing_id');
            }
            if (!Schema::hasColumn('listing_images', 'image_path')) {
                $table->string('image_path');
            }
            if (!Schema::hasColumn('listing_images', 'alt_text')) {
                $table->string('alt_text')->nullable();
            }
            if (!Schema::hasColumn('listing_images', 'sort_order')) {
                $table->unsignedInteger('sort_order')->default(0);
            }
            if (!Schema::hasColumn('listing_images', 'is_primary')) {
                $table->boolean('is_primary')->default(false);
            }
        });

        if (!$this->hasForeignKey()) {
            Schema::table('listing_images', function (Blueprint $table) {
                $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
            });
        }

        if (!Schema::hasIndex('listing_images', ['listing_id', 'sort_order'])) {
            Schema::table('listing_images', fn (Blueprint $table) => $table->index(['listing_id', 'sort_order']));
        }
    }

    private function hasForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('listing_images'))->contains(
            fn (array $fk) =>
                in_array('listing_id', $fk['columns'] ?? [], true)
                && ($fk['foreign_table'] ?? null) === 'listings'
        );
    }

    public function down(): void
    {
        Schema::table('listing_images', function (Blueprint $table) {
            $table->dropForeign(['listing_id']);
            $table->dropIndex(['listing_id', 'sort_order']);
            $table->dropColumn([
                'listing_id', 'image_path', 'alt_text', 'sort_order', 'is_primary',
            ]);
        });
    }
};
