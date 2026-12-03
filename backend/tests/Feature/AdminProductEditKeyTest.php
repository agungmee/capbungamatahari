<?php

use App\Models\Product;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

/*
| Edit produk memakai edit_key acak (bukan id) dan respons admin mengirim
| images berbentuk object {id, url, alt, ...} — bukan array string URL
| seperti resource publik (preview tab Media bergantung pada ini).
*/

it('shows a product by its random edit key, not by id', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $product = makeProduct(makeCategory());

    expect($product->edit_key)->toMatch('/^[a-f0-9]{16}$/');

    getJson('/api/v1/admin/products/'.$product->edit_key)
        ->assertStatus(200)
        ->assertJsonPath('data.edit_key', $product->edit_key)
        ->assertJsonPath('data.id', $product->id);

    // Id numerik tidak lagi menjadi kunci akses di URL
    getJson('/api/v1/admin/products/'.$product->id)
        ->assertStatus(404);
});

it('returns image objects for the admin media tab', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $product = makeProduct(makeCategory());

    $response = getJson('/api/v1/admin/products/'.$product->edit_key);
    $response->assertStatus(200);

    $images = $response->json('data.images');
    expect($images)->not->toBeEmpty();
    expect($images[0])->toHaveKeys(['id', 'path', 'url', 'sort_order', 'alt']);
    expect($images[0]['url'])->toContain('/storage/');
});

it('keeps product edit keys unique across duplicates', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $product = makeProduct(makeCategory());

    $copy = Product::create([
        'category_id' => $product->category_id,
        'name' => 'Salinan Produk',
        'slug' => 'salinan-'.uniqid(),
        'description' => 'Deskripsi salinan.',
        'material' => 'Cabai bubuk',
        'care_instructions' => 'Simpan di tempat kering, jauhkan dari sinar matahari langsung.',
        'gender' => 'unisex',
        'age_min_months' => 0,
        'age_max_months' => 144,
        'status' => 'draft',
        'weight_gram' => 100,
    ]);

    expect($copy->edit_key)->not->toBe($product->edit_key);
});
