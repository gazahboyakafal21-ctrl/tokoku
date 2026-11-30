<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();

            $table->string('discount_type', 30)->default('shipping_percent');
            $table->decimal('discount_value', 5, 2)->unsigned()->default(50);
            $table->decimal('max_discount_amount', 15, 2)->unsigned()->nullable();

            $table->unsignedInteger('max_claims')->nullable();
            $table->boolean('new_user_only')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(false);

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('voucher_claims', function (Blueprint $table) {
            $table->id();

            $table->foreignId('voucher_id')
                ->constrained('vouchers')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->timestamp('claimed_at');
            $table->timestamp('used_at')->nullable();

            $table->foreignId('used_order_id')
                ->nullable()
                ->constrained('orders')
                ->nullOnDelete();

            $table->decimal('shipping_amount', 15, 2)->unsigned()->nullable();
            $table->decimal('discount_amount', 15, 2)->unsigned()->default(0);

            $table->timestamps();

            $table->unique(
                ['voucher_id', 'user_id'],
                'voucher_claims_voucher_user_unique'
            );

            $table->unique('used_order_id');
            $table->index(['voucher_id', 'used_at']);
            $table->index(['user_id', 'used_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'voucher_code')) {
                $table->string('voucher_code', 40)->nullable();
            }

            if (!Schema::hasColumn('orders', 'voucher_discount_total')) {
                $table->decimal('voucher_discount_total', 15, 2)->unsigned()->default(0);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'voucher_discount_total')) {
            Schema::table('orders', fn (Blueprint $table) =>
                $table->dropColumn('voucher_discount_total')
            );
        }

        if (Schema::hasColumn('orders', 'voucher_code')) {
            Schema::table('orders', fn (Blueprint $table) =>
                $table->dropColumn('voucher_code')
            );
        }

        Schema::dropIfExists('voucher_claims');
        Schema::dropIfExists('vouchers');
    }
};
