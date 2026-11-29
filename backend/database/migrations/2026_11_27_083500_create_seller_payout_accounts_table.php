<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('seller_payout_accounts')) {
            Schema::create('seller_payout_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('bank_code', 50);
                $table->text('account_holder');
                $table->text('account_number');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_payout_accounts');
    }
};
