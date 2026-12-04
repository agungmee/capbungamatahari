<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\Setting;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Checkout happy path: guest cart → alamat valid → ongkir cocok →
| order menunggu_pembayaran + instruksi bayar + stok di-reserve.
*/

beforeEach(function () {
    Setting::put('bank_accounts', [
        ['bank' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'Cap Bunga Matahari'],
    ]);
});

it('creates a pending order with payment instructions and reserves stock', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 10, 'price' => 89000]);
    makeShippingRates();

    $cart = Cart::create(['guest_token' => '11111111-1111-1111-1111-111111111111']);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 2]);

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 9000 + 4000, // 0.24kg → ceil = 1kg
        'payment_method' => 'transfer_bca',
        'notes' => 'Tolong dibungkus rapi.',
    ], ['X-Cart-Token' => '11111111-1111-1111-1111-111111111111']);

    $response->assertStatus(200)
        ->assertJsonPath('data.order.status', 'menunggu_pembayaran')
        ->assertJsonPath('data.order.subtotal', 178000)
        ->assertJsonPath('data.order.shipping_cost', 13000)
        ->assertJsonPath('data.order.total', 191000)
        ->assertJsonPath('data.order.payment.method', 'transfer_bca')
        ->assertJsonPath('data.order.payment.instructions.kind', 'bank')
        ->assertJsonPath('data.order.payment.instructions.bank', 'BCA')
        ->assertJsonPath('data.order.payment.instructions.base_amount', 191000)
        ->assertJsonPath('data.order.items.0.quantity', 2)
        ->assertJsonPath('data.order.items.0.sku', $variant->sku);

    // Nominal transfer = total + kode unik 1–999 (mudah dicocokkan di mutasi).
    $unique = $response->json('data.order.payment.unique_code');
    expect($unique)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(999)
        ->and($response->json('data.order.payment.instructions.amount'))->toBe(191000 + $unique);

    expect($response->json('data.order.order_number'))->not->toBeEmpty()
        ->and($response->json('data.order.expires_at'))->not->toBeNull()
        ->and($response->json('data.order.payment.instructions.steps'))->not->toBeEmpty();

    // Stok di-reserve: stock tetap, reserved_stock naik
    $variant->refresh();
    expect($variant->stock)->toBe(10)
        ->and($variant->reserved_stock)->toBe(2);

    // Keranjang kosong setelah checkout
    expect($cart->fresh()->items)->toHaveCount(0);

    // Log status awal tercatat
    expect(\App\Models\Order::first()->statusLogs()->count())->toBe(1);
});

it('rejects checkout when shipping_cost does not match the rates', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product);
    makeShippingRates();

    $cart = Cart::create(['guest_token' => '22222222-2222-2222-2222-222222222222']);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);

    postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 1, // tidak sesuai tarif
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => '22222222-2222-2222-2222-222222222222'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['shipping_cost']]);
});

it('rejects checkout with invalid address fields', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product);
    makeShippingRates();

    $cart = Cart::create(['guest_token' => '33333333-3333-3333-3333-333333333333']);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);

    postJson('/api/v1/checkout', [
        'address' => validAddress([
            'phone' => '5551234',            // bukan 08/+62
            'postal_code' => '165',           // bukan 5 digit
            'detail' => 'pendek',             // < 10 karakter
        ]),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => '33333333-3333-3333-3333-333333333333'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['address.phone', 'address.postal_code', 'address.detail']]);
});

it('membayar sebagian item keranjang dan membiarkan sisanya tetap tersimpan', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $varianA = makeVariant($product, ['stock' => 5, 'price' => 50000, 'size' => '50 gr', 'weight_gram' => 200]);
    $varianB = makeVariant($product, ['stock' => 5, 'price' => 30000, 'size' => '100 gr', 'weight_gram' => 200]);
    makeShippingRates();

    $token = '22222222-2222-2222-2222-222222222222';
    $cart = Cart::create(['guest_token' => $token]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $varianA->id, 'quantity' => 1]);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $varianB->id, 'quantity' => 1]);

    $itemA = $cart->items()->where('variant_id', $varianA->id)->first();

    // Bayar hanya item A (200g → dibulatkan 1kg = 13.000).
    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
        'item_ids' => [$itemA->id],
    ], ['X-Cart-Token' => $token]);

    $response->assertStatus(200)
        ->assertJsonPath('data.order.subtotal', 50000)
        ->assertJsonPath('data.order.total', 63000);
    expect($response->json('data.order.items'))->toHaveCount(1);

    // Item B tidak dibeli — masih tersimpan di keranjang.
    $sisa = $cart->items()->get();
    expect($sisa)->toHaveCount(1)
        ->and($sisa->first()->variant_id)->toBe($varianB->id);
});
