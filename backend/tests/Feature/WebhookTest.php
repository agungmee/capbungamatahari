<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;

use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Webhook pembayaran idempoten: 2x POST hasil sama, stok hanya sekali.
| Gateway manual (PAYMENT_GATEWAY=manual) tanpa signature eksternal;
| midtrans diuji dengan signature SHA512 yang dihitung test.
*/

function createAwaitingOrder(array $overrides = []): Order
{
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 7]);

    $token = (string) \Str::uuid();
    $cart = Cart::create(['guest_token' => $token]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 3]);

    makeShippingRates();

    $response = postJson('/api/v1/checkout', array_merge([
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], $overrides), ['X-Cart-Token' => $token]);

    $response->assertStatus(200);

    return Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();
}

it('is idempotent: posting the manual webhook twice yields the same result', function () {
    $order = createAwaitingOrder();

    $payload = ['order_number' => $order->order_number, 'reference' => 'TRF-001'];

    $first = postJson('/api/v1/webhooks/payment/manual', $payload);
    $first->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.idempotent', false);

    $second = postJson('/api/v1/webhooks/payment/manual', $payload);
    $second->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.idempotent', true)
        ->assertJsonPath('data.order_number', $order->order_number);

    // Hasil identik kecuali flag idempotent
    $a = $first->json('data');
    $b = $second->json('data');
    unset($a['idempotent'], $b['idempotent']);
    expect($b)->toEqual($a);

    // Stok hanya dikurangi sekali: 7 - 3 = 4
    $variant = \App\Models\ProductVariant::first();
    expect($variant->stock)->toBe(4)
        ->and($variant->reserved_stock)->toBe(0);

    // Hanya satu pembayaran success, satu log transisi ke dibayar
    expect(Payment::where('order_id', $order->id)->where('status', 'success')->count())->toBe(1)
        ->and($order->statusLogs()->where('to_status', 'dibayar')->count())->toBe(1)
        ->and($order->fresh()->status)->toBe('dibayar');
});

it('accepts a midtrans webhook with valid SHA512 signature and rejects a bad one', function () {
    config(['cbm.midtrans.server_key' => 'TESTSERVERKEY']);
    $order = createAwaitingOrder();

    $body = [
        'order_id' => $order->order_number,
        'status_code' => '200',
        'gross_amount' => (string) $order->total,
        'transaction_status' => 'settlement',
        'transaction_id' => 'MID-123',
    ];
    $body['signature_key'] = hash('sha512',
        $body['order_id'].$body['status_code'].$body['gross_amount'].'TESTSERVERKEY'
    );

    // Signature salah → ditolak, order tidak berubah
    $bad = $body;
    $bad['signature_key'] = str_repeat('0', 128);
    postJson('/api/v1/webhooks/payment/midtrans', $bad)
        ->assertStatus(401);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');

    // Signature benar → dibayar
    postJson('/api/v1/webhooks/payment/midtrans', $body)
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.idempotent', false);

    // Ulangi payload yang sama → idempoten
    postJson('/api/v1/webhooks/payment/midtrans', $body)
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.idempotent', true);

    $variant = \App\Models\ProductVariant::first();
    expect($variant->stock)->toBe(4); // 7 - 3, sekali saja
});

it('marks an order paid via simulate-payment outside production', function () {
    $order = createAwaitingOrder();
    $headers = ['X-Cart-Token' => $order->guest_token];

    postJson("/api/v1/orders/{$order->order_number}/simulate-payment", [], $headers)
        ->assertStatus(200)
        ->assertJsonPath('data.order.status', 'dibayar');

    // Panggil lagi → sudah dibayar, ditolak idempoten (409)
    postJson("/api/v1/orders/{$order->order_number}/simulate-payment", [], $headers)
        ->assertStatus(409);

    expect(\App\Models\ProductVariant::first()->stock)->toBe(4);
});

it('hides the order from callers who do not own it', function () {
    $order = createAwaitingOrder();

    // Tanpa token sama sekali
    getJson("/api/v1/orders/{$order->order_number}")->assertStatus(404);
    postJson("/api/v1/orders/{$order->order_number}/simulate-payment")->assertStatus(404);

    // Token tamu yang salah
    getJson("/api/v1/orders/{$order->order_number}", ['X-Cart-Token' => (string) \Str::uuid()])
        ->assertStatus(404);

    // Pemilik (X-Cart-Token cocok) boleh melihat instruksi pembayaran
    getJson("/api/v1/orders/{$order->order_number}", ['X-Cart-Token' => $order->guest_token])
        ->assertStatus(200)
        ->assertJsonPath('data.order.order_number', $order->order_number)
        ->assertJsonPath('data.order.status', 'menunggu_pembayaran');
});
