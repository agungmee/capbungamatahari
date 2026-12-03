<?php

namespace Database\Seeders;

use App\Models\ShippingRate;
use Illuminate\Database\Seeder;

/**
 * Tarif pengiriman umum (tanpa batas provinsi, berlaku semua wilayah).
 */
class ShippingRateSeeder extends Seeder
{
    public function run(): void
    {
        $rates = [
            ['courier' => 'JNE', 'service' => 'REG', 'base_cost' => 9000, 'cost_per_kg' => 4000, 'etd_days' => 3],
            ['courier' => 'J&T', 'service' => 'EZ', 'base_cost' => 8000, 'cost_per_kg' => 4500, 'etd_days' => 3],
            ['courier' => 'SiCepat', 'service' => 'ECO', 'base_cost' => 7000, 'cost_per_kg' => 4000, 'etd_days' => 4],
        ];

        foreach ($rates as $r) {
            ShippingRate::updateOrCreate(
                ['courier' => $r['courier'], 'service' => $r['service'], 'province' => null],
                $r + ['is_active' => true]
            );
        }
    }
}
