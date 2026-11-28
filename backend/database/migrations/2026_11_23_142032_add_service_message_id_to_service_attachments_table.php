<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_attachments', function (Blueprint $table) {
            $table->foreignId('service_message_id')
                ->nullable()
                ->after('service_order_id')
                ->constrained('service_messages')
                ->restrictOnDelete();

            $table->index(
                'service_message_id',
                'service_attachments_message_id_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('service_attachments', function (Blueprint $table) {
            $table->dropForeign(['service_message_id']);
            $table->dropIndex('service_attachments_message_id_index');
            $table->dropColumn('service_message_id');
        });
    }
};
