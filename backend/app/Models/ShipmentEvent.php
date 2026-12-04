<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentEvent extends Model
{
    protected $fillable = ['shipment_id', 'biteship_status', 'status', 'note', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** Label status Biteship dalam Bahasa Indonesia untuk timeline. */
    public static function label(string $biteshipStatus): string
    {
        return match ($biteshipStatus) {
            'confirmed' => 'Pesanan kurir dibuat',
            'allocated' => 'Kurir ditugaskan',
            'picking_up' => 'Kurir menuju lokasi penjemputan',
            'picked' => 'Paket dijemput kurir',
            'dropping_off' => 'Paket sedang diantar ke penerima',
            'in_transit' => 'Paket dalam perjalanan',
            'delivered' => 'Paket diterima',
            'on_hold' => 'Pengiriman tertahan',
            'rejected' => 'Paket ditolak',
            'courier_not_found' => 'Kurir tidak ditemukan',
            'return_in_transit' => 'Paket dalam perjalanan kembali ke toko',
            'returned' => 'Paket dikembalikan ke toko',
            'cancelled' => 'Pengiriman dibatalkan',
            'disposed' => 'Paket dimusnahkan',
            'waybill' => 'Nomor resi diterbitkan',
            default => ucfirst(str_replace('_', ' ', $biteshipStatus)),
        };
    }
}
