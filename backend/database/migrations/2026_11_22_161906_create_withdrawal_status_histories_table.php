
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
        {
                Schema::create('withdrawal_status_histories', function (Blueprint $table) {
                            $table->id();

                                        $table->foreignId('withdrawal_request_id')
                                                        ->constrained('withdrawal_requests')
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
                                                                                                                                                                                                                ['withdrawal_request_id', 'created_at'],
                                                                                                                                                                                                                                'withdrawal_status_histories_request_created_index'
                                                                                                                                                                                                                                            );
                                                                                                                                                                                                                                                    });
                                                                                                                                                                                                                                                        }

                                                                                                                                                                                                                                                            public function down(): void
                                                                                                                                                                                                                                                                {
                                                                                                                                                                                                                                                                        Schema::dropIfExists('withdrawal_status_histories');
                                                                                                                                                                                                                                                                            }
                                                                                                                                                                                                                                                                            };
                                                                                                                                                                                                                                                                            