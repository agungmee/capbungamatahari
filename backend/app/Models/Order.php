<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    public const TRANSITIONS = [
        'menunggu_pembayaran' => ['dibayar', 'kedaluwarsa', 'dibatalkan'],
        'dibayar' => ['diproses', 'dibatalkan'],
        'diproses' => ['dikirim', 'dibatalkan'],
        'dikirim' => ['selesai', 'dikembalikan'],
        'draft' => ['menunggu_pembayaran', 'dibatalkan'],
        'selesai' => [],
        'dibatalkan' => [],
        'kedaluwarsa' => [],
        'dikembalikan' => [],
    ];

    public const STATUS_AWAITING = 'menunggu_pembayaran';

    protected $fillable = [
        'order_number', 'user_id', 'guest_token', 'status', 'subtotal', 'shipping_cost',
        'discount', 'total', 'payment_method', 'address_snapshot',
        'shipping_snapshot', 'voucher_code', 'notes', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'shipping_cost' => 'integer',
            'discount' => 'integer',
            'total' => 'integer',
            'address_snapshot' => 'array',
            'shipping_snapshot' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
