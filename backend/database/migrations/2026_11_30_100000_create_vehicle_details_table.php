<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('vehicle_brand', 100);
            $table->string('vehicle_model', 100);
            $table->unsignedSmallInteger('vehicle_year');
            $table->string('transmission', 20);
            $table->string('fuel_type', 20);
            $table->unsignedInteger('mileage_km');
            $table->timestamps();

            $table->unique('listing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_details');
    }
};
