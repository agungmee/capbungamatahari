<?php

namespace App\Services\Shipping;

use App\Models\ShippingRate;
use Illuminate\Support\Facades\Log;

/**
 * Driver flat: tarif dari tabel shipping_rates (base + per kg),
 * diurutkan termurah. Driver rajaongkir aktif bila API key diisi.
 */
class ShippingService
{
    /**
     * @param  array{province?: string, city?: string}  $address
     * @return list<array{courier: string, service: string, cost: int, etd_days: int}>
     */
    public function rates(array $address, int $totalWeightGram): array
    {
        if (config('cbm.shipping_driver') === 'biteship' && config('cbm.biteship.api_token')) {
            $rates = $this->biteshipRates($address, $totalWeightGram);
            if ($rates !== []) {
                return $rates;
            }
            // Fallback: saldo Biteship habis / alamat toko belum lengkap /
            // tujuan tak dikenal → pakai tarif flat lokal agar checkout tetap jalan.
        }

        if (config('cbm.shipping_driver') === 'rajaongkir' && config('cbm.rajaongkir.api_key')) {
            $rates = $this->rajaongkirRates($address, $totalWeightGram);
            if ($rates !== []) {
                return $rates;
            }
        }

        $province = $address['province'] ?? null;

        $rates = ShippingRate::query()
            ->where('is_active', true)
            // Kurir tanpa tarif lokal (base & per kg keduanya nol — baris
            // penanda pengguna ongkir Biteship) tidak ditawarkan sebagai
            // tarif flat: menampilkan Rp0 akan dianggap gratis padahal
            // biaya aslinya dihitung API Biteship.
            ->where(function ($q) {
                $q->where('base_cost', '>', 0)->orWhere('cost_per_kg', '>', 0);
            })
            ->where(function ($q) use ($province) {
                $q->whereNull('province');
                if ($province) {
                    $q->orWhere('province', 'ilike', '%'.$province.'%');
                }
            })
            ->get()
            ->map(fn (ShippingRate $r) => [
                'courier' => $r->courier,
                'service' => $r->service,
                'cost' => $r->costFor($totalWeightGram),
                'etd_days' => $r->etd_days,
            ])
            ->sortBy('cost')
            ->values()
            ->all();

        return $rates;
    }

    /**
     * Cari tarif yang cocok persis dengan courier+service+kost yang diminta checkout.
     *
     * @return array{courier: string, service: string, cost: int, etd_days: int}|null
     */
    public function match(array $address, int $totalWeightGram, string $courier, string $service, int $cost): ?array
    {
        return collect($this->rates($address, $totalWeightGram))
            ->first(fn ($r) => strcasecmp($r['courier'], $courier) === 0
                && strcasecmp($r['service'], $service) === 0
                && $r['cost'] === $cost);
    }

    /**
     * Integrasi Biteship (SHIPPING_DRIVER=biteship): ongkir real-time per
     * tujuan. Asal = alamat toko (koordinat di Pengaturan), tujuan = area
     * kecamatan/kota dari alamat pelanggan (Maps API areas?keyword=).
     *
     * Gagal (saldo habis, alamat toko belum lengkap, tujuan tak dikenal,
     * timeout) → return [] supaya caller jatuh ke driver flat.
     *
     * @return list<array{courier: string, service: string, cost: int, etd_days: int}>
     */
    protected function biteshipRates(array $address, int $totalWeightGram): array
    {
        $token = (string) config('cbm.biteship.api_token');
        if ($token === '') {
            return [];
        }

        $base = rtrim((string) config('cbm.biteship.base_url', 'https://api.biteship.com'), '/');
        $http = \Illuminate\Support\Facades\Http::withToken($token)->timeout(20);

        try {
            // 1) Asal pengiriman: Pengaturan > Alamat Toko. Belum lengkap /
            //    masih alamat contoh -> tarif flat sampai admin melengkapi.
            if (! StoreOrigin::isReady()) {
                Log::info('biteship.rates_skip', ['reason' => 'alamat toko belum lengkap', 'missing' => StoreOrigin::missing()]);

                return [];
            }
            // Koordinat opsional (hanya untuk kurir instan).
            [$originLat, $originLng] = StoreOrigin::coordinates() ?? [null, null];

            // 2) Tujuan: cari area_id (kecamatan dulu, lalu kota).
            $candidates = array_values(array_filter([
                trim((string) ($address['district'] ?? '')).' '.trim((string) ($address['city'] ?? '')),
                (string) ($address['district'] ?? ''),
                (string) ($address['city'] ?? ''),
            ]));

            $destinationAreaId = null;
            foreach ($candidates as $keyword) {
                if (trim($keyword) === '') {
                    continue;
                }
                $areas = $http->get($base.'/v1/maps/areas', ['keyword' => $keyword])->json('areas') ?? [];
                if ($areas !== []) {
                    $destinationAreaId = $areas[0]['id'] ?? null;
                    break;
                }
            }
            if (! $destinationAreaId) {
                Log::info('biteship.rates_skip', ['reason' => 'tujuan tak dikenal Maps API', 'address' => $candidates]);

                return [];
            }

            // 2b) Asal: area_id dari alamat gudang (Pengaturan > Alamat Toko).
            // PENTING: tanpa origin_area_id, Biteship tak bisa menentukan
            // zona asal dan mengembalikan tarif statis Rp56.000 utk semua
            // rute; dgn asal yang jelas, tarif zona asli terpakai
            // (terverifikasi: JNE Reguler Jaktim → Jaktim = Rp9.000).
            $originAreaId = $this->originAreaId($http, $base);

            // 3) Kurir aktif dari pengaturan ekspedisi → kode Biteship (huruf kecil).
            $couriers = \App\Models\ShippingRate::where('is_active', true)
                ->pluck('courier')
                ->map(fn (string $c) => match (preg_replace('/[^a-z&]/i', '', strtolower($c))) {
                    // 'J&T' → 'j&t' (tanda & dipertahankan filter pertama).
                    'j&t' => 'jnt',
                    'jt' => 'jnt',
                    'jnt' => 'jnt',
                    'sicepat' => 'sicepat',
                    'jne' => 'jne',
                    'tiki' => 'tiki',
                    'pos' => 'pos',
                    'anteraja' => 'anteraja',
                    'ninja' => 'ninja',
                    default => preg_replace('/[^a-z0-9]/', '', strtolower($c)),
                })
                ->filter()
                ->unique()
                ->implode(',');
            if ($couriers === '') {
                $couriers = 'jne,sicepat,jnt,anteraja,tiki';
            }

            // 4) DUA permintaan tarif — temuan penting perilaku Biteship:
            //  - berbasis AREA (origin/destination_area_id): tarif zona
            //    (JNE Reguler jauh lebih murah) tapi MENAWARKAN SEDIKIT KURIR
            //    (hanya JNE);
            //  - berbasis KODE POS (origin/destination_postal_code string):
            //    KURIR LENGKAP (J&T, SiCepat, Anteraja, TIKI …) dgn tarif
            //    umum. Hasil digabung — tarif zona diprioritaskan utk layanan
            //    yang tersedia, layanan lain diambil dari tarif umum.
            $item = [[
                'name' => 'Paket Cap Bunga Matahari',
                'quantity' => 1,
                'weight' => max(1, $totalWeightGram),
                'category' => 'fashion',
            ]];

            $panggilanZona = $http->post($base.'/v1/rates/couriers', [
                'origin_postal_code' => (int) StoreOrigin::postalCode(),
                'origin_area_id' => $originAreaId,
                'destination_area_id' => $destinationAreaId,
                'couriers' => $couriers,
                'items' => $item,
            ] + ($originLat !== null ? ['origin_latitude' => $originLat, 'origin_longitude' => $originLng] : []));

            $destinationPostal = trim((string) ($address['postal_code'] ?? ''));
            $panggilanLengkap = $http->post($base.'/v1/rates/couriers', [
                // Kode pos dikirim sebagai string (permintaan API menolak angka).
                'origin_postal_code' => StoreOrigin::postalCode(),
                'destination_postal_code' => $destinationPostal,
                'couriers' => $couriers,
                'items' => $item,
            ] + ($originLat !== null ? ['origin_latitude' => $originLat, 'origin_longitude' => $originLng] : []));

            if (! $panggilanZona->ok() && ! $panggilanLengkap->ok()) {
                // Termasuk "No sufficient balance" — biarkan fallback flat
                // sampai saldo Biteship di-top-up.
                Log::warning('biteship.rates_failed', [
                    'zona' => $panggilanZona->status(),
                    'lengkap' => $panggilanLengkap->status(),
                    'body' => \Illuminate\Support\Str::limit($panggilanLengkap->body(), 300),
                ]);

                return [];
            }

            $digabung = [];
            foreach ([$panggilanLengkap, $panggilanZona] as $respons) {
                foreach (($respons->ok() ? ($respons->json('pricing') ?? []) : []) as $p) {
                    // Kunci: kode kurir bila ada, kalau tidak pakai nama.
                    $kode = strtolower(trim((string) ($p['courier_code'] ?? $p['courier_name'] ?? '')));
                    $kunci = $kode.'|'.strtolower((string) ($p['courier_service_name'] ?? ''));
                    $digabung[$kunci] = $p; // zona (terakhir) menimpa tarif umum
                }
            }

            $rates = collect($digabung)
                ->map(fn (array $p) => [
                    'courier' => (string) ($p['courier_name'] ?? strtoupper((string) ($p['courier_code'] ?? ''))),
                    'service' => (string) ($p['courier_service_name'] ?? ''),
                    'cost' => (int) ($p['price'] ?? 0),
                    'etd_days' => (int) (($p['shipment_duration_range'] ?? 1) > 0 && str_contains(strtolower((string) ($p['shipment_duration_unit'] ?? 'days')), 'hour')
                        ? 1
                        : ($p['shipment_duration_range'] ?? 1)),
                ])
                ->filter(fn (array $r) => $r['service'] !== '' && $r['cost'] > 0)
                ->sortBy('cost')
                ->values()
                ->all();

            // Gerbang kewajaran hanya bila zona asal TIDAK terdeteksi: tanpa
            // origin_area_id Biteship bisa mengembalikan tarif statis (mis.
            // Rp56.000 untuk semua rute). Dengan zona asal yang jelas, tarif
            // Biteship adalah ongkos riil — menggantinya dengan tarif flat
            // membuat toko menanggung selisih (Kediri → Medan JNE Rp57.000
            // sempat tampil Rp9.000).
            return $originAreaId === null
                ? $this->sanityFilter($rates, $address, $totalWeightGram)
                : $rates;
        } catch (\Throwable $e) {
            Log::warning('biteship.rates_exception', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Gerbang kewajaran tarif Biteship vs tarif flat lokal.
     *
     * Kasus nyata: akun Biteship mengembalikan JNE Reguler Rp56.000/kg untuk
     * SEMUA rute (termasuk dalam kota Jaktim → Jaktel) sementara tarif flat
     * lokal utk layanan yang sama wajar (Rp13.000 utk 1 kg). Tarif yang
     * melompat > 2,5× tarif flat dipakai dengan harga flat-nya — tarif flat
     * adalah tarif toko yang berlaku utk kurir+layanan tsb. Layanan tanpa
     * pembanding flat tetap dipercaya apa adanya.
     *
     * @param  list<array{courier: string, service: string, cost: int, etd_days: int}>  $rates
     * @return list<array{courier: string, service: string, cost: int, etd_days: int}>
     */
    private function sanityFilter(array $rates, array $address, int $totalWeightGram): array
    {
        $province = $address['province'] ?? null;

        $flats = ShippingRate::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('base_cost', '>', 0)->orWhere('cost_per_kg', '>', 0);
            })
            ->where(function ($q) use ($province) {
                $q->whereNull('province');
                if ($province) {
                    $q->orWhere('province', 'ilike', '%'.$province.'%');
                }
            })
            ->get()
            ->mapWithKeys(fn (ShippingRate $r) => [
                strtolower($r->courier).'|'.$this->normService($r->service) => $r->costFor($totalWeightGram),
            ]);

        return array_map(function (array $r) use ($flats) {
            $flat = $flats->get(strtolower($r['courier']).'|'.$this->normService($r['service']));
            if ($flat === null || $r['cost'] <= 2.5 * $flat) {
                return $r;
            }
            Log::warning('biteship.rate_sanity_substituted', [
                'courier' => $r['courier'],
                'service' => $r['service'],
                'biteship' => $r['cost'],
                'flat' => $flat,
            ]);

            $r['cost'] = $flat;

            return $r;
        }, array_values($rates));
    }

    /** Samakan nama layanan tarif lokal dan Biteship (REG ≡ Reguler, dst.). */
    private function normService(string $service): string
    {
        $s = strtolower(trim($service));

        return match (true) {
            in_array($s, ['reg', 'reguler', 'regular', 'standard'], true) => 'reg',
            str_contains($s, 'trucking'), str_contains($s, 'cargo') => 'cargo',
            str_contains($s, 'ez') => 'ez',
            str_contains($s, 'eco'), str_contains($s, 'economy') => 'eco',
            default => $s,
        };
    }

    /**
     * Area asal pengiriman dari alamat gudang (Pengaturan > Alamat Toko),
     * di-cache 24 jam. Keyword: kecamatan + kota, lalu kota, lalu provinsi.
     */
    private function originAreaId($http, string $base): ?string
    {
        $district = StoreOrigin::district();
        $city = StoreOrigin::city();
        $province = StoreOrigin::province();

        $candidates = array_values(array_filter([
            trim($district.' '.$city),
            $city,
            $province,
        ]));

        if ($candidates === []) {
            return null;
        }

        $cacheKey = 'biteship.origin_area:'.md5(implode('|', $candidates));

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addDay(), function () use ($candidates, $http, $base) {
            foreach ($candidates as $keyword) {
                try {
                    $areas = $http->get($base.'/v1/maps/areas', ['keyword' => $keyword])->json('areas') ?? [];
                } catch (\Throwable) {
                    return null;
                }
                if ($areas !== []) {
                    return (string) ($areas[0]['id'] ?? '');
                }
            }

            return null;
        }) ?: null;
    }

    /**
     * Integrasi RajaOngkir (opsional). Gagal → return [] (fallback flat).
     *
     * @return list<array{courier: string, service: string, cost: int, etd_days: int}>
     */
    protected function rajaongkirRates(array $address, int $totalWeightGram): array
    {
        try {
            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'key' => config('cbm.rajaongkir.api_key'),
            ])->post(rtrim(config('cbm.rajaongkir.base_url'), '/').'/cost', [
                'origin' => '151', // Jakarta
                'destination' => $address['city'] ?? '151',
                'weight' => max($totalWeightGram, 1),
                'courier' => 'jne:j&t:si_cepat',
            ]);

            if (! $response->ok()) {
                return [];
            }

            $results = [];
            foreach ($response->json('rajaongkir.results', []) as $result) {
                foreach ($result['costs'] ?? [] as $cost) {
                    $results[] = [
                        'courier' => strtoupper($result['code']),
                        'service' => $cost['service'],
                        'cost' => (int) ($cost['cost'][0]['value'] ?? 0),
                        'etd_days' => (int) preg_replace('/\D+/', '', $cost['cost'][0]['etd'] ?? '1') ?: 1,
                    ];
                }
            }

            usort($results, fn ($a, $b) => $a['cost'] <=> $b['cost']);

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }
}
