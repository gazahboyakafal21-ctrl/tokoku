<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            ['Bimbingan Belajar', 'tutoring', 10],
            ['Desain dan Kreatif', 'creative-services', 20],
            ['Teknologi dan Digital', 'digital-services', 30],
            ['Jasa Rumah Tangga', 'home-services', 40],
            ['Profesional dan Bisnis', 'professional-services', 50],
            ['Acara dan Fotografi', 'event-services', 60],
            ['Jasa Lainnya', 'other-services', 70],
        ];

        foreach ($categories as [$name, $slug, $sortOrder]) {
            $existing = DB::table('categories')
                ->where('slug', $slug)
                ->exists();

            if ($existing) {
                DB::table('categories')
                    ->where('slug', $slug)
                    ->update([
                        'type' => 'service',
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);

                continue;
            }

            DB::table('categories')->insert([
                'name' => $name,
                'slug' => $slug,
                'type' => 'service',
                'is_active' => true,
                'sort_order' => $sortOrder,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep categories in place so listings are never orphaned.
    }
};
