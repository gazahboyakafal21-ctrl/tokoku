
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
        {
                Schema::table('seller_ledger_entries', function (Blueprint $table) {
                            $table->string('idempotency_key', 150)
                                            ->nullable(false)
                                                            ->change();

                                                                        $table->enum('balance_bucket', [
                                                                                        'pending',
                                                                                                        'available',
                                                                                                                    ])->change();
                                                                                                                            });
                                                                                                                                }

                                                                                                                                    public function down(): void
                                                                                                                                        {
                                                                                                                                                Schema::table('seller_ledger_entries', function (Blueprint $table) {
                                                                                                                                                            $table->string('idempotency_key', 150)
                                                                                                                                                                            ->nullable()
                                                                                                                                                                                            ->change();

                                                                                                                                                                                                        $table->string('balance_bucket', 20)->change();
                                                                                                                                                                                                                });
                                                                                                                                                                                                                    }
                                                                                                                                                                                                                    };
                                                                                                                                                                                                                    