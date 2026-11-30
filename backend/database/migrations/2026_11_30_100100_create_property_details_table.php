<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('property_type', 20);
            $table->decimal('land_area_sqm', 12, 2);
            $table->decimal('building_area_sqm', 12, 2)->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->string('location', 255);
            $table->text('address')->nullable();
            $table->timestamps();

            $table->unique('listing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_details');
    }
};
