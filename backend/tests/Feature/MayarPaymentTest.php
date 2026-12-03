<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\postJson;

/*
| Integrasi Mayar: payment link dibuat saat checkout (HTTP fake),
| webhook payment.received dicocokkan via productId + nominal.
| Mayar tidak mengirim signature — verifikasi = kecocokan id link & amount.
*/

const MAYAR_LINK_ID = '21d84338-b46d-42d7-9b49-d402520407a5';
const MAYAR_LINK_URL = 'https://testingmayar.myr.id/pl/Pesanan-MKS-TEST';

function mayarCheckout(array $overrides = []): Order
{
    config(['cbm.mayar.api_key' => 'test-mayar-key']);

    Http::preventStrayRequests();
    Http::fake([
        'api.mayar.id/hl/v2/products/payment-link/create' => Http::response([
            'statusCode' => 200,
            'messages' => 'success',
            'data' => ['id' => MAYAR_LINK_ID, 'link' => MAYAR_LINK_URL],
        ]),
    ]);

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
        'payment_method' => 'mayar',
    ], $overrides), ['X-Cart-Token' => $token]);

    $response->assertStatus(200);

    // Disimpan untuk menguji isi respons checkout (bug: relasi payment
    // ter-cache sehingga checkout_url null sampai refresh).
    $GLOBALS['mayar_checkout_response'] = $response;

    return Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();
}

function mayarWebhookPayload(Order $order, array $overrides = []): array
{
    return array_merge([
        'event' => 'payment.received',
        'data' => [
            'id' => 'trx_abc123',
            'status' => true,
            'productId' => MAYAR_LINK_ID,
            'amount' => $order->total,
            'customerName' => 'Budi',
        ],
    ], $overrides);
}

/** URL webhook ber-secret path (MAYAR_WEB_TOKEN). Secret bisa dioverride. */
function mayarWebhookUrl(?string $secret = null): string
{
    config(['cbm.mayar.web_token' => 'test-web-token']);

    return '/api/v1/webhooks/payment/mayar/'.($secret ?? 'test-web-token');
}

it('creates a Mayar payment link at checkout and exposes it as instructions', function () {
    $order = mayarCheckout();

    // Mayar menolak expiredAt & notes lebih dari 24 karakter.
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'payment-link/create')) {
            return true; // selain panggilan Mayar, loloskan
        }

        $expiredAt = $request['expiredAt'] ?? '';
        $notes = $request['notes'] ?? '';

        return strlen($expiredAt) === 24
            && str_ends_with($expiredAt, 'Z')
            && strlen($notes) <= 24;
    });

    $payment = Payment::where('order_id', $order->id)->firstOrFail();

    // Link yang disimpan mentah; instructions menempelkan prefill Mayar
    // (name/mobile dari alamat pesanan, email bila pelanggan login).
    $prefill = MAYAR_LINK_URL.'?'.http_build_query([
        'name' => 'Sari Rahayu',
        'mobile' => '081234567890',
    ]);

    expect($payment->gateway)->toBe('mayar')
        ->and($payment->gateway_transaction_id)->toBe(MAYAR_LINK_ID)
        ->and($payment->raw_payload['checkout_url'])->toBe(MAYAR_LINK_URL);

    $instructions = \App\Services\PaymentInstructions::forOrder($order);

    expect($instructions['kind'])->toBe('mayar')
        ->and($instructions['checkout_url'])->toBe($prefill);

    // Respons checkout langsung memuat link prefill — tanpa perlu refresh.
    expect($GLOBALS['mayar_checkout_response']->json('data.order.payment.instructions.checkout_url'))
        ->toBe($prefill);
});

it('marks the order paid when the webhook matches link id and exact amount', function () {
    $order = mayarCheckout();

    $response = postJson(mayarWebhookUrl(), mayarWebhookPayload($order));

    $response->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.idempotent', false)
        ->assertJsonPath('data.order_number', $order->order_number);

    // Stok terpotong sekali & pembayaran sukses
    $variant = \App\Models\ProductVariant::first();
    expect($variant->stock)->toBe(4)
        ->and(Payment::where('order_id', $order->id)->where('status', 'success')->count())->toBe(1);
});

it('is idempotent: the same Mayar webhook twice keeps the same result', function () {
    $order = mayarCheckout();
    $payload = mayarWebhookPayload($order);

    postJson(mayarWebhookUrl(), $payload)
        ->assertStatus(200)->assertJsonPath('data.idempotent', false);

    postJson(mayarWebhookUrl(), $payload)
        ->assertStatus(200)->assertJsonPath('data.idempotent', true);

    // Stok hanya sekali: 7 - 3 = 4
    expect(\App\Models\ProductVariant::first()->stock)->toBe(4)
        ->and($order->fresh()->status)->toBe('dibayar');
});

it('rejects a webhook whose productId does not match any payment link', function () {
    $order = mayarCheckout();

    postJson(mayarWebhookUrl(), mayarWebhookPayload($order, [
        'data' => ['id' => 'trx_x', 'status' => true, 'productId' => 'unknown-id', 'amount' => $order->total],
    ]))->assertStatus(401);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});

it('rejects a webhook whose amount differs from the order total', function () {
    $order = mayarCheckout();

    postJson(mayarWebhookUrl(), mayarWebhookPayload($order, [
        'data' => ['id' => 'trx_x', 'status' => true, 'productId' => MAYAR_LINK_ID, 'amount' => 1],
    ]))->assertStatus(401);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});

it('acknowledges other events without changing the order', function () {
    $order = mayarCheckout();

    postJson(mayarWebhookUrl(), [
        'event' => 'payment.reminder',
        'data' => ['id' => 'trx_r', 'productId' => MAYAR_LINK_ID, 'amount' => $order->total],
    ])->assertStatus(200)->assertJsonPath('data.ignored', true);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});

it('rejects a webhook with a wrong secret path', function () {
    $order = mayarCheckout();

    postJson(mayarWebhookUrl('token-salah'), mayarWebhookPayload($order))->assertStatus(401);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});

it('closes the untokened mayar webhook path', function () {
    $order = mayarCheckout();

    // Endpoint lama tanpa secret tidak lagi ada (wajib lewat secret path)
    postJson('/api/v1/webhooks/payment/mayar', mayarWebhookPayload($order))->assertStatus(404);

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});
