<?php

use App\Models\Product;

use function Pest\Laravel\getJson;

/*
| GET /products — seluruh produk aktif, urut terbaru, dipaginasi.
| Dipakai section "Semua Produk" (infinite scroll) di beranda.
*/

it('lists active products newest first with pagination meta', function () {
    $category = makeCategory();
    $old = makeProduct($category, ['name' => 'Produk Lama', 'created_at' => now()->subDays(10)]);
    $new = makeProduct($category, ['name' => 'Produk Baru', 'created_at' => now()]);

    $res = getJson('/api/v1/products?per_page=1')
        ->assertStatus(200)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.current_page', 1)
        // terbaru di halaman pertama
        ->assertJsonPath('data.0.id', $new->id);

    // halaman 2 -> produk lama
    getJson('/api/v1/products?per_page=1&page=2')
        ->assertStatus(200)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('data.0.id', $old->id);
});

it('hides non-active products from the list', function () {
    $category = makeCategory();
    makeProduct($category, ['name' => 'Aktif']);
    makeProduct($category, ['name' => 'Arsip', 'status' => 'nonaktif']);

    getJson('/api/v1/products')
        ->assertStatus(200)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Aktif');
});
