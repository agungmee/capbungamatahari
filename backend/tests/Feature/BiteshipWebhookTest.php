<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\BiteshipWebhook;

use function Pest\Laravel\postJson;

/*
| Webhook tracking Biteship: event order.status dicocokkan ke shipment
| lewat courier_waybill_id = shipments.tracking_number; status dipetakan
| ke skema lokal; delivered menutup pesanan (dikirim → selesai).
| Verifikasi memakai secret path (sha256 token, 32 karakter).
*/

function biteshipWaybill(): string
{
    return 'BSHIP-WAYBILL-001';
}

/** Order + shipment dalam status 'dikirim' siap menerima update tracking. */
function shippedOrder(string $shipmentStatus = 'dikirim'): Order
{
    config(['cbm.biteship.api_token' => 'biteship_test-token']);

    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 5]);

    $token = (string) \Str::uuid();
    Cart::create(['guest_token' => $token]);
    CartItem::create([
        'cart_id' => \App\Models\Cart::where('guest_token', $token)->first()->id,
        'variant_id' => $variant->id,
        'quantity' => 1,
    ]);
    makeShippingRates();

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => $token]);

    $order = Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();

    Shipment::create([
        'order_id' => $order->id,
        'courier' => 'JNE',
        'service' => 'REG',
        'tracking_number' => biteshipWaybill(),
        'status' => $shipmentStatus,
        'shipped_at' => now(),
    ]);
    // Siapkan status order agar transisi delivered → selesai valid.
    Order::where('id', $order->id)->update(['status' => 'dikirim']);

    return $order->fresh();
}

function biteshipUrl(string $secret): string
{
    return '/api/v1/webhooks/biteship/'.$secret;
}

function biteshipStatusPayload(string $status): array
{
    return [
        'event' => 'order.status',
        'courier_tracking_id' => 'XYZ-123-PQS',
        'courier_waybill_id' => biteshipWaybill(),
        'courier_company' => 'JNE',
        'courier_type' => 'REG',
        'order_id' => '6710aafe1234567890abcdef',
        'order_price' => 13000,
        'status' => $status,
    ];
}

it('updates shipment status from an order.status webhook', function () {
    $order = shippedOrder('menunggu');

    $response = postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload('picked'));

    $response->assertStatus(200)
        ->assertJsonPath('data.matched', true)
        ->assertJsonPath('data.order_number', $order->order_number)
        ->assertJsonPath('data.status', 'dikirim');

    expect($order->shipment()->first()->shipped_at)->not->toBeNull();
});

it('closes the order when the package is delivered', function () {
    $order = shippedOrder();

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload('delivered'))
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'diterima');

    $shipment = $order->shipment()->first();
    expect($shipment->delivered_at)->not->toBeNull()
        ->and($order->fresh()->status)->toBe('selesai')
        ->and($order->statusLogs()->where('to_status', 'selesai')->count())->toBe(1);
});

it('is idempotent: the same tracking webhook twice changes nothing twice', function () {
    $order = shippedOrder('menunggu');
    $url = biteshipUrl(BiteshipWebhook::secretPath());
    $logsSebelum = $order->statusLogs()->count();

    postJson($url, biteshipStatusPayload('picked'))->assertStatus(200);
    $second = postJson($url, biteshipStatusPayload('picked'));

    $second->assertStatus(200)->assertJsonPath('data.status', 'dikirim');
    // Log status tidak bertambah karena status order tidak berubah
    expect($order->statusLogs()->count())->toBe($logsSebelum);
});

it('maps the full Biteship status range onto local shipment statuses', function () {
    $order = shippedOrder('menunggu');
    $url = biteshipUrl(BiteshipWebhook::secretPath());

    postJson($url, biteshipStatusPayload('inTransit'))
        ->assertStatus(200)->assertJsonPath('data.status', 'dalam_perjalanan');

    postJson($url, biteshipStatusPayload('droppingOff'))
        ->assertStatus(200)->assertJsonPath('data.status', 'dalam_perjalanan');

    postJson($url, biteshipStatusPayload('onHold'))
        ->assertStatus(200)->assertJsonPath('data.status', 'terkendala');

    // Picking/allocated tetap menunggu sebelum barang berangkat
    $order2 = shippedOrder('menunggu');
    postJson($url, biteshipStatusPayload('pickingUp'))
        ->assertStatus(200)->assertJsonPath('data.status', 'menunggu');
    expect($order2->shipment()->first()->status)->toBe('menunggu');
});

it('exposes a tracking url with the order', function () {
    $order = shippedOrder();

    $response = \Pest\Laravel\getJson('/api/v1/orders/'.$order->order_number, [
        'X-Cart-Token' => $order->guest_token,
    ]);
    $response->assertStatus(200);

    expect($response->json('data.order.shipment.tracking_url'))->toBe('https://biteship.com/en/order-tracking');
});

it('rejects a webhook with a wrong secret path', function () {
    $order = shippedOrder();

    postJson(biteshipUrl('salah-banget'), biteshipStatusPayload('picked'))->assertStatus(401);

    expect($order->shipment()->first()->status)->toBe('dikirim');
});

it('acknowledges unknown waybills and non-tracking events without effect', function () {
    $order = shippedOrder();

    // Waybill bukan pengiriman Cap Bunga Matahari → matched:false, 200
    $unknown = biteshipStatusPayload('picked');
    $unknown['courier_waybill_id'] = 'BUKAN-RESI-KITA';
    postJson(biteshipUrl(BiteshipWebhook::secretPath()), $unknown)
        ->assertStatus(200)->assertJsonPath('data.matched', false);

    // order.price untuk resi yang dikenal -> ongkos aktual tersimpan.
    postJson(biteshipUrl(BiteshipWebhook::secretPath()), [
        'event' => 'order.price',
        'order_id' => 'x', 'price' => 15000, 'status' => 'picked',
        'courier_waybill_id' => biteshipWaybill(),
    ])->assertStatus(200)->assertJsonPath('data.matched', true);
    expect(Shipment::where('tracking_number', biteshipWaybill())->value('biteship_price'))->toBe(15000);

    // Event asing → ignored
    postJson(biteshipUrl(BiteshipWebhook::secretPath()), ['event' => 'courier.assigned', 'order_id' => 'x'])
        ->assertStatus(200)->assertJsonPath('data.ignored', true);

    expect($order->shipment()->first()->status)->toBe('dikirim');
});

it('memindahkan pesanan menunggu dijemput ke dikirim saat kurir mengambil paket', function () {
    $order = shippedOrder('menunggu');
    Order::where('id', $order->id)->update(['status' => 'diproses']);
    $order->refresh();

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload('picked'))
        ->assertStatus(200)
        ->assertJsonPath('data.matched', true)
        ->assertJsonPath('data.status', 'dikirim');

    $order->refresh();
    expect($order->status)->toBe('dikirim');

    $shipment = $order->shipment()->first();
    expect($shipment->status)->toBe('dikirim')
        ->and($shipment->biteship_tracking_id)->toBe('XYZ-123-PQS')
        ->and($shipment->biteship_order_id)->toBe('6710aafe1234567890abcdef');
});

it('menyusun url lacak biteship dari tracking id (halaman track tidak menerima waybill)', function () {
    config(['cbm.biteship.api_token' => 'biteship_test.abc']);
    expect(BiteshipWebhook::biteshipTrackingUrl('YOgZAn2x'))
        ->toBe('https://track.biteship.com/YOgZAn2x?environment=development');

    config(['cbm.biteship.api_token' => 'bs_live_abc']);
    expect(BiteshipWebhook::biteshipTrackingUrl('YOgZAn2x'))
        ->toBe('https://track.biteship.com/YOgZAn2x');
});

it('mematalkan pesanan saat pengiriman dibatalkan dari dashboard biteship', function () {
    $order = shippedOrder('menunggu');
    Order::where('id', $order->id)->update(['status' => 'diproses']);

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload('cancelled'))
        ->assertStatus(200)
        ->assertJsonPath('data.matched', true);

    expect($order->fresh()->status)->toBe('dibatalkan')
        ->and($order->shipment()->first()->status)->toBe('terkendala');
});

it('menandai pesanan dikembalikan saat paket kembali dari kurir', function () {
    $order = shippedOrder(); // status order: dikirim

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload('returned'))
        ->assertStatus(200)
        ->assertJsonPath('data.matched', true);

    expect($order->fresh()->status)->toBe('dikembalikan')
        ->and($order->shipment()->first()->status)->toBe('terkendala');
});

it('uses the fixed webhook secret when set, independent of the API key', function () {
    config(['cbm.biteship.api_token' => 'biteship_test.abc', 'cbm.biteship.webhook_secret' => 'tetap-123']);

    expect(BiteshipWebhook::secretPath())->toBe('tetap-123');

    postJson('/api/v1/webhooks/biteship/tetap-123', [])->assertStatus(200)
        ->assertJsonPath('data.ignored', true);
    postJson('/api/v1/webhooks/biteship/'.substr(hash('sha256', 'biteship_test.abc'), 0, 32), [])
        ->assertStatus(401);

    // Ganti kunci API (testing -> production): URL webhook tetap sama.
    config(['cbm.biteship.api_token' => 'biteship_live.xyz']);
    postJson('/api/v1/webhooks/biteship/tetap-123', [])->assertStatus(200);
});

it('closes the webhook when neither key nor secret is configured', function () {
    config(['cbm.biteship.api_token' => null, 'cbm.biteship.webhook_secret' => null]);

    expect(BiteshipWebhook::secretPath())->toBe('');
    postJson('/api/v1/webhooks/biteship/'.substr(hash('sha256', ''), 0, 32), [])->assertStatus(401);
});

it('maps snake_case statuses as sent by the real Biteship webhook', function (string $raw, string $expected) {
    $order = shippedOrder();

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), biteshipStatusPayload($raw))
        ->assertStatus(200)
        ->assertJsonPath('data.matched', true);

    expect($order->shipment()->first()->status)->toBe($expected);
})->with([
    ['in_transit', 'dalam_perjalanan'],
    ['dropping_off', 'dalam_perjalanan'],
    ['on_hold', 'terkendala'],
    ['courier_not_found', 'terkendala'],
]);

it('records every tracking step as a timeline event, without duplicates', function () {
    $order = shippedOrder('menunggu');
    Order::where('id', $order->id)->update(['status' => 'diproses']);
    $url = biteshipUrl(BiteshipWebhook::secretPath());

    foreach (['picked', 'in_transit', 'in_transit', 'dropping_off', 'delivered'] as $status) {
        postJson($url, biteshipStatusPayload($status) + ['courier_driver_name' => 'Pak Budi'])->assertStatus(200);
    }

    $shipment = Shipment::where('order_id', $order->id)->first();
    expect($shipment->events()->pluck('biteship_status')->all())
        ->toBe(['picked', 'in_transit', 'dropping_off', 'delivered'])
        ->and($shipment->events()->first()->note)->toBe('Kurir: Pak Budi')
        ->and($order->fresh()->status)->toBe('selesai');
});

it('fills the resi when order.waybill_id arrives after booking', function () {
    $order = shippedOrder('menunggu');
    Shipment::where('order_id', $order->id)->update(['tracking_number' => null, 'biteship_order_id' => 'bshp-777']);

    postJson(biteshipUrl(BiteshipWebhook::secretPath()), [
        'event' => 'order.waybill_id',
        'order_id' => 'bshp-777',
        'courier_waybill_id' => 'JNE-RESI-BARU',
        'courier_tracking_id' => 'TRK-777',
    ])->assertStatus(200)->assertJsonPath('data.matched', true);

    $shipment = Shipment::where('order_id', $order->id)->first();
    expect($shipment->tracking_number)->toBe('JNE-RESI-BARU')
        ->and($shipment->biteship_tracking_id)->toBe('TRK-777')
        ->and($shipment->events()->where('biteship_status', 'waybill')->count())->toBe(1);
});
