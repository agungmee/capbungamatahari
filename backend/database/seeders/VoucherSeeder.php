<?php

namespace Database\Seeders;

use App\Models\Voucher;
use Illuminate\Database\Seeder;

/**
 * Tiga voucher aktif: potongan persen, gratis ongkir, dan nominal.
 * Jadwal mulai di masa lalu agar langsung bisa dipakai pelanggan.
 */
class VoucherSeeder extends Seeder
{
    public function run(): void
    {
        $vouchers = [
            [
                'code' => 'HEMAT10',
                'type' => 'persen',
                'value' => 10,
                'min_spend' => 100000,
                'max_discount' => 50000,
                'usage_limit' => 100,
                'usage_per_user' => 1,
                'starts_at' => now()->subDays(30),
                'ends_at' => now()->addDays(60),
            ],
            [
                'code' => 'ONGKIRGRATIS',
                'type' => 'gratis_ongkir',
                'value' => 0,
                'min_spend' => 150000,
                'max_discount' => null,
                'usage_limit' => 50,
                'usage_per_user' => 1,
                'starts_at' => now()->subDays(14),
                'ends_at' => now()->addDays(45),
            ],
            [
                'code' => 'BARU15',
                'type' => 'nominal',
                'value' => 15000,
                'min_spend' => 80000,
                'max_discount' => null,
                'usage_limit' => 200,
                'usage_per_user' => 1,
                'starts_at' => now()->subDays(60),
                'ends_at' => now()->addDays(30),
            ],
        ];

        foreach ($vouchers as $v) {
            Voucher::updateOrCreate(['code' => $v['code']], $v + ['rules' => null, 'is_active' => true]);
        }
    }
}
