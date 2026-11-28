
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('shop_id')
                ->constrained('shops')
                ->restrictOnDelete();

            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete();

            $table->string('type', 20);
            $table->string('title', 200);
            $table->string('slug', 220);
            $table->text('description');
            $table->decimal('price', 15, 2);
            $table->string('status', 20)->default('draft');

            $table->unique(['shop_id', 'slug']);
            $table->index(['category_id', 'type']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropForeign(['shop_id']);
            $table->dropForeign(['category_id']);

            $table->dropUnique(['shop_id', 'slug']);
            $table->dropIndex(['category_id', 'type']);
            $table->dropIndex(['status', 'created_at']);

            $table->dropColumn([
                'shop_id',
                'category_id',
                'type',
                'title',
                'slug',
                'description',
                'price',
                'status',
            ]);
        });
    }
};
