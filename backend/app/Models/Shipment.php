<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id', 'courier', 'service', 'courier_code', 'service_code', 'tracking_number',
        'biteship_order_id', 'biteship_tracking_id', 'biteship_price',
        'status', 'shipped_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'biteship_price' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * Catat satu kejadian tracking (idempoten: status mentah yang sama
     * berturut-turut tidak digandakan, mis. webhook dikirim ulang).
     */
    public function recordEvent(string $biteshipStatus, ?string $status = null, ?string $note = null, $at = null): ?ShipmentEvent
    {
        $last = $this->events()->reorder()->latest('occurred_at')->latest('id')->first();
        if ($last && $last->biteship_status === $biteshipStatus && $biteshipStatus !== 'waybill') {
            return null;
        }

        return $this->events()->create([
            'biteship_status' => $biteshipStatus,
            'status' => $status,
            'note' => $note !== null ? mb_substr($note, 0, 300) : null,
            'occurred_at' => $at ?? now(),
        ]);
    }
}
