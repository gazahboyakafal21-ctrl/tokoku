<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->text('website')->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carrier_id')
                ->constrained('shipping_carriers')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name', 100);
            $table->unsignedSmallInteger('estimated_min_days')->nullable();
            $table->unsignedSmallInteger('estimated_max_days')->nullable();
            $table->unsignedInteger('volumetric_divisor')->nullable();
            $table->unsignedInteger('weight_rounding_grams')->default(1000);
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['carrier_id', 'code']);
        });

        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('shipping_zone_postcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')
                ->constrained('shipping_zones')->cascadeOnDelete();
            $table->string('postal_code', 10)->unique();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->timestamps();

            $table->index(['shipping_zone_id', 'postal_code']);
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shipping_service_id')
                ->constrained('shipping_services')->cascadeOnDelete();

            $table->foreignId('origin_zone_id')
                ->constrained('shipping_zones')->restrictOnDelete();

            $table->foreignId('destination_zone_id')
                ->constrained('shipping_zones')->restrictOnDelete();

            $table->unsignedInteger('min_weight_grams')->default(0);
            $table->unsignedInteger('max_weight_grams')->nullable();
            $table->decimal('price', 15, 2);

            $table->date('effective_from');
            $table->date('effective_until')->nullable();

            $table->text('source_url')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(
                ['shipping_service_id', 'origin_zone_id', 'destination_zone_id'],
                'shipping_rates_route_idx'
            );
            $table->index(['is_active', 'effective_from', 'effective_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('shipping_zone_postcodes');
        Schema::dropIfExists('shipping_services');
        Schema::dropIfExists('shipping_zones');
        Schema::dropIfExists('shipping_carriers');
    }
};
