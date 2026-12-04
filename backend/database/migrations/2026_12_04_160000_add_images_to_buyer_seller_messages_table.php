<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buyer_seller_messages', function (Blueprint $table) {
            $table->string('image_path', 500)->nullable();
            $table->string('image_mime_type', 100)->nullable();
            $table->string('image_original_name', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('buyer_seller_messages', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'image_mime_type', 'image_original_name']);
        });
    }
};
