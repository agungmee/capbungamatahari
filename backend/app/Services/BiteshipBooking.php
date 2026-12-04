<?php

namespace App\Services;

use App\Models\Order;
use App\Services\Shipping\StoreOrigin;
use Illuminate\Support\Facades\Http;

/**
 * Booking pengiriman otomatis di Biteship untuk pesanan yang dibayar.
 *
 * Dipakai tombol "Proses" di admin (satu-satunya aksi manual yang tersisa):
 * begitu diklik, pengiriman dipesan ke Biteship sehingga nomor resi (waybill),
 * id pesanan Biteship, dan tracking id terisi sendiri. Selanjutnya webhook
 * Biteship yang menuntun status pesanan: picked → dikirim, delivered → selesai
 * (lihat BiteshipWebhook).
 */
final class BiteshipBooking
{
    /**
     * Pemetaan kurir/layanan pada ongkir pesanan ke kode kurir Biteship.
     * Nilai layanan yang tidak dikenal jatuh ke kode pertama kurir tsb.
     */
    private const COURIERS = [
        'jne' => ['company' => 'jne', 'types' => ['reguler' => 'reg', 'yes' => 'yes', 'oke' => 'oke', 'cargo' => 'cargo'], 'default' => 'reg'],
        'j&t' => ['company' => 'jnt', 'types' => ['ez' => 'ez', 'express' => 'express'], 'default' => 'ez'],
        'jnt' => ['company' => 'jnt', 'types' => ['ez' => 'ez', 'express' => 'express'], 'default' => 'ez'],
        'sicepat' => ['company' => 'sicepat', 'types' => ['reguler' => 'standard', 'best' => 'best', 'cargo' => 'cargo', 'economy' => 'economy'], 'default' => 'standard'],
        'anteraja' => ['company' => 'anteraja', 'types' => ['reguler' => 'regular', 'express' => 'express', 'cargo' => 'cargo'], 'default' => 'regular'],
        'tiki' => ['company' => 'tiki', 'types' => ['reguler' => 'regular', 'express' => 'express', 'economy' => 'economy'], 'default' => 'regular'],
    ];

    /**
     * Pesan pengiriman untuk satu pesanan; kembalikan nomor & id Biteship.
     *
     * @return array{biteship_order_id: string, waybill_id: string, tracking_id: string, courier_code: string, service_code: string, price: ?int, status: string}
     *
     * @throws \RuntimeException bila kurir tidak didukung atau API menolak
     */
    public function bookForOrder(Order $order): array
    {
        $snapshot = $order->shipping_snapshot ?? [];
        // Kode resmi dari tarif Biteship saat checkout diutamakan (layanan
        // persis yang dibayar pelanggan, mis. JNE YES bukan REG); pesanan
        // lama / tarif flat jatuh ke pemetaan nama.
        [$company, $type] = ! empty($snapshot['courier_code']) && ! empty($snapshot['service_code'])
            ? [(string) $snapshot['courier_code'], (string) $snapshot['service_code']]
            : $this->courierCodes(
                (string) ($snapshot['courier'] ?? ''),
                (string) ($snapshot['service'] ?? ''),
            );

        $this->assertRealOrigin();

        $address = $order->address_snapshot;

        $payload = [
            'delivery_type' => 'now',
            'origin_contact_name' => StoreOrigin::name(),
            'origin_contact_phone' => StoreOrigin::phone(),
            'origin_address' => StoreOrigin::fullAddress(),
            'origin_postal_code' => StoreOrigin::postalCode(),
            'destination_contact_name' => (string) ($address['recipient'] ?? ''),
            'destination_contact_phone' => (string) ($address['phone'] ?? ''),
            'destination_address' => $this->destinationAddress($address),
            'destination_postal_code' => (string) ($address['postal_code'] ?? ''),
            'courier_company' => $company,
            'courier_type' => $type,
            'order_price' => (int) $order->subtotal,
            'items' => $this->items($order),
        ];

        if ($coordinates = StoreOrigin::coordinates()) {
            $payload['origin_coordinate'] = ['latitude' => $coordinates[0], 'longitude' => $coordinates[1]];
        }

        $response = Http::withToken((string) config('cbm.biteship.api_token'))
            ->timeout(30)
            ->post(rtrim((string) config('cbm.biteship.base_url'), '/').'/v1/orders', $payload);

        $data = $response->json();

        // Pesanan kurir sah bila id Biteship ada. Resi (waybill) untuk
        // sebagian kurir baru terbit setelah dijemput — datang lewat webhook
        // order.waybill_id, jadi boleh kosong di sini.
        if (! $response->successful() || empty($data['id'])) {
            throw new \RuntimeException($this->errorMessage($data, $response->status()));
        }

        return [
            'biteship_order_id' => (string) $data['id'],
            'waybill_id' => (string) ($data['courier']['waybill_id'] ?? ''),
            'tracking_id' => (string) ($data['courier']['tracking_id'] ?? ''),
            'courier_code' => $company,
            'service_code' => $type,
            'price' => isset($data['price']) ? (int) $data['price'] : null,
            'status' => (string) ($data['status'] ?? 'confirmed'),
        ];
    }

    /**
     * Asal pengiriman diambil dari Pengaturan > Alamat Toko. Tolak booking
     * selama datanya belum lengkap/masih contoh — kunci production memanggil
     * kurir sungguhan & memotong saldo.
     */
    private function assertRealOrigin(): void
    {
        $missing = StoreOrigin::missing();

        if ($missing !== []) {
            throw new \RuntimeException(
                'Alamat gudang belum lengkap di Pengaturan > Alamat Toko ('.implode(', ', $missing).').'
            );
        }
    }

    /** @return array{0: string, 1: string} [company, type] */
    private function courierCodes(string $courier, string $service): array
    {
        $key = strtolower(trim($courier));

        $mapping = self::COURIERS[$key] ?? self::COURIERS[str_replace(['&', ' '], ['', ''], $key)] ?? null;

        if ($mapping) {
            return [$mapping['company'], $mapping['types'][strtolower(trim($service))] ?? $mapping['default']];
        }

        // Kurir di luar daftar hardcode (mis. Lion) — cari kode resminya di
        // GET /v1/couriers (courier_code + courier_service_code), di-cache
        // 6 jam. Layanan "JNE Trucking" dari respons rates memakai nama
        // deskriptif — dicocokkan lewat alias di bawah.
        $catalog = $this->courierCatalog();

        $pair = [
            $key.'|'.strtolower(trim($service)),
            $key.'|'.strtolower(trim($service)) === 'jne|jne trucking' ? 'jne|jtr' : '',
        ];

        foreach (array_filter($pair) as $k) {
            if (isset($catalog[$k])) {
                return $catalog[$k];
            }
        }

        throw new \RuntimeException(
            'Kurir "'.$courier.'" tidak didukung booking otomatis Biteship (dukungan: JNE, J&T, SiCepat, Anteraja, TIKI, Lion).'
        );
    }

    /**
     * Katalog kode kurir resmi Biteship: key "nama kurir|nama layanan"
     * (huruf kecil) → [courier_code, courier_service_code].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function courierCatalog(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('biteship.courier_catalog', now()->addHours(6), function () {
            $response = \Illuminate\Support\Facades\Http::withToken((string) config('cbm.biteship.api_token'))
                ->timeout(15)
                ->get(rtrim((string) config('cbm.biteship.base_url', 'https://api.biteship.com'), '/').'/v1/couriers');

            $catalog = [];
            foreach ((array) ($response->json('couriers') ?? []) as $c) {
                $name = strtolower(trim((string) ($c['courier_name'] ?? '')));
                $service = strtolower(trim((string) ($c['courier_service_name'] ?? '')));
                $code = (string) ($c['courier_code'] ?? '');
                $serviceCode = (string) ($c['courier_service_code'] ?? '');
                if ($name !== '' && $service !== '' && $code !== '' && $serviceCode !== '') {
                    $catalog[$name.'|'.$service] = [$code, $serviceCode];
                }
            }

            return $catalog;
        });
    }

    /** Alamat tujuan dalam satu baris untuk pemesanan Biteship. */
    private function destinationAddress(?array $address): string
    {
        $parts = [
            $address['detail'] ?? '',
            $address['district'] ?? '',
            $address['city'] ?? '',
            $address['province'] ?? '',
        ];

        return trim(implode(', ', array_filter($parts)), ', ');
    }

    private function items(Order $order): array
    {
        $order->loadMissing('items.variant');

        return $order->items->map(fn ($item) => [
            'name' => $item->product_name_snapshot !== '' ? $item->product_name_snapshot : $item->sku,
            'price' => (int) $item->unit_price,
            'quantity' => (int) $item->quantity,
            'weight' => (int) ($item->variant?->weight_gram ?? 100),
            'category' => 'fashion',
        ])->all();
    }

    private function errorMessage(mixed $data, int $status): string
    {
        $message = $data['error'] ?? $data['message'] ?? null;

        return is_string($message) && $message !== ''
            ? $message.' (HTTP '.$status.')'
            : 'Biteship menolak pemesanan (HTTP '.$status.').';
    }
}
