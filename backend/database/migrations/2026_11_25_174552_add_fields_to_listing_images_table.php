
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_images', function (Blueprint $table) {
            $table->foreignId('listing_id')
                ->constrained('listings')
                ->cascadeOnDelete();

            $table->string('image_path');
            $table->string('alt_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);

            $table->index(['listing_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::table('listing_images', function (Blueprint $table) {
            $table->dropForeign(['listing_id']);
            $table->dropIndex(['listing_id', 'sort_order']);

            $table->dropColumn([
                'listing_id',
                'image_path',
                'alt_text',
                'sort_order',
                'is_primary',
            ]);
        });
    }
};
