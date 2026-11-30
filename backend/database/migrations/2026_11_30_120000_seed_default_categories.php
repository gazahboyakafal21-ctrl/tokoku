<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            ['Elektronik', 'electronics', 'product', 10],
            ['Fashion', 'fashion', 'product', 20],
            ['Buku', 'books', 'product', 30],
            ['Rumah Tangga', 'home', 'product', 40],
            ['Jasa Edukasi', 'education', 'service', 50],
            ['Lainnya', 'others', 'product', 60],
            ['Kendaraan', 'vehicles', 'product', 70],
            ['Aset (Rumah, Tanah, dan Gedung)', 'assets', 'product', 80],
        ];

        foreach ($categories as [$name, $slug, $type, $sort]) {
            $existing = DB::table('categories')
                ->where('slug', $slug)
                ->exists();

            if ($existing) {
                DB::table('categories')
                    ->where('slug', $slug)
                    ->update([
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);

                continue;
            }

            DB::table('categories')->insert([
                'name' => $name,
                'slug' => $slug,
                'type' => $type,
                'is_active' => true,
                'sort_order' => $sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Data kategori tidak dihapus saat rollback.
    }
};
