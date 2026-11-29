<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('product_details', 'brand')) {
            Schema::table('product_details', fn (Blueprint $table) =>
                $table->string('brand', 100)->nullable()->after('condition')
            );
        }

        if (!Schema::hasTable('listing_variants')) {
            Schema::create('listing_variants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
                $table->json('attributes');
                $table->unsignedInteger('stock')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasIndex('cart_items', 'cart_items_cart_id_index')) {
            Schema::table('cart_items', fn (Blueprint $table) => $table->index('cart_id'));
        }

        if (Schema::hasIndex('cart_items', 'cart_items_cart_id_listing_id_unique')) {
            Schema::table('cart_items', fn (Blueprint $table) =>
                $table->dropUnique('cart_items_cart_id_listing_id_unique')
            );
        }

        if (!Schema::hasColumn('cart_items', 'variant_id')) {
            Schema::table('cart_items', fn (Blueprint $table) =>
                $table->foreignId('variant_id')->nullable()->after('listing_id')
            );
        }

        $variantForeignKeyExists = collect(Schema::getForeignKeys('cart_items'))
            ->contains(fn ($fk) => in_array('variant_id', $fk['columns'] ?? [], true));

        if (Schema::hasColumn('cart_items', 'variant_id') && !$variantForeignKeyExists) {
            Schema::table('cart_items', fn (Blueprint $table) =>
                $table->foreign('variant_id')->references('id')->on('listing_variants')->nullOnDelete()
            );
        }

        if (!Schema::hasColumn('cart_items', 'variant_key')) {
            Schema::table('cart_items', fn (Blueprint $table) =>
                $table->string('variant_key', 64)->default('default')->after('variant_id')
            );
        }

        if (!Schema::hasIndex('cart_items', ['cart_id', 'listing_id', 'variant_key'], 'unique')) {
            Schema::table('cart_items', fn (Blueprint $table) =>
                $table->unique(['cart_id', 'listing_id', 'variant_key'], 'cart_items_cart_listing_variant_key_unique')
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cart_items')) {
            if (Schema::hasIndex('cart_items', 'cart_items_cart_listing_variant_key_unique')) {
                Schema::table('cart_items', fn (Blueprint $t) => $t->dropUnique('cart_items_cart_listing_variant_key_unique'));
            }

            $fkExists = collect(Schema::getForeignKeys('cart_items'))
                ->contains(fn ($fk) => in_array('variant_id', $fk['columns'] ?? [], true));
            if ($fkExists) Schema::table('cart_items', fn (Blueprint $t) => $t->dropForeign(['variant_id']));

            $columns = array_values(array_filter(['variant_id', 'variant_key'], fn ($c) => Schema::hasColumn('cart_items', $c)));
            if ($columns) Schema::table('cart_items', fn (Blueprint $t) => $t->dropColumn($columns));

            if (!Schema::hasIndex('cart_items', ['cart_id', 'listing_id'], 'unique')) {
                Schema::table('cart_items', fn (Blueprint $t) => $t->unique(['cart_id', 'listing_id']));
            }

            if (Schema::hasIndex('cart_items', 'cart_items_cart_id_index')) {
                Schema::table('cart_items', fn (Blueprint $t) => $t->dropIndex('cart_items_cart_id_index'));
            }
        }

        Schema::dropIfExists('listing_variants');

        if (Schema::hasColumn('product_details', 'brand')) {
            Schema::table('product_details', fn (Blueprint $t) => $t->dropColumn('brand'));
        }
    }
};
