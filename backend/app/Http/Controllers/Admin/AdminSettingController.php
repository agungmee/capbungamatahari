<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Setting;
use App\Models\ShippingRate;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * GET/PATCH /admin/settings — shape:
 * {store_name, store_email, store_phone, store_address (+district/city/province/
 *  postal_code/latitude/longitude untuk asal ekspedisi), store_logo_url,
 *  store_favicon_url, whatsapp_number, couriers (aktif saja — harga &
 *  estimasi ongkir otomatis dari Biteship, rekening bank dihapus: Mayar).}.
 * POST /admin/settings/brand — upload logo/favicon (field type: logo|favicon).
 * GET  /admin/biteship/couriers — daftar ekspedisi dari Biteship (bukan hardcode).
 */
class AdminSettingController extends Controller
{
    use RespondsJson;

    private const SCALAR_KEYS = [
        'store_name', 'store_email', 'store_phone', 'store_address', 'whatsapp_number',
        // Alamat lengkap untuk kebutuhan ekspedisi (asal pengiriman Biteship)
        'store_district', 'store_city', 'store_province', 'store_postal_code',
        'store_latitude', 'store_longitude',
        // Brand: URL hasil upload logo & favicon
        'store_logo_url', 'store_favicon_url',
        // Pembayaran manual: nama merchant di QRIS statis
        'qris_merchant_name',
    ];

    public function show()
    {
        return $this->ok($this->current());
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'store_name' => ['sometimes', 'string', 'max:150'],
            'store_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'store_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'store_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'store_district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'store_city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'store_province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'store_postal_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'store_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'store_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'store_logo_url' => ['sometimes', 'nullable', 'string', 'max:300'],
            'store_favicon_url' => ['sometimes', 'nullable', 'string', 'max:300'],
            'qris_merchant_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            // Rekening tujuan transfer manual (entri BCA dipakai di checkout).
            'bank_accounts' => ['sometimes', 'array', 'max:5'],
            'bank_accounts.*.bank' => ['required_with:bank_accounts', 'string', 'max:30'],
            'bank_accounts.*.account_number' => ['required_with:bank_accounts', 'regex:/^[0-9]{6,20}$/'],
            'bank_accounts.*.account_name' => ['required_with:bank_accounts', 'string', 'max:100'],
            'couriers' => ['sometimes', 'array'],
            'couriers.*.courier' => ['required_with:couriers', 'string', 'max:50'],
            'couriers.*.service' => ['required_with:couriers', 'string', 'max:50'],
            'couriers.*.cost' => ['nullable', 'integer', 'min:0'],
            'couriers.*.etd_days' => ['nullable', 'integer', 'min:0'],
            'couriers.*.is_active' => ['sometimes'],
        ]);

        // Simpan key scalars + array ke tabel settings
        $patch = [];
        foreach (self::SCALAR_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                // Nilai kosong untuk pengaturan "tidak mengirim" — jangan
                // menimpa yang sudah terisi:
                // - koordinat gudang (asal ongkir),
                // - logo & favicon (bisa dikosongkan form saat preview
                //   gagal dimuat; mengganti berkas cukup lewat unggah).
                if ($data[$key] === null
                    && in_array($key, ['store_latitude', 'store_longitude', 'store_logo_url', 'store_favicon_url'], true)) {
                    continue;
                }
                $patch[$key] = $data[$key];
            }
        }

        if (array_key_exists('bank_accounts', $data)) {
            $patch['bank_accounts'] = array_values(array_map(fn ($a) => [
                'bank' => trim($a['bank']),
                'account_number' => $a['account_number'],
                'account_name' => trim($a['account_name']),
            ], $data['bank_accounts']));
        }

        if ($patch !== []) {
            Setting::merge($patch);
        }

        // Couriers → tabel shipping_rates (upsert per courier+service)
        if (array_key_exists('couriers', $data)) {
            foreach ($data['couriers'] as $row) {
                $exists = ShippingRate::where('courier', $row['courier'])
                    ->where('service', $row['service'])
                    ->first();

                $isActive = array_key_exists('is_active', $row)
                    ? (filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $row['is_active'])
                    : true;

                if ($exists) {
                    // Harga & estimasi lokal tidak diatur manual lagi (ongkir
                    // dari Biteship) — hanya toggle keaktifan layanan.
                    $exists->update(['is_active' => $isActive]);
                } else {
                    ShippingRate::create([
                        'courier' => $row['courier'],
                        'service' => $row['service'],
                        'base_cost' => (int) ($row['cost'] ?? 0),
                        'cost_per_kg' => 0,
                        'etd_days' => (int) ($row['etd_days'] ?? 0),
                        'is_active' => $isActive,
                    ]);
                }
            }
        }

        return $this->ok($this->current());
    }

    /**
     * POST /admin/settings/brand {type: logo|favicon, file} — upload aset brand
     * ke storage/app/public/brand/ (di-serve /storage/brand/...). Menimpa file
     * sebelumnya agar URL di settings tetap stabil.
     */
    /**
     * POST /admin/settings/qris {file} — gambar QRIS statis toko, tampil di
     * halaman pembayaran pelanggan (publik: /storage/payment/qris.*).
     */
    public function uploadQris(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $path = $file->storeAs('payment', 'qris.'.$ext, 'public');

        if ($path === false) {
            return $this->fail('Gagal menyimpan file.', 500);
        }

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $old) {
            $oldPath = 'payment/qris.'.$old;
            if ($oldPath !== $path && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $url = '/storage/'.$path.'?v='.time();
        Setting::put('qris_image', $url);

        return $this->ok(['qris_image' => $url]);
    }

    public function uploadBrand(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['logo', 'favicon'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,svg,ico', 'max:2048'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $path = $file->storeAs('brand', $data['type'].'.'.$ext, 'public');

        if ($path === false) {
            return $this->fail('Gagal menyimpan file.', 500);
        }

        // Bersihkan ekstensi lama agar tidak menumpuk. $path dari storeAs
        // sudah berprefix 'brand/' — komparasi tanpa penambahan ganda
        // (versi lama menghapus file barunya sendiri; itu penyebab logo
        // pernah hilang dari disk).
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'ico'] as $old) {
            $oldPath = 'brand/'.$data['type'].'.'.$old;
            if ($oldPath !== $path && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $key = $data['type'] === 'logo' ? 'store_logo_url' : 'store_favicon_url';
        // ?v=... membuat URL berubah tiap unggahan: browser/CDN menganggapnya
        // berkas baru, jadi logo langsung berganti tanpa menunggu masa cache
        // statis (nginx memberi max-age 7 hari untuk /storage/*).
        $url = '/storage/'.$path.'?v='.time();
        Setting::put($key, $url);
        // Situasi publik membaca brand lewat cache singkat — bersihkan
        // agar logo/favicon baru langsung terpakai tanpa menunggu kedaluwarsa.
        \Illuminate\Support\Facades\Cache::forget('brand.public');

        return $this->ok([$key => $url]);
    }

    /**
     * GET /admin/biteship/couriers — daftar layanan ekspedisi resmi dari API
     * Biteship (digroup per kurir), untuk pemilihan di tab Ekspedisi.
     */
    public function biteshipCouriers()
    {
        $token = (string) config('cbm.biteship.api_token');

        if ($token === '') {
            return $this->fail('BITE_API_TOKEN belum diisi di .env server.', 422);
        }

        $base = rtrim((string) config('cbm.biteship.base_url', 'https://api.biteship.com'), '/');

        try {
            $response = Http::withToken($token)->timeout(20)->get($base.'/v1/couriers');
        } catch (\Throwable $e) {
            return $this->fail('Gagal menghubungi Biteship: '.$e->getMessage(), 502);
        }

        if (! $response->ok()) {
            return $this->fail('Biteship menolak permintaan (HTTP '.$response->status().').', 502);
        }

        $couriers = collect($response->json('couriers') ?? [])
            ->filter(fn ($c) => ! empty($c['courier_code']) && ! empty($c['courier_service_name']))
            ->groupBy(fn ($c) => $c['courier_code'])
            ->map(fn ($rows, $code) => [
                'code' => (string) $code,
                'name' => (string) ($rows->first()['courier_name'] ?? strtoupper($code)),
                'services' => $rows->map(fn ($c) => (string) $c['courier_service_name'])->unique()->values()->all(),
            ])
            ->values()
            ->sortBy('name')
            ->values()
            ->all();

        return $this->ok(['couriers' => $couriers]);
    }

    protected function current(): array
    {
        return [
            'store_name' => Setting::get('store_name', config('app.name')),
            'store_email' => Setting::get('store_email'),
            'store_phone' => Setting::get('store_phone'),
            'store_address' => Setting::get('store_address'),
            'store_district' => Setting::get('store_district'),
            'store_city' => Setting::get('store_city'),
            'store_province' => Setting::get('store_province'),
            'store_postal_code' => Setting::get('store_postal_code'),
            'store_latitude' => Setting::get('store_latitude'),
            'store_longitude' => Setting::get('store_longitude'),
            'store_logo_url' => Setting::get('store_logo_url'),
            'store_favicon_url' => Setting::get('store_favicon_url'),
            'whatsapp_number' => Setting::get('whatsapp_number'),
            'bank_accounts' => array_values(Setting::get('bank_accounts', []) ?: []),
            'qris_image' => Setting::get('qris_image'),
            'qris_merchant_name' => Setting::get('qris_merchant_name'),
            // Kesiapan asal pengiriman Biteship (dari kolom Alamat Toko).
            'shipping_origin' => [
                'ready' => \App\Services\Shipping\StoreOrigin::isReady(),
                'missing' => \App\Services\Shipping\StoreOrigin::missing(),
                'full_address' => \App\Services\Shipping\StoreOrigin::fullAddress(),
                'biteship_live' => str_starts_with((string) config('cbm.biteship.api_token'), 'biteship_live.')
                    && config('cbm.shipping_driver') === 'biteship',
            ],
            'couriers' => ShippingRate::orderBy('courier')->orderBy('service')->get()
                ->map(fn (ShippingRate $r) => [
                    'courier' => $r->courier,
                    'service' => $r->service,
                    'cost' => (int) $r->base_cost,
                    'etd_days' => (int) $r->etd_days,
                    'is_active' => (bool) $r->is_active,
                ])->values()->all(),
        ];
    }
}
