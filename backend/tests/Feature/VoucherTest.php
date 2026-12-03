<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Voucher;
use App\Models\VoucherUsage;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Voucher: valid → 422 bila tidak valid; voucher habis → 422.
*/

it('validates a voucher server-side', function () {
    $voucher = makeVoucher(['type' => 'persen', 'value' => 10, 'min_spend' => 100000, 'max_discount' => 50000]);

    postJson('/api/v1/vouchers/validate', [
        'code' => $voucher->code,
        'subtotal' => 200000,
    ])->assertStatus(200)
        ->assertJsonPath('data.code', $voucher->code)
        ->assertJsonPath('data.type', 'persen')
        ->assertJsonPath('data.value', 10)
        ->assertJsonPath('data.discount', 20000);
});

it('rejects an unknown voucher with 422', function () {
    postJson('/api/v1/vouchers/validate', ['code' => 'TIDAKADA', 'subtotal' => 200000])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['code']]);
});

it('rejects a voucher below min_spend with 422', function () {
    $voucher = makeVoucher(['min_spend' => 500000]);

    $response = postJson('/api/v1/vouchers/validate', ['code' => $voucher->code, 'subtotal' => 100000]);
    $response->assertStatus(422)
        ->assertJsonStructure(['errors' => ['code']]);

    expect($response->json('errors.code.0'))->toContain('Minimal belanja');
});

it('rejects an exhausted voucher (usage_limit reached)', function () {
    $voucher = makeVoucher(['usage_limit' => 1, 'usage_per_user' => 1]);

    $customer = makeCustomer();
    $order = Order::create([
        'order_number' => 'CBM-EXH-'.uniqid(),
        'user_id' => $customer->id,
        'status' => 'dibayar',
        'subtotal' => 150000,
        'shipping_cost' => 10000,
        'discount' => 15000,
        'total' => 145000,
        'payment_method' => 'transfer_bca',
        'address_snapshot' => validAddress(),
    ]);

    VoucherUsage::create([
        'voucher_id' => $voucher->id,
        'user_id' => $customer->id,
        'order_id' => $order->id,
        'used_at' => now(),
        'discount' => 15000,
    ]);

    $response = postJson('/api/v1/vouchers/validate', [
        'code' => $voucher->code,
        'subtotal' => 200000,
    ]);

    $response->assertStatus(422)
        ->assertJsonStructure(['errors' => ['code']]);

    expect($response->json('errors.code.0'))->toContain('batas pemakaian');
});

it('blocks an exhausted voucher at checkout with 422', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 10]);
    makeShippingRates();

    $voucher = makeVoucher(['usage_limit' => 1, 'min_spend' => 1000]);

    // Kuota sudah terpakai order lain
    $customer = makeCustomer();
    $usedOrder = Order::create([
        'order_number' => 'CBM-USED-'.uniqid(),
        'user_id' => $customer->id,
        'status' => 'selesai',
        'subtotal' => 150000,
        'shipping_cost' => 10000,
        'discount' => 15000,
        'total' => 145000,
        'payment_method' => 'transfer_bca',
        'address_snapshot' => validAddress(),
    ]);
    VoucherUsage::create([
        'voucher_id' => $voucher->id,
        'user_id' => $customer->id,
        'order_id' => $usedOrder->id,
        'used_at' => now(),
        'discount' => 15000,
    ]);

    $token = (string) \Str::uuid();
    $cart = Cart::create(['guest_token' => $token]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);

    postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'voucher_code' => $voucher->code,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => $token])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['voucher_code']]);

    expect(Order::count())->toBe(1); // hanya order lama, checkout gagal
});
