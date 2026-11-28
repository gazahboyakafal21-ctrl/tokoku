<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('service_milestone_id')
                ->nullable();

            $table->index(
                'service_milestone_id',
                'payments_service_milestone_id_index'
            );

            $table->foreign('service_milestone_id')
                ->references('id')
                ->on('service_milestones')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['service_milestone_id']);

            $table->dropIndex(
                'payments_service_milestone_id_index'
            );

            $table->dropColumn('service_milestone_id');
        });
    }
};
