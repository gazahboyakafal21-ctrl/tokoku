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
            ['Bimbingan Belajar', 'tutoring', 'service', 60],
            ['Desain dan Kreatif', 'creative-services', 'service', 70],
            ['Teknologi dan Digital', 'digital-services', 'service', 80],
            ['Jasa Rumah Tangga', 'home-services', 'service', 90],
            ['Profesional dan Bisnis', 'professional-services', 'service', 100],
            ['Acara dan Fotografi', 'event-services', 'service', 110],
            ['Jasa Lainnya', 'other-services', 'service', 120],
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
