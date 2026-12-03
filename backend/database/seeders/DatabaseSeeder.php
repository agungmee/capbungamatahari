<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Seeder utama. Urut mengikuti dependensi data:
 * users -> kategori -> produk/varian/gambar -> konten promo
 * -> pengaturan -> keranjang/wishlist -> pesanan.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
            BannerSeeder::class,
            PageSeeder::class,
            VoucherSeeder::class,
            SettingSeeder::class,
            ShippingRateSeeder::class,
            CartSeeder::class,
            OrderSeeder::class,
        ]);
    }
}
