<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    use HasFactory;

    public const TYPE_PERSEN = 'persen';

    public const TYPE_NOMINAL = 'nominal';

    public const TYPE_GRATIS_ONGKIR = 'gratis_ongkir';

    protected $fillable = [
        'code', 'type', 'value', 'min_spend', 'max_discount',
        'usage_limit', 'usage_per_user', 'starts_at', 'ends_at',
        'rules', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'min_spend' => 'integer',
            'max_discount' => 'integer',
            'usage_limit' => 'integer',
            'usage_per_user' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(VoucherUsage::class);
    }
}
