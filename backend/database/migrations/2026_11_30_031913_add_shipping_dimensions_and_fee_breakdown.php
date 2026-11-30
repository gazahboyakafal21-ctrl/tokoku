<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            foreach ([
                'package_length_cm',
                'package_width_cm',
                'package_height_cm',
            ] as $column) {
                if (!Schema::hasColumn('product_details', $column)) {
                    $table->decimal($column, 8, 2)->unsigned()->nullable();
                }
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'service_fee_total')) {
                $table->decimal('service_fee_total', 15, 2)->default(0);
            }

            if (!Schema::hasColumn('orders', 'service_fee_rate')) {
                $table->decimal('service_fee_rate', 7, 4)->default(0);
            }

            if (!Schema::hasColumn('orders', 'tax_total')) {
                $table->decimal('tax_total', 15, 2)->default(0);
            }

            if (!Schema::hasColumn('orders', 'tax_rate')) {
                $table->decimal('tax_rate', 7, 4)->default(0);
            }
        });

        Schema::table('seller_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('seller_orders', 'shipping_details')) {
                $table->json('shipping_details')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = [
            'package_length_cm',
            'package_width_cm',
            'package_height_cm',
        ];

        $existing = array_filter(
            $columns,
            fn ($column) => Schema::hasColumn('product_details', $column)
        );

        if ($existing) {
            Schema::table('product_details', fn (Blueprint $table) =>
                $table->dropColumn(array_values($existing))
            );
        }

        $columns = [
            'service_fee_total',
            'service_fee_rate',
            'tax_total',
            'tax_rate',
        ];

        $existing = array_filter(
            $columns,
            fn ($column) => Schema::hasColumn('orders', $column)
        );

        if ($existing) {
            Schema::table('orders', fn (Blueprint $table) =>
                $table->dropColumn(array_values($existing))
            );
        }

        if (Schema::hasColumn('seller_orders', 'shipping_details')) {
            Schema::table('seller_orders', fn (Blueprint $table) =>
                $table->dropColumn('shipping_details')
            );
        }
    }
};
