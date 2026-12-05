<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('seller_orders', 'buyer_received_at')) {
                $table->timestamp('buyer_received_at')->nullable()->after('status');
            }

            if (! Schema::hasColumn('seller_orders', 'buyer_received_note')) {
                $table->text('buyer_received_note')->nullable()->after('buyer_received_at');
            }

            if (! Schema::hasColumn('seller_orders', 'seller_accepted_at')) {
                $table->timestamp('seller_accepted_at')->nullable()->after('buyer_received_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('seller_orders', function (Blueprint $table) {
            foreach (['seller_accepted_at', 'buyer_received_note', 'buyer_received_at'] as $column) {
                if (Schema::hasColumn('seller_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
