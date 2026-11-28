<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_details', function (Blueprint $table) {
            $table->decimal('dp_percentage', 5, 2)
                ->nullable()
                ->after('id');

            $table->unsignedInteger('free_revision_limit')
                ->default(0)
                ->after('dp_percentage');
        });
    }

    public function down(): void
    {
        Schema::table('service_details', function (Blueprint $table) {
            $table->dropColumn([
                'dp_percentage',
                'free_revision_limit',
            ]);
        });
    }
};
