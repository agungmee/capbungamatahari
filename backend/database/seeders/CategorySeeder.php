<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Kategori toko — persis 4, flat tanpa anak (permintaan pemilik toko):
 * Saus & Dressing, Minyak, Cuka, Bumbu Masak Instant.
 * Semua kategori ditonjolkan di beranda (hanya 4, muat dalam satu baris).
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            ['name' => 'Saus & Dressing', 'slug' => 'saus-dressing', 'icon' => 'cabai', 'color' => '#F2A99B', 'sort_order' => 1],
            ['name' => 'Minyak', 'slug' => 'minyak', 'icon' => 'botol', 'color' => '#F7D486', 'sort_order' => 2],
            ['name' => 'Cuka', 'slug' => 'cuka', 'icon' => 'botol', 'color' => '#EBD8A6', 'sort_order' => 3],
            ['name' => 'Bumbu Masak Instant', 'slug' => 'bumbu-masak-instant', 'icon' => 'sachet', 'color' => '#F0C08A', 'sort_order' => 4],
        ];

        foreach ($tree as $data) {
            $data['is_active'] = true;
            $data['is_featured'] = true;
            Category::updateOrCreate(['slug' => $data['slug']], $data);
        }
    }
}
