<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $fields = [
            'province' => fn (Blueprint $t) => $t->string('province', 100)->nullable(),
            'city' => fn (Blueprint $t) => $t->string('city', 100)->nullable(),
            'district' => fn (Blueprint $t) => $t->string('district', 100)->nullable(),
            'subdistrict' => fn (Blueprint $t) => $t->string('subdistrict', 100)->nullable(),
            'postal_code' => fn (Blueprint $t) => $t->string('postal_code', 10)->nullable(),
            'address_line' => fn (Blueprint $t) => $t->text('address_line')->nullable(),
        ];

        foreach ($fields as $column => $definition) {
            if (!Schema::hasColumn('shops', $column)) {
                Schema::table('shops', fn (Blueprint $table) => $definition($table));
            }
        }
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['province', 'city', 'district', 'subdistrict', 'postal_code', 'address_line'],
            fn ($c) => Schema::hasColumn('shops', $c)
        ));
        if ($columns) Schema::table('shops', fn (Blueprint $t) => $t->dropColumn($columns));
    }
};
