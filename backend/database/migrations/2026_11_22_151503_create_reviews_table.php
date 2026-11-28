
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
        {
                Schema::create('reviews', function (Blueprint $table) {
                            $table->id();

                                        $table->foreignId('seller_order_id')
                                                        ->constrained('seller_orders')
                                                                        ->restrictOnDelete();

                                                                                    $table->foreignId('reviewer_user_id')
                                                                                                    ->constrained('users')
                                                                                                                    ->restrictOnDelete();

                                                                                                                                $table->foreignId('shop_id')
                                                                                                                                                ->constrained('shops')
                                                                                                                                                                ->restrictOnDelete();

                                                                                                                                                                            $table->foreignId('listing_id')
                                                                                                                                                                                            ->nullable()
                                                                                                                                                                                                            ->constrained('listings')
                                                                                                                                                                                                                            ->nullOnDelete();

                                                                                                                                                                                                                                        $table->unsignedTinyInteger('rating');
                                                                                                                                                                                                                                                    $table->text('comment')->nullable();

                                                                                                                                                                                                                                                                $table->string('status', 20)->default('published');
                                                                                                                                                                                                                                                                            $table->text('moderation_note')->nullable();

                                                                                                                                                                                                                                                                                        $table->timestamps();

                                                                                                                                                                                                                                                                                                    $table->unique(
                                                                                                                                                                                                                                                                                                                    ['seller_order_id', 'reviewer_user_id', 'listing_id'],
                                                                                                                                                                                                                                                                                                                                    'reviews_order_reviewer_listing_unique'
                                                                                                                                                                                                                                                                                                                                                );

                                                                                                                                                                                                                                                                                                                                                            $table->index(['shop_id', 'status']);
                                                                                                                                                                                                                                                                                                                                                                        $table->index(['listing_id', 'status']);
                                                                                                                                                                                                                                                                                                                                                                                    $table->index(['reviewer_user_id', 'created_at']);
                                                                                                                                                                                                                                                                                                                                                                                            });
                                                                                                                                                                                                                                                                                                                                                                                                }

                                                                                                                                                                                                                                                                                                                                                                                                    public function down(): void
                                                                                                                                                                                                                                                                                                                                                                                                        {
                                                                                                                                                                                                                                                                                                                                                                                                                Schema::dropIfExists('reviews');
                                                                                                                                                                                                                                                                                                                                                                                                                    }
                                                                                                                                                                                                                                                                                                                                                                                                                    };
                                                                                                                                                                                                                                                                                                                                                                                                                    