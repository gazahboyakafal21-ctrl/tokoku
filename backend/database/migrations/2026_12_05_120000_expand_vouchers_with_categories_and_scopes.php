<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->decimal('discount_value', 15, 2)->unsigned()->default(50)->change();

            if (! Schema::hasColumn('vouchers', 'category')) {
                $table->string('category', 40)->default('shipping')->after('description');
            }

            if (! Schema::hasColumn('vouchers', 'category_label')) {
                $table->string('category_label', 60)->nullable()->after('category');
            }

            if (! Schema::hasColumn('vouchers', 'min_order_amount')) {
                $table->decimal('min_order_amount', 15, 2)->unsigned()->default(0)->after('max_discount_amount');
            }

            if (! Schema::hasColumn('vouchers', 'shop_id')) {
                $table->foreignId('shop_id')
                    ->nullable()
                    ->after('created_by')
                    ->constrained('shops')
                    ->nullOnDelete();
            }

            $table->index(['category', 'is_active']);
            $table->index(['shop_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropIndex(['category', 'is_active']);
            $table->dropIndex(['shop_id', 'is_active']);

            if (Schema::hasColumn('vouchers', 'shop_id')) {
                $table->dropConstrainedForeignId('shop_id');
            }

            foreach (['min_order_amount', 'category_label', 'category'] as $column) {
                if (Schema::hasColumn('vouchers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
