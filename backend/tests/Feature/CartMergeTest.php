<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\User;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Cart merge: guest cart (X-Cart-Token) → cart user saat login (POST /cart/merge).
*/

it('merges a guest cart into the logged-in user cart', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variantA = makeVariant($product, ['stock' => 10, 'price' => 50000]);
    $variantB = makeVariant($product, ['stock' => 8, 'price' => 30000]);

    $guestToken = (string) \Str::uuid();
    $guestCart = Cart::create(['guest_token' => $guestToken]);
    CartItem::create(['cart_id' => $guestCart->id, 'variant_id' => $variantA->id, 'quantity' => 2]);

    // User sudah punya cart dgn varian yang sama (quantity dijumlah)
    $user = makeCustomer();
    $userCart = Cart::create(['user_id' => $user->id]);
    CartItem::create(['cart_id' => $userCart->id, 'variant_id' => $variantA->id, 'quantity' => 1]);
    CartItem::create(['cart_id' => $userCart->id, 'variant_id' => $variantB->id, 'quantity' => 1]);

    $token = $user->createToken('spa')->plainTextToken;

    $response = postJson('/api/v1/cart/merge', [], [
        'Authorization' => 'Bearer '.$token,
        'X-Cart-Token' => $guestToken,
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.item_count', 4); // 2+1 varian A + 1 varian B

    $items = collect($response->json('data.items'));
    expect($items->firstWhere('variant.id', $variantA->id)['quantity'])->toBe(3)
        ->and($items->firstWhere('variant.id', $variantB->id)['quantity'])->toBe(1);

    // Cart tamu dihapus, cart user bertahan
    expect(Cart::find($guestCart->id))->toBeNull()
        ->and($userCart->fresh()->items()->count())->toBe(2);

    // Setelah merge, GET /cart (Bearer) menampilkan data gabungan
    getJson('/api/v1/cart', ['Authorization' => 'Bearer '.$token])
        ->assertStatus(200)
        ->assertJsonPath('data.item_count', 4);
});

it('caps merged quantity at available stock', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 3]);

    $guestToken = (string) \Str::uuid();
    $guestCart = Cart::create(['guest_token' => $guestToken]);
    CartItem::create(['cart_id' => $guestCart->id, 'variant_id' => $variant->id, 'quantity' => 3]);

    $user = makeCustomer();
    $userCart = Cart::create(['user_id' => $user->id]);
    CartItem::create(['cart_id' => $userCart->id, 'variant_id' => $variant->id, 'quantity' => 2]);

    $response = postJson('/api/v1/cart/merge', [], [
        'Authorization' => 'Bearer '.$user->createToken('spa')->plainTextToken,
        'X-Cart-Token' => $guestToken,
    ]);

    $response->assertStatus(200);

    // 2 + 3 = 5, tapi stok hanya 3 → dipatok 3
    expect($response->json('data.items.0.quantity'))->toBe(3);
});
