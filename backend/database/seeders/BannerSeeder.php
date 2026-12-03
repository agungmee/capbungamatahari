<?php

namespace Database\Seeders;

use App\Models\Banner;
use Database\Seeders\Concerns\GeneratesSvg;
use Illuminate\Database\Seeder;

/**
 * Banner hero (rasio 16:7, 1600x700) dan promo (1200x400) berupa SVG
 * buatan seeder. Jendela tanggal aktif menutupi "sekarang".
 */
class BannerSeeder extends Seeder
{
    use GeneratesSvg;

    public function run(): void
    {
        $banners = [
            [
                'slug' => 'hero-bumbu-baru',
                'title' => 'Saus & Dressing Baru!',
                'subtitle' => 'Saus, mayones, dan kecap pilihan untuk meja makan',
                'link' => '/kategori/saus-dressing',
                'type' => 'hero',
                'size' => [1600, 700],
                'bg' => '#F2A99B',
                'accent' => '#F7D486',
                'sort_order' => 1,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'slug' => 'hero-promo-rempah',
                'title' => 'Diskon Hingga 30%',
                'subtitle' => 'Minyak goreng dan bumbu masak instant pilihan',
                'link' => '/kategori/bumbu-masak-instant',
                'type' => 'hero',
                'size' => [1600, 700],
                'bg' => '#E57566',
                'accent' => '#F3CFA3',
                'sort_order' => 2,
                'starts_at' => now()->subDays(3),
                'ends_at' => now()->addDays(27),
            ],
            [
                'slug' => 'promo-gratis-ongkir',
                'title' => 'Gratis Ongkir Min. Rp150.000',
                'subtitle' => 'Pakai kode ONGKIRGRATIS saat checkout',
                'link' => '/kategori/minyak',
                'type' => 'promo',
                'size' => [1200, 400],
                'bg' => '#F7D486',
                'accent' => '#F5B0A3',
                'sort_order' => 3,
                'starts_at' => now()->subDays(2),
                'ends_at' => now()->addDays(12),
            ],
        ];

        foreach ($banners as $def) {
            [$w, $h] = $def['size'];
            $path = 'banners/' . $def['slug'] . '.svg';
            $this->writeSvg($path, $this->bannerSvg($w, $h, $def['bg'], $def['accent']));

            Banner::updateOrCreate(
                ['title' => $def['title'], 'type' => $def['type']],
                [
                    'subtitle' => $def['subtitle'],
                    'image_path' => $path,
                    'mobile_image_path' => null,
                    'link' => $def['link'],
                    'starts_at' => $def['starts_at'],
                    'ends_at' => $def['ends_at'],
                    'sort_order' => $def['sort_order'],
                    'is_active' => true,
                ]
            );
        }
    }
}
