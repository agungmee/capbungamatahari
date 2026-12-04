<?php

use Illuminate\Support\Facades\Http;

use function Pest\Laravel\postJson;

/*
| Gerbang kewajaran ongkir: tarif Biteship yang melompat jauh di atas tarif
| flat lokal utk kurir+layanan sama dibuang (kasus nyata: JNE Reguler
| Rp56.000/kg untuk semua rute termasuk dalam kota). Bila semua dibuang,
| checkout memakai tarif flat sepenuhnya.
*/

function aturKoordinatToko(): void
{
    config(['cbm.shipping_driver' => 'biteship', 'cbm.biteship.api_token' => 'biteship_live.x']);
    setStoreOrigin();
    \App\Models\Setting::put('store_latitude', -6.1869);
    \App\Models\Setting::put('store_longitude', 106.9166);
}

function fakeBiteshipAnomali(bool $originAreaKnown = false): void
{
    aturKoordinatToko();

    Http::fake([
        // Zona asal (alamat gudang) tak dikenal Maps API kecuali diminta —
        // kondisi yang dulu memicu tarif statis Rp56.000 untuk semua rute.
        'api.biteship.com/v1/maps/areas*' => function ($request) use ($originAreaKnown) {
            $origin = str_contains((string) ($request['keyword'] ?? ''), 'Pulo Gadung')
                || in_array($request['keyword'] ?? '', ['Jakarta Timur', 'DKI Jakarta'], true);

            return Http::response(['areas' => $origin && ! $originAreaKnown ? [] : [
                ['id' => 'IDNP6IDNC148IDND841', 'name' => 'Pancoran, Jakarta Selatan, DKI Jakarta. 12740'],
            ]]);
        },
        'api.biteship.com/v1/rates/couriers' => Http::response([
            'success' => true,
            'pricing' => [
                ['courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'price' => 56000, 'shipment_duration_range' => 5, 'shipment_duration_unit' => 'days'],
                ['courier_name' => 'JNE', 'courier_service_name' => 'JNE Trucking', 'price' => 115000, 'shipment_duration_range' => 9, 'shipment_duration_unit' => 'days'],
            ],
        ], 200),
    ]);
}

it('membuang tarif biteship yang tak wajar dan memakai tarif flat lokal', function () {
    makeShippingRates(); // pembanding flat: JNE REG 9.000 + 4.000/kg
    fakeBiteshipAnomali();

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 1000,
    ]);
    $response->assertStatus(200);

    // JNE Reguler anomali (56.000 > 2,5 × 13.000 flat) → memakai harga flat.
    $reguler = collect($response->json('data'))->first(
        fn ($r) => strcasecmp($r['courier'], 'JNE') === 0 && strcasecmp($r['service'], 'Reguler') === 0
    );
    expect($reguler)->not->toBeNull()
        ->and($reguler['cost'])->toBe(13000); // 9.000 + 4.000 × 1 kg (flat)
});

it('memakai tarif biteship apa adanya bila zona asal gudang diketahui (rute jauh)', function () {
    makeShippingRates();
    fakeBiteshipAnomali(originAreaKnown: true);

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 1000,
    ])->assertStatus(200);

    // Tarif riil (mis. Kediri → Medan) tidak boleh diganti tarif flat murah.
    $reguler = collect($response->json('data'))->first(
        fn ($r) => strcasecmp($r['courier'], 'JNE') === 0 && strcasecmp($r['service'], 'Reguler') === 0
    );
    expect($reguler['cost'])->toBe(56000);
});

it('mempercayai tarif biteship yang masih wajar', function () {
    aturKoordinatToko();

    Http::fake([
        'api.biteship.com/v1/maps/areas*' => Http::response([
            'areas' => [['id' => 'IDNP6IDNC148IDND841', 'name' => 'Pancoran, Jakarta Selatan, DKI Jakarta. 12740']],
        ]),
        'api.biteship.com/v1/rates/couriers' => Http::response([
            'success' => true,
            'pricing' => [
                ['courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'price' => 12000, 'shipment_duration_range' => 2, 'shipment_duration_unit' => 'days'],
            ],
        ], 200),
    ]);

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 1000,
    ]);

    $response->assertStatus(200);
    $reguler = collect($response->json('data'))->first(
        fn ($r) => strcasecmp($r['courier'], 'JNE') === 0 && strcasecmp($r['service'], 'Reguler') === 0
    );
    expect($reguler)->not->toBeNull()
        ->and($reguler['cost'])->toBe(12000); // tak wajar? wajar — dipakai
});

it('tidak menawarkan kurir tanpa tarif lokal (base dan per kg nol) saat fallback flat', function () {
    // Tarif biteship tidak tersedia → driver flat; baris tanpa tarif
    // (base 0 + per kg 0) tidak boleh muncul sebagai "gratis".
    \App\Models\ShippingRate::updateOrCreate(
        ['courier' => 'gojek', 'service' => 'Instant'],
        ['base_cost' => 0, 'cost_per_kg' => 0, 'etd_days' => 1, 'is_active' => true],
    );
    makeShippingRates();
    config(['cbm.shipping_driver' => 'biteship', 'cbm.biteship.api_token' => '']);
    \App\Models\Setting::put('store_latitude', null); // biteship dilewati

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 1000,
    ])->assertStatus(200);

    $couriers = collect($response->json('data'))->pluck('courier')->all();
    expect($couriers)->not->toContain('gojek')
        ->and($couriers)->toContain('JNE');
});

it('mengirim origin_area_id gudang agar biteship mengembalikan tarif zona', function () {
    aturKoordinatToko();
    \App\Models\Setting::put('store_district', 'Pulo Gadung');
    \App\Models\Setting::put('store_city', 'Jakarta Timur');
    \App\Models\Setting::put('store_province', 'DKI Jakarta');
    \Illuminate\Support\Facades\Cache::flush();

    Http::fake([
        // Asal (Pulo Gadung) vs tujuan (Sawangan) memakai id berbeda.
        'api.biteship.com/v1/maps/areas*Pulo*' => Http::response([
            'areas' => [['id' => 'AREA-ASAL', 'name' => 'Pulo Gadung, Jakarta Timur']],
        ]),
        'api.biteship.com/v1/maps/areas*' => Http::response([
            'areas' => [['id' => 'AREA-TUJUAN', 'name' => 'Sawangan, Depok']],
        ]),
        'api.biteship.com/v1/rates/couriers' => Http::response([
            'success' => true,
            'pricing' => [
                ['courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'price' => 9000, 'shipment_duration_range' => 1, 'shipment_duration_unit' => 'days'],
            ],
        ], 200),
    ]);

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 500,
    ])->assertStatus(200);

    Http::assertSent(function ($request) {
        // Panggilan "lengkap" (kode pos) tidak membawa area — cocokkan
        // hanya panggilan zona.
        return str_contains($request->url(), '/v1/rates/couriers')
            && ($request['origin_area_id'] ?? null) === 'AREA-ASAL'
            && ($request['destination_area_id'] ?? null) === 'AREA-TUJUAN';
    });

    // Tarif zona wajar (9.000 <= 2,5 x flat 13.000) dipertahankan apa adanya.
    $jne = collect($response->json('data'))->first(
        fn ($r) => strcasecmp($r['courier'], 'JNE') === 0 && strcasecmp($r['service'], 'Reguler') === 0
    );
    expect($jne)->not->toBeNull()->and($jne['cost'])->toBe(9000);

    \Illuminate\Support\Facades\Cache::flush();
});

it('memetakan nama kurir J&T ke kode resmi biteship jnt', function () {
    // 'J&T' melewati filter huruf menjadi 'j&t' — harus tetap terkirim
    // sebagai 'jnt' (bukan 'jt') supaya dikenali API Biteship.
    aturKoordinatToko();
    \App\Models\ShippingRate::updateOrCreate(
        ['courier' => 'J&T', 'service' => 'EZ'],
        ['base_cost' => 8000, 'cost_per_kg' => 4500, 'etd_days' => 3, 'is_active' => true],
    );

    Http::fake([
        'api.biteship.com/v1/maps/areas*' => Http::response(['areas' => [['id' => 'AREA-X']]]),
        'api.biteship.com/v1/rates/couriers' => Http::response(['success' => true, 'pricing' => []], 200),
    ]);

    postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 500,
    ])->assertStatus(200);

    Http::assertSent(fn ($req) => str_contains($req->url(), '/v1/rates/couriers')
        && str_contains((string) $req['couriers'], 'jnt')
        && ! str_contains((string) $req['couriers'], 'jt,')
        && ! preg_match('/(^|,)jt(,|$)/', (string) $req['couriers']));
    \Illuminate\Support\Facades\Cache::flush();
});

it('menggabung tarif zona (area) dgn kurir lengkap (kode pos) — J&T ikut tampil', function () {
    aturKoordinatToko();
    \App\Models\Setting::put('store_postal_code', '61174');

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/maps/areas')) {
            return Http::response(['areas' => [['id' => 'AREA-X']]], 200);
        }
        $body = $request->data();
        if (! empty($body['destination_area_id'])) {
            return Http::response([
                'success' => true,
                'pricing' => [
                    ['courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'price' => 9000, 'shipment_duration_range' => 2, 'shipment_duration_unit' => 'days'],
                ],
            ], 200);
        }
        return Http::response([
            'success' => true,
            'pricing' => [
                ['courier_name' => 'JNE', 'courier_service_name' => 'Reguler', 'price' => 19000, 'shipment_duration_range' => 2, 'shipment_duration_unit' => 'days'],
                ['courier_name' => 'J&T', 'courier_service_name' => 'EZ', 'price' => 15000, 'shipment_duration_range' => 2, 'shipment_duration_unit' => 'days'],
                ['courier_name' => 'SiCepat', 'courier_service_name' => 'Reguler', 'price' => 14000, 'shipment_duration_range' => 3, 'shipment_duration_unit' => 'days'],
            ],
        ], 200);
    });

    $response = postJson('/api/v1/shipping/rates', [
        'address' => validAddress(),
        'total_weight_gram' => 500,
    ])->assertStatus(200);

    $data = collect($response->json('data'));
    $jne = $data->first(fn ($r) => strcasecmp($r['courier'], 'JNE') === 0 && stripos($r['service'], 'reguler') !== false);
    $jnt = $data->first(fn ($r) => str_contains(strtolower($r['courier']), 'j&t') || strtolower($r['courier']) === 'jnt');
    $sicepat = $data->first(fn ($r) => str_contains(strtolower($r['courier']), 'sicepat'));

    // Tarif zona menang utk JNE; kurir lain dari tarif umum (kode pos).
    expect($jne)->not->toBeNull()->and($jne['cost'])->toBe(9000)
        ->and($jnt)->not->toBeNull()->and($jnt['cost'])->toBe(15000)
        ->and($sicepat)->not->toBeNull()->and($sicepat['cost'])->toBe(14000);

    \Illuminate\Support\Facades\Cache::flush();
});
