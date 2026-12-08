<?php

use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

/*
| Urutan manual section "Semua Produk" beranda: admin menyimpan urutan id,
| storefront memakai sort=beranda; produk tanpa urutan menyusul (terbaru dulu).
*/

it('saves the home order and the storefront follows it', function () {
    $category = makeCategory();
    $a = makeProduct($category, ['name' => 'Produk A', 'created_at' => now()->subDays(3)]);
    $b = makeProduct($category, ['name' => 'Produk B', 'created_at' => now()->subDays(2)]);
    $c = makeProduct($category, ['name' => 'Produk C', 'created_at' => now()->subDay()]);
    $d = makeProduct($category, ['name' => 'Produk D', 'created_at' => now()]);

    Sanctum::actingAs(makeAdmin('super_admin'));
    putJson('/api/v1/admin/products/home-order', ['ids' => [$b->id, $a->id]])
        ->assertStatus(200)
        ->assertJsonPath('data.0.id', $b->id)
        ->assertJsonPath('data.1.id', $a->id)
        ->assertJsonPath('data.0.home_position', 1);

    $ids = collect(getJson('/api/v1/products?sort=beranda&per_page=50')->json('data'))->pluck('id')->all();
    // B, A diurutkan manual; sisanya terbaru dulu (D, C).
    expect($ids)->toBe([$b->id, $a->id, $d->id, $c->id]);

    // Simpan ulang mengganti urutan lama sepenuhnya.
    putJson('/api/v1/admin/products/home-order', ['ids' => [$c->id]])->assertStatus(200);
    expect($a->fresh()->home_position)->toBeNull();
    expect($c->fresh()->home_position)->toBe(1);

    getJson('/api/v1/admin/products/home-order')
        ->assertStatus(200)
        ->assertJsonPath('data.0.id', $c->id);
});

it('rejects the home order endpoint for guests', function () {
    putJson('/api/v1/admin/products/home-order', ['ids' => []])->assertStatus(401);
});
