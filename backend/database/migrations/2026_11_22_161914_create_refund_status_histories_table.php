
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
        {
                Schema::create('refund_status_histories', function (Blueprint $table) {
                            $table->id();

                                        $table->foreignId('refund_id')
                                                        ->constrained('refunds')
                                                                        ->restrictOnDelete();

                                                                                    $table->foreignId('actor_user_id')
                                                                                                    ->nullable()
                                                                                                                    ->constrained('users')
                                                                                                                                    ->nullOnDelete();

                                                                                                                                                $table->string('old_status', 30)->nullable();
                                                                                                                                                            $table->string('new_status', 30);
                                                                                                                                                                        $table->text('note')->nullable();

                                                                                                                                                                                    $table->timestamps();

                                                                                                                                                                                                $table->index(
                                                                                                                                                                                                                ['refund_id', 'created_at'],
                                                                                                                                                                                                                                'refund_status_histories_refund_created_index'
                                                                                                                                                                                                                                            );
                                                                                                                                                                                                                                                    });
                                                                                                                                                                                                                                                        }

                                                                                                                                                                                                                                                            public function down(): void
                                                                                                                                                                                                                                                                {
                                                                                                                                                                                                                                                                        Schema::dropIfExists('refund_status_histories');
                                                                                                                                                                                                                                                                            }
                                                                                                                                                                                                                                                                            };