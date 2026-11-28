<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('wallet_id')
                ->constrained('seller_wallets')
                ->restrictOnDelete();

            $table->foreignId('seller_order_id')
                ->nullable()
                ->constrained('seller_orders')
                ->nullOnDelete();

            $table->string('entry_type', 40);
            $table->string('balance_bucket', 20);

            // credit menambah saldo, debit mengurangi saldo.
            $table->enum('direction', ['credit', 'debit']);
            $table->decimal('amount', 15, 2);

            // Saldo bucket setelah transaksi dicatat.
            $table->decimal('balance_after', 15, 2);

            // Identitas sumber transaksi untuk audit dan idempotensi.
            $table->string('source_type', 50)->nullable();
            $table->string('source_id', 100)->nullable();
            $table->string('idempotency_key', 150)->unique();

            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_ledger_entries');
    }
};
