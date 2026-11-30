<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Elektronik', 'electronics', 'product', 10],
            ['Fashion', 'fashion', 'product', 20],
            ['Buku', 'books', 'product', 30],
            ['Rumah Tangga', 'home', 'product', 40],
            ['Jasa Edukasi', 'education', 'service', 50],
            ['Lainnya', 'others', 'product', 60],
            ['Kendaraan', 'vehicles', 'product', 70],
            ['Aset (Rumah, Tanah, dan Gedung)', 'assets', 'product', 80],
        ] as [$name, $slug, $type, $sort]) {
            Category::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'type' => $type,
                    'sort_order' => $sort,
                ]
            );
        }
    }
}
