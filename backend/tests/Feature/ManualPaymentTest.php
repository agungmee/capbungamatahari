<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
 * Pembayaran manual: transfer BCA & QRIS statis — kode pembayaran, kode unik
 * di nominal, unggah bukti oleh pelanggan, verifikasi oleh admin.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Setting::put('bank_accounts', [
        ['bank' => 'BCA', 'account_number' => '5485229598', 'account_name' => 'Muhammad Ashar Kasbati'],
    ]);
    Setting::put('qris_image', '/storage/payment/qris.jpeg');
});

function manualCheckout(string $method = 'transfer_bca'): array
{
    $variant = makeVariant(makeProduct(makeCategory()), ['stock' => 10, 'price' => 50000]);
    $token = (string) \Str::uuid();
    $cart = Cart::create(['guest_token' => $token]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);
    makeShippingRates();

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => $method,
    ], ['X-Cart-Token' => $token]);
    $response->assertStatus(200);

    $order = Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();

    return [$order, $token, $response];
}

it('gives a BCA order a payment code, unique amount and 24h deadline', function () {
    [$order, , $response] = manualCheckout('transfer_bca');

    $payment = $order->payment;
    expect($payment->payment_code)->toMatch('/^CBM-[A-Z2-9]{6}$/')
        ->and($payment->unique_code)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(999)
        ->and($payment->amount)->toBe($order->total + $payment->unique_code)
        ->and($order->expires_at->diffInHours(now(), true))->toBeGreaterThan(23);

    $response->assertJsonPath('data.order.payment.instructions.kind', 'bank')
        ->assertJsonPath('data.order.payment.instructions.account_number', '5485229598')
        ->assertJsonPath('data.order.payment.instructions.account_name', 'Muhammad Ashar Kasbati')
        ->assertJsonPath('data.order.payment.instructions.payment_code', $payment->payment_code)
        ->assertJsonPath('data.order.payment.instructions.verification.status', 'pending');
});

it('shows the store QRIS for a QRIS order', function () {
    [, , $response] = manualCheckout('qris');

    $response->assertJsonPath('data.order.payment.instructions.kind', 'qris')
        ->assertJsonPath('data.order.payment.instructions.qr_image', url('/storage/payment/qris.jpeg'));
});

it('keeps unique amounts distinct between open orders with the same total', function () {
    [$a] = manualCheckout();
    [$b] = manualCheckout();

    expect($a->total)->toBe($b->total)
        ->and($a->payment->amount)->not->toBe($b->payment->amount);
});

it('rejects methods other than BCA and QRIS', function () {
    $variant = makeVariant(makeProduct(makeCategory()));
    $token = (string) \Str::uuid();
    $cart = Cart::create(['guest_token' => $token]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);
    makeShippingRates();

    foreach (['transfer_mandiri', 'cod', 'mayar'] as $method) {
        postJson('/api/v1/checkout', [
            'address' => validAddress(), 'courier' => 'JNE', 'service' => 'REG',
            'shipping_cost' => 13000, 'payment_method' => $method,
        ], ['X-Cart-Token' => $token])->assertStatus(422);
    }
});

it('lets the owner upload proof privately and moves it to verification', function () {
    [$order, $token] = manualCheckout();

    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti.jpg'),
        'sender_name' => 'Sari Rahayu',
    ], ['X-Cart-Token' => $token])
        ->assertStatus(200)
        ->assertJsonPath('data.order.payment.status', 'awaiting_verification')
        ->assertJsonPath('data.order.payment.instructions.verification.sender_name', 'Sari Rahayu');

    $payment = $order->payment->fresh();
    Storage::disk('local')->assertExists($payment->proof_path);
    Storage::disk('public')->assertMissing($payment->proof_path);
});

it('refuses proof uploads from someone who does not own the order', function () {
    [$order] = manualCheckout();

    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti.jpg'),
    ], ['X-Cart-Token' => (string) \Str::uuid()])->assertStatus(404);
});

it('rejects non-image proof files', function () {
    [$order, $token] = manualCheckout();

    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->create('bukti.exe', 10, 'application/octet-stream'),
    ], ['X-Cart-Token' => $token])->assertStatus(422);
});

it('does not expire an order whose proof awaits verification', function () {
    [$order, $token] = manualCheckout();
    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti.jpg'),
    ], ['X-Cart-Token' => $token])->assertStatus(200);

    Order::where('id', $order->id)->update(['expires_at' => now()->subHour()]);
    $this->artisan('orders:release-expired')->assertSuccessful();

    expect($order->fresh()->status)->toBe('menunggu_pembayaran');
});

it('lets an admin view the proof and approve the payment', function () {
    [$order, $token] = manualCheckout();
    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti.jpg'),
    ], ['X-Cart-Token' => $token])->assertStatus(200);

    $admin = makeAdmin('admin');
    Sanctum::actingAs($admin);

    getJson("/api/v1/admin/orders?payment_status=awaiting_verification")
        ->assertJsonPath('data.0.order_number', $order->order_number);
    getJson('/api/v1/admin/orders/counts')->assertJsonPath('data.perlu_verifikasi', 1);
    getJson("/api/v1/admin/orders/{$order->id}")
        ->assertJsonPath('data.payment.proof.url', "/admin/orders/{$order->id}/payment-proof");
    $this->get("/api/v1/admin/orders/{$order->id}/payment-proof")->assertOk();

    postJson("/api/v1/admin/orders/{$order->id}/payment/verify", ['decision' => 'approve'])
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'dibayar')
        ->assertJsonPath('data.payment.verified_by', $admin->name);

    expect($order->payment->fresh()->status)->toBe(Payment::STATUS_SUCCESS);
});

it('requires a reason to reject and lets the customer upload again', function () {
    [$order, $token] = manualCheckout();
    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti.jpg'),
    ], ['X-Cart-Token' => $token])->assertStatus(200);

    Sanctum::actingAs(makeAdmin('admin'));
    postJson("/api/v1/admin/orders/{$order->id}/payment/verify", ['decision' => 'reject'])->assertStatus(422);
    postJson("/api/v1/admin/orders/{$order->id}/payment/verify", [
        'decision' => 'reject', 'note' => 'Nominal belum masuk ke rekening.',
    ])->assertStatus(200)->assertJsonPath('data.status', 'menunggu_pembayaran');

    getJson("/api/v1/orders/{$order->order_number}", ['X-Cart-Token' => $token])
        ->assertJsonPath('data.order.payment.instructions.verification.status', 'rejected')
        ->assertJsonPath('data.order.payment.instructions.verification.note', 'Nominal belum masuk ke rekening.');

    postJson("/api/v1/orders/{$order->order_number}/payment-proof", [
        'file' => UploadedFile::fake()->image('bukti-2.png'),
    ], ['X-Cart-Token' => $token])->assertStatus(200)
        ->assertJsonPath('data.order.payment.status', 'awaiting_verification');
});

it('blocks warehouse staff from verifying payments', function () {
    [$order] = manualCheckout();
    Sanctum::actingAs(makeAdmin('gudang'));

    postJson("/api/v1/admin/orders/{$order->id}/payment/verify", ['decision' => 'approve'])->assertStatus(403);
});

it('saves bank accounts and the QRIS image from settings', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));

    $this->patchJson('/api/v1/admin/settings', [
        'bank_accounts' => [['bank' => 'BCA', 'account_number' => '5485229598', 'account_name' => 'Muhammad Ashar Kasbati']],
    ])->assertStatus(200)->assertJsonPath('data.bank_accounts.0.account_number', '5485229598');

    $url = postJson('/api/v1/admin/settings/qris', ['file' => UploadedFile::fake()->image('qris.jpg')])
        ->assertStatus(200)->json('data.qris_image');
    expect($url)->toStartWith('/storage/payment/qris.jpg');
    Storage::disk('public')->assertExists('payment/qris.jpg');
});
