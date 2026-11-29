<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            if (! Schema::hasColumn('addresses', 'user_id')) {
                $table->foreignId('user_id');
            }

            if (! Schema::hasColumn('addresses', 'label')) {
                $table->string('label', 50);
            }

            if (! Schema::hasColumn('addresses', 'recipient_name')) {
                $table->string('recipient_name', 100);
            }

            if (! Schema::hasColumn('addresses', 'phone')) {
                $table->string('phone', 20);
            }

            if (! Schema::hasColumn('addresses', 'province')) {
                $table->string('province', 100);
            }

            if (! Schema::hasColumn('addresses', 'city')) {
                $table->string('city', 100);
            }

            if (! Schema::hasColumn('addresses', 'district')) {
                $table->string('district', 100);
            }

            if (! Schema::hasColumn('addresses', 'subdistrict')) {
                $table->string('subdistrict', 100);
            }

            if (! Schema::hasColumn('addresses', 'postal_code')) {
                $table->string('postal_code', 10);
            }

            if (! Schema::hasColumn('addresses', 'address_line')) {
                $table->text('address_line');
            }

            if (! Schema::hasColumn('addresses', 'is_default')) {
                $table->boolean('is_default')->default(false);
            }
        });

        $hasUserForeignKey = collect(
            Schema::getForeignKeys('addresses')
        )->contains(
            fn (array $foreignKey) =>
                in_array('user_id', $foreignKey['columns'] ?? [], true)
                && ($foreignKey['foreign_table'] ?? null) === 'users'
        );

        if (! $hasUserForeignKey) {
            Schema::table('addresses', function (Blueprint $table) {
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropForeign(['user_id']);

            $table->dropColumn([
                'user_id',
                'label',
                'recipient_name',
                'phone',
                'province',
                'city',
                'district',
                'subdistrict',
                'postal_code',
                'address_line',
                'is_default',
            ]);
        });
    }
};
