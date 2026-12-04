<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Pengaturan toko yang dibaca GET/PATCH /admin/settings:
 * profil toko, rekening bank, nomor WhatsApp, dan metode pembayaran aktif.
 */
class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'store_name' => 'Cap Bunga Matahari',
            'store_email' => 'cv.candrafoodofficial@gmail.com',
            'store_phone' => '021-555-0123',
            'store_address' => 'Jl. Contoh Alamat No. 123, RT 01/RW 02, Menteng, Jakarta Pusat, DKI Jakarta 10310',
            'whatsapp_number' => '6285173056635',
            // Pembayaran manual: transfer BCA + QRIS statis (lihat ManualPayment).
            'bank_accounts' => [
                ['bank' => 'BCA', 'account_number' => '5485229598', 'account_name' => 'Muhammad Ashar Kasbati'],
            ],
            'qris_merchant_name' => 'CANDRA FOOD STORE - GROCERY',
            'payment_methods' => [
                ['method' => 'transfer_bca', 'is_active' => true],
                ['method' => 'transfer_mandiri', 'is_active' => true],
                ['method' => 'transfer_bni', 'is_active' => true],
                ['method' => 'transfer_bri', 'is_active' => true],
                ['method' => 'transfer_permata', 'is_active' => false],
                ['method' => 'ewallet_gopay', 'is_active' => true],
                ['method' => 'ewallet_ovo', 'is_active' => true],
                ['method' => 'ewallet_dana', 'is_active' => false],
                ['method' => 'ewallet_shopeepay', 'is_active' => false],
                ['method' => 'qris', 'is_active' => true],
                ['method' => 'cod', 'is_active' => false],
            ],
        ];

        foreach ($settings as $key => $value) {
            Setting::put($key, $value);
        }
    }
}
