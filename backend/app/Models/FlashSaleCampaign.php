<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlashSaleCampaign extends Model
{
    protected $fillable = [
        'name', 'starts_at', 'ends_at', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(FlashSaleItem::class, 'campaign_id');
    }

    /** Berjalan sekarang (aktif + dalam periode)? */
    public function isRunning(): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $now = now();

        return ($this->starts_at === null || $this->starts_at->lte($now))
            && ($this->ends_at === null || $this->ends_at->gt($now));
    }

    /** Status untuk admin: nonaktif | terjadwal | berlangsung | selesai. */
    public function status(): string
    {
        if (! $this->is_active) {
            return 'nonaktif';
        }
        $now = now();
        if ($this->starts_at !== null && $this->starts_at->gt($now)) {
            return 'terjadwal';
        }
        if ($this->ends_at !== null && $this->ends_at->lte($now)) {
            return 'selesai';
        }

        return 'berlangsung';
    }
}
