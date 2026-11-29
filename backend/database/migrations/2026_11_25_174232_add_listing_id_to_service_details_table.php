<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_details', function (Blueprint $table) {
            if (!Schema::hasColumn('service_details', 'listing_id')) {
                $table->foreignId('listing_id');
            }
        });

        if (!Schema::hasIndex('service_details', ['listing_id'], 'unique')) {
            Schema::table('service_details', fn (Blueprint $table) => $table->unique('listing_id'));
        }

        if (!$this->hasForeignKey()) {
            Schema::table('service_details', function (Blueprint $table) {
                $table->foreign('listing_id')->references('id')->on('listings')->cascadeOnDelete();
            });
        }
    }

    private function hasForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('service_details'))->contains(
            fn (array $fk) =>
                in_array('listing_id', $fk['columns'] ?? [], true)
                && ($fk['foreign_table'] ?? null) === 'listings'
        );
    }

    public function down(): void
    {
        Schema::table('service_details', function (Blueprint $table) {
            $table->dropForeign(['listing_id']);
            $table->dropUnique(['listing_id']);
            $table->dropColumn('listing_id');
        });
    }
};
