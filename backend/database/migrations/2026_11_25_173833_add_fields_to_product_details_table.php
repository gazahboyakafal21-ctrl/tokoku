
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            $table->foreignId('listing_id')
                ->unique()
                ->constrained('listings')
                ->cascadeOnDelete();

            $table->string('condition', 20);
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('weight_grams')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            $table->dropForeign(['listing_id']);
            $table->dropUnique(['listing_id']);

            $table->dropColumn([
                'listing_id',
                'condition',
                'stock',
                'weight_grams',
            ]);
        });
    }
};
