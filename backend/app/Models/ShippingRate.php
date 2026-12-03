<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingRate extends Model
{
    protected $fillable = [
        'courier', 'service', 'base_cost', 'cost_per_kg',
        'etd_days', 'province', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_cost' => 'integer',
            'cost_per_kg' => 'integer',
            'etd_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Ongkir untuk berat total (gram): base + ceil(kg) * per_kg.
     */
    public function costFor(int $weightGram): int
    {
        $kg = (int) ceil(max($weightGram, 1) / 1000);

        return $this->base_cost + $kg * $this->cost_per_kg;
    }
}
