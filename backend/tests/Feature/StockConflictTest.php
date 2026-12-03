<?php

use App\Models\Cart;
use App\Models\CartItem;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Stok kurang → 409 (tambah ke keranjang & ubah jumlah).
*/

it('returns 409 when adding more than available stock', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 2, 'reserved_stock' => 1]);

    $response = postJson('/api/v1/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 5,
    ], ['X-Cart-Token' => (string) \Str::uuid()]);

    $response->assertStatus(409)
        ->assertJsonStructure(['errors' => ['message']]);

    expect($response->json('errors.message'))->toContain('Stok tidak mencukupi');
});

it('returns 409 when raising quantity beyond available stock', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 3]);

    $token = (string) \Str::uuid();
    $cart = Cart::create(['guest_token' => $token]);
    $item = CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);

    patchJson("/api/v1/cart/items/{$item->id}", ['quantity' => 10], ['X-Cart-Token' => $token])
        ->assertStatus(409)
        ->assertJsonStructure(['errors' => ['message']]);

    expect($item->fresh()->quantity)->toBe(1);
});

it('adds and updates cart items when stock is sufficient', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 10, 'price' => 50000]);

    $token = (string) \Str::uuid();

    $add = postJson('/api/v1/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 2,
    ], ['X-Cart-Token' => $token]);

    $add->assertStatus(200)
        ->assertJsonPath('data.item_count', 2)
        ->assertJsonPath('data.subtotal', 100000)
        ->assertJsonPath('data.total', 100000)
        ->assertJsonPath('data.items.0.stock', 10);

    $itemId = $add->json('data.items.0.id');

    patchJson("/api/v1/cart/items/{$itemId}", ['quantity' => 3], ['X-Cart-Token' => $token])
        ->assertStatus(200)
        ->assertJsonPath('data.item_count', 3)
        ->assertJsonPath('data.items.0.quantity', 3);

    getJson('/api/v1/cart', ['X-Cart-Token' => $token])
        ->assertStatus(200)
        ->assertJsonPath('data.item_count', 3);
});
