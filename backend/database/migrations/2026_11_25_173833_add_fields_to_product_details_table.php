<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            if (!Schema::hasColumn('product_details', 'listing_id')) {
                $table->foreignId('listing_id');
            }
            if (!Schema::hasColumn('product_details', 'condition')) {
                $table->string('condition', 20);
            }
            if (!Schema::hasColumn('product_details', 'stock')) {
                $table->unsignedInteger('stock')->default(0);
            }
            if (!Schema::hasColumn('product_details', 'weight_grams')) {
                $table->unsignedInteger('weight_grams')->nullable();
            }
        });

        if (!Schema::hasIndex('product_details', ['listing_id'], 'unique')) {
            Schema::table('product_details', fn (Blueprint $table) => $table->unique('listing_id'));
        }

        if (!$this->hasForeignKey()) {
            Schema::table('product_details', function (Blueprint $table) {
                $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
            });
        }
    }

    private function hasForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('product_details'))->contains(
            fn (array $fk) =>
                in_array('listing_id', $fk['columns'] ?? [], true)
                && ($fk['foreign_table'] ?? null) === 'listings'
        );
    }

    public function down(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            $table->dropForeign(['listing_id']);
            $table->dropUnique(['listing_id']);
            $table->dropColumn(['listing_id', 'condition', 'stock', 'weight_grams']);
        });
    }
};
