<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| Tab status pesanan (ala Shopee): filter ?status= menerima beberapa nilai
| dipisah koma — tab "Dibatalkan" mencakup kedaluwarsa.
*/


it('filters orders by a comma-joined status list', function () {
    $user = \App\Models\User::factory()->create(['role' => 'customer']);
    $dibatalkan = makeUserOrder('dibatalkan', $user);
    $kedaluwarsa = makeUserOrder('kedaluwarsa', $user);
    makeUserOrder('menunggu_pembayaran', $user);
    Sanctum::actingAs($user);

    $response = getJson('/api/v1/me/orders?status=dibatalkan,kedaluwarsa');
    $response->assertStatus(200);

    $numbers = array_column($response->json('data') ?? [], 'order_number');
    expect($numbers)
        ->toContain($dibatalkan->order_number)
        ->toContain($kedaluwarsa->order_number)
        ->toHaveCount(2);
});

it('still filters by a single status', function () {
    $user = \App\Models\User::factory()->create(['role' => 'customer']);
    makeUserOrder('selesai', $user);
    makeUserOrder('menunggu_pembayaran', $user);
    Sanctum::actingAs($user);

    $response = getJson('/api/v1/me/orders?status=selesai');
    $response->assertStatus(200);
    expect($response->json('data'))->toHaveCount(1);
});

it('menampilkan jumlah pesanan per tab status untuk badge penghitung', function () {
    $user = \App\Models\User::factory()->create(['role' => 'customer']);
    makeUserOrder('diproses', $user);
    makeUserOrder('diproses', $user);
    makeUserOrder('dikirim', $user);

    $admin = \App\Models\User::factory()->create(['role' => 'super_admin']);
    Sanctum::actingAs($admin);

    $response = getJson('/api/v1/admin/orders/counts');
    $response->assertStatus(200);

    $counts = $response->json('data');
    expect($counts['diproses'])->toBe(2)
        ->and($counts['dikirim'])->toBe(1)
        ->and($counts['menunggu_pembayaran'])->toBe(0)
        ->and($counts)->toHaveKeys(['menunggu_pembayaran', 'dibayar', 'diproses', 'dikirim', 'selesai', 'dibatalkan']);
});
