<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([
            ['Elektronik', 'electronics', 'product', 10],
            ['Fashion', 'fashion', 'product', 20],
            ['Buku', 'books', 'product', 30],
            ['Rumah Tangga', 'home', 'product', 40],
            ['Jasa Edukasi', 'education', 'service', 50],
            ['Lainnya', 'others', 'product', 60],
        ] as [$name, $slug, $type, $sort]) {
            Category::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'type' => $type,
                    'is_active' => true,
                    'sort_order' => $sort,
                ]
            );
        }

        if (! User::query()->where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }
    }
}
