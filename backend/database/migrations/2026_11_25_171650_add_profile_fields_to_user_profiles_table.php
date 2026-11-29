<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('user_profiles', 'user_id')) {
                $table->foreignId('user_id');
            }

            if (! Schema::hasColumn('user_profiles', 'username')) {
                $table->string('username', 50)->nullable();
            }

            if (! Schema::hasColumn('user_profiles', 'phone')) {
                $table->string('phone', 20)->nullable();
            }

            if (! Schema::hasColumn('user_profiles', 'avatar_path')) {
                $table->string('avatar_path')->nullable();
            }

            if (! Schema::hasColumn('user_profiles', 'bio')) {
                $table->text('bio')->nullable();
            }
        });

        if (! Schema::hasIndex('user_profiles', ['user_id'], 'unique')) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->unique('user_id');
            });
        }

        if (! Schema::hasIndex('user_profiles', ['username'], 'unique')) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->unique('username');
            });
        }

        $foreignKeys = Schema::getForeignKeys('user_profiles');

        $hasUserForeignKey = collect($foreignKeys)->contains(
            fn (array $foreignKey) =>
                in_array('user_id', $foreignKey['columns'] ?? [], true)
                && ($foreignKey['foreign_table'] ?? null) === 'users'
        );

        if (! $hasUserForeignKey) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropUnique(['username']);

            $table->dropColumn([
                'user_id',
                'username',
                'phone',
                'avatar_path',
                'bio',
            ]);
        });
    }
};
