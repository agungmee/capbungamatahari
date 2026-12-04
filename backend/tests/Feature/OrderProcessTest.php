<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Services\BiteshipWebhook;
use App\Services\OrderService;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

/*
| Otomasi pesanan: satu-satunya aksi manual adalah tombol "Proses" di tab
| Sudah Dibayar (POST /admin/orders/{id}/process). Pesanan dipesan pengiriman
| di Biteship otomatis — resi (waybill), id pesanan, dan tracking id terisi
| sendiri — lalu webhook Biteship menuntut statusnya tanpa intervensi admin:
| picked → dikirim, delivered → selesai.
*/

/** Checkout sebagai tamu lalu bayar; kembalikan pesanan siap diproses. */
function dibayarOrder(string $courier = 'JNE', string $service = 'REG', int $cost = 13000): Order
{
    config(['cbm.biteship.api_token' => 'biteship_test-token']);
    setStoreOrigin();

    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 5]);

    $token = (string) \Str::uuid();
    Cart::create(['guest_token' => $token]);
    CartItem::create([
        'cart_id' => Cart::where('guest_token', $token)->first()->id,
        'variant_id' => $variant->id,
        'quantity' => 1,
    ]);
    makeShippingRates();

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => $courier,
        'service' => $service,
        'shipping_cost' => $cost,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => $token]);
    $response->assertStatus(200);

    $order = Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();
    app(OrderService::class)->transition($order->fresh(), 'dibayar', null, 'Lunas (uji)');

    return $order->fresh();
}

/** Balasan sukses booking Biteship (POST /v1/orders). */
function bookingSukses(string $waybillId = 'WYB-9001', string $trackingId = 'TRK-9001'): array
{
    return [
        'success' => true,
        'id' => 'bshp-order-9001',
        'status' => 'confirmed',
        'courier' => [
            'company' => 'jne',
            'type' => 'reg',
            'waybill_id' => $waybillId,
            'tracking_id' => $trackingId,
        ],
    ];
}

function processToken(): string
{
    Sanctum::actingAs(makeAdmin('gudang'));

    return BiteshipWebhook::secretPath();
}

it('memproses pesanan dibayar: booking biteship otomatis, resi & tracking terisi', function () {
    Http::fake([
        'api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200),
    ]);

    $order = dibayarOrder();
    $secret = processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'diproses')
        ->assertJsonPath('data.shipment.status', 'menunggu')
        ->assertJsonPath('data.shipment.tracking_number', 'WYB-9001');

    $shipment = $order->shipment()->first();
    expect($shipment->biteship_order_id)->toBe('bshp-order-9001')
        ->and($shipment->biteship_tracking_id)->toBe('TRK-9001')
        ->and($shipment->shipped_at)->toBeNull();

    // Permintaan booking memuat kurir ongkir pesanan + tujuan + item.
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/v1/orders')
            && $request['courier_company'] === 'jne'
            && $request['courier_type'] === 'reg'
            && $request['destination_postal_code'] === validAddress()['postal_code']
            && count($request['items']) === 1;
    });
});

it('dituntun webhook sampai selesai tanpa intervensi admin', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200)]);
    $order = dibayarOrder();
    $secret = processToken();
    postJson("/api/v1/admin/orders/{$order->id}/process")->assertStatus(200);

    // Kurir menjemput paket → pesanan pindah ke Dikirim.
    postJson("/api/v1/webhooks/biteship/{$secret}", [
        'event' => 'order.status',
        'courier_waybill_id' => 'WYB-9001',
        'courier_tracking_id' => 'TRK-9001',
        'order_id' => 'bshp-order-9001',
        'status' => 'picked',
    ])->assertStatus(200);
    expect($order->fresh()->status)->toBe('dikirim')
        ->and($order->shipment()->first()->status)->toBe('dikirim');

    // Paket sampai → pesanan ditutup otomatis.
    postJson("/api/v1/webhooks/biteship/{$secret}", [
        'event' => 'order.status',
        'courier_waybill_id' => 'WYB-9001',
        'order_id' => 'bshp-order-9001',
        'status' => 'delivered',
    ])->assertStatus(200);
    expect($order->fresh()->status)->toBe('selesai');
});

it('menolak pesanan yang bukan berstatus dibayar dan pesanan ganda', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200)]);
    $order = dibayarOrder();
    // Siapkan pesanan kedua sebelum actingAs (checkout tamu memakai token).
    $order2 = dibayarOrder();
    $secret = processToken();
    postJson("/api/v1/admin/orders/{$order->id}/process")->assertStatus(200);

    // Kedua kali: status sudah diproses (dan shipment sudah ada) → ditolak,
    // tidak booking ulang.
    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(422)
        ->assertJsonPath('errors.message', 'Hanya pesanan berstatus Sudah Dibayar yang dapat diproses.');
    Http::assertSentCount(1);

    // Belum dibayar → ditolak.
    Order::where('id', $order2->id)->update(['status' => 'menunggu_pembayaran']);
    postJson("/api/v1/admin/orders/{$order2->id}/process")
        ->assertStatus(422)
        ->assertJsonPath('errors.message', 'Hanya pesanan berstatus Sudah Dibayar yang dapat diproses.');
});

it('mengembalikan pesan biteship saat booking ditolak, tanpa mengubah status', function () {
    Http::fake([
        'api.biteship.com/v1/orders' => Http::response([
            'success' => false,
            'error' => 'Biteship balance is not sufficient',
        ], 400),
    ]);

    $order = dibayarOrder();
    processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(422)
        ->assertJsonPath('errors.message', 'Booking pengiriman gagal: Biteship balance is not sufficient (HTTP 400)');

    expect($order->fresh()->status)->toBe('dibayar')
        ->and($order->shipment()->first())->toBeNull();
});

it('menolak kurir yang tidak didukung booking otomatis', function () {
    Http::fake();
    // Kurir di luar daftar resmi Biteship (nama buatan utk pengujian).
    \App\Models\ShippingRate::create([
        'courier' => 'Kurir Toko', 'service' => 'Regular',
        'base_cost' => 5000, 'cost_per_kg' => 0, 'etd_days' => 1, 'is_active' => true,
    ]);
    $order = dibayarOrder('Kurir Toko', 'Regular', 5000);
    processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(422)
        ->assertJsonPath('errors.message', 'Booking pengiriman gagal: Kurir "Kurir Toko" tidak didukung booking otomatis Biteship (dukungan: JNE, J&T, SiCepat, Anteraja, TIKI, Lion).');

    expect($order->fresh()->status)->toBe('dibayar');

    // Pencarian kode di /v1/couriers boleh terjadi — yang penting tidak ada
    // booking yang dikirim (POST /v1/orders).
    $booking = collect(Http::recorded(fn ($req) => str_contains($req->url(), '/v1/orders')))->count();
    expect($booking)->toBe(0);
});

it('memboking kurir luar daftar hardcode (Lion) memakai kode resmi biteship', function () {
    \Illuminate\Support\Facades\Cache::flush();

    Http::fake([
        'api.biteship.com/v1/couriers' => Http::response([
            'success' => true,
            'couriers' => [
                ['courier_name' => 'Lion', 'courier_code' => 'lion',
                 'courier_service_name' => 'Reg Pack', 'courier_service_code' => 'reg_pack'],
            ],
        ], 200),
        'api.biteship.com/v1/orders' => Http::response(bookingSukses('WYB-LION-1', 'TRK-LION-1'), 200),
    ]);

    // Tarif flat utk Lion agar validasi checkout lolos — tarif harus
    // bernilai (>0); baris tanpa tarif (0) difilter sebagai tak terdefinisi.
    \App\Models\ShippingRate::updateOrCreate(
        ['courier' => 'Lion', 'service' => 'Reg Pack'],
        ['base_cost' => 8000, 'cost_per_kg' => 0, 'etd_days' => 3, 'is_active' => true],
    );

    $order = dibayarOrder('Lion', 'Reg Pack', 8000);
    processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'diproses')
        ->assertJsonPath('data.shipment.tracking_number', 'WYB-LION-1');

    Http::assertSent(fn ($req) => str_contains($req->url(), '/v1/orders')
        && $req['courier_company'] === 'lion'
        && $req['courier_type'] === 'reg_pack');
    \Illuminate\Support\Facades\Cache::flush();
});

it('menolak booking selama alamat gudang di Pengaturan masih contoh', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200)]);

    $order = dibayarOrder();
    processToken();
    config(['cbm.biteship.api_token' => 'biteship_live.xyz']);
    \App\Models\Setting::put('store_address', 'Jl. Contoh Alamat No. 123, Menteng');
    \App\Models\Setting::put('store_postal_code', '10310');

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(422)
        ->assertJsonPath('errors.message', fn ($m) => str_contains((string) $m, 'Alamat gudang belum lengkap') && str_contains((string) $m, 'alamat jalan'));

    Http::assertNothingSent();
    expect($order->fresh()->status)->toBe('dibayar');

    // Alamat asli -> booking jalan.
    \App\Models\Setting::put('store_address', 'Jl. Raya Bogor No. 5, Cibubur');
    postJson("/api/v1/admin/orders/{$order->id}/process")->assertStatus(200);
});

it('memakai alamat gudang terbaru dari Pengaturan saat booking', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200)]);

    $order = dibayarOrder();
    processToken();

    // Admin mengubah alamat gudang -> langsung dipakai tanpa deploy.
    setStoreOrigin([
        'store_address' => 'Jl. Raya Sawangan No. 7',
        'store_district' => 'Sawangan',
        'store_city' => 'Kota Depok',
        'store_province' => 'Jawa Barat',
        'store_postal_code' => '16511',
        'store_phone' => '081299998888',
    ]);

    postJson("/api/v1/admin/orders/{$order->id}/process")->assertStatus(200);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders')
        && $request['origin_address'] === 'Jl. Raya Sawangan No. 7, Sawangan, Kota Depok, Jawa Barat'
        && $request['origin_postal_code'] === '16511'
        && $request['origin_contact_phone'] === '081299998888');
});

it('checkout memakai tarif flat selama alamat gudang belum lengkap', function () {
    config(['cbm.shipping_driver' => 'biteship', 'cbm.biteship.api_token' => 'biteship_live.x']);
    Http::preventStrayRequests();
    Http::fake();
    makeShippingRates();
    \App\Models\Setting::put('store_address', 'Jl. Contoh Alamat No. 123');

    postJson('/api/v1/shipping/rates', ['address' => validAddress(), 'total_weight_gram' => 500])
        ->assertStatus(200)
        ->assertJsonPath('data.0.cost', fn ($c) => $c > 0);

    Http::assertNothingSent();
});

it('memesan layanan persis yang dipilih di checkout (kode resmi Biteship)', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(bookingSukses(), 200)]);

    $order = dibayarOrder();
    $order->update(['shipping_snapshot' => array_merge($order->shipping_snapshot, [
        'courier' => 'JNE', 'service' => 'Yakin Esok Sampai (YES)', 'courier_code' => 'jne', 'service_code' => 'yes',
    ])]);
    processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")->assertStatus(200);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/orders')
        && $r['courier_company'] === 'jne' && $r['courier_type'] === 'yes');
});

it('menerima booking tanpa resi; resi menyusul lewat webhook', function () {
    Http::fake(['api.biteship.com/v1/orders' => Http::response(array_merge(bookingSukses(), [
        'price' => 19000,
        'courier' => ['company' => 'jne', 'type' => 'reg', 'waybill_id' => null, 'tracking_id' => 'TRK-X'],
    ]), 200)]);

    $order = dibayarOrder();
    processToken();

    postJson("/api/v1/admin/orders/{$order->id}/process")
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'diproses')
        ->assertJsonPath('data.shipment.tracking_number', null);

    $shipment = $order->shipment()->first();
    expect($shipment->biteship_order_id)->toBe('bshp-order-9001')
        ->and($shipment->biteship_price)->toBe(19000)
        ->and($shipment->events()->first()->biteship_status)->toBe('confirmed');
});
