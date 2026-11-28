<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_details', 'brand')) {
            Schema::table('product_details', function (Blueprint $table) {
                $table->string('brand', 100)->nullable()->after('condition');
            });
        }

        if (! Schema::hasTable('listing_variants')) {
            Schema::create('listing_variants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
                $table->json('attributes');
                $table->unsignedInteger('stock')->default(0);
                $table->timestamps();
            });
        }

        if (! $this->hasIndex('cart_items', 'cart_items_cart_id_index')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->index('cart_id');
            });
        }

        if ($this->hasIndex('cart_items', 'cart_items_cart_id_listing_id_unique')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->dropUnique('cart_items_cart_id_listing_id_unique');
            });
        }

        if (! Schema::hasColumn('cart_items', 'variant_id')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->foreignId('variant_id')->nullable()->after('listing_id')
                    ->constrained('listing_variants')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('cart_items', 'variant_key')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->string('variant_key', 64)->default('default')->after('variant_id');
            });
        }

        if (! $this->hasIndex('cart_items', 'cart_items_cart_listing_variant_key_unique')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->unique(
                    ['cart_id', 'listing_id', 'variant_key'],
                    'cart_items_cart_listing_variant_key_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique('cart_items_cart_listing_variant_key_unique');
            $table->dropForeign(['variant_id']);
            $table->dropColumn(['variant_id', 'variant_key']);
            $table->unique(['cart_id', 'listing_id']);
            $table->dropIndex('cart_items_cart_id_index');
        });

        Schema::dropIfExists('listing_variants');

        Schema::table('product_details', function (Blueprint $table) {
            $table->dropColumn('brand');
        });
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        return collect(Schema::getIndexes($table))
            ->contains(fn (array $index) => $index['name'] === $indexName);
    }
};
