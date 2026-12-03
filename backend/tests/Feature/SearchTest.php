<?php

use App\Models\Category;
use App\Models\Product;

use function Pest\Laravel\getJson;

/*
| Pencarian produk spesifik ke NAMA produk:
| - kata yang hanya ada di deskripsi/material/tags TIDAK menghasilkan;
| - semua token kueri wajib ada di nama (AND);
| - nama yang memuat frasa kueri utuh diurutkan paling atas.
| Data produk sengaja dibuat langsung (tanpa gambar/varian) agar fokus
| pada perilaku query pencarian.
*/

function searchProduct(Category $category, string $name, string $description = 'Deskripsi biasa.'): Product
{
    return Product::create([
        'category_id' => $category->id,
        'name' => $name,
        'slug' => 'produk-'.uniqid(),
        'description' => $description,
        'material' => 'Cabai kering',
        'care_instructions' => 'Simpan di tempat kering, jauhkan dari sinar matahari langsung.',
        'gender' => 'unisex',
        'age_min_months' => 0,
        'age_max_months' => 144,
        'status' => 'aktif',
        'weight_gram' => 100,
    ]);
}

function searchNames(string $q): array
{
    $response = getJson('/api/v1/search?q='.urlencode($q));
    $response->assertStatus(200);

    return array_column($response->json('data') ?? [], 'name');
}

it('finds products only by name, never by description alone', function () {
    $category = makeCategory();
    searchProduct($category, 'Sambal Bawang Botol Premium', 'Pedas gurih, bawang goreng renyah.');
    searchProduct($category, 'Bumbu Dasar Rempah Ulek', 'Campuran sambal khas untuk nasi hangat.');

    $names = searchNames('sambal');

    expect($names)->toContain('Sambal Bawang Botol Premium')
        ->not->toContain('Bumbu Dasar Rempah Ulek');
});

it('requires every query token to appear in the product name', function () {
    $category = makeCategory();
    searchProduct($category, 'Bumbu Rendang Instan');
    searchProduct($category, 'Sambal Bawang Rempah');

    // "rempah" ada di nama produk kedua, "bumbu" tidak → produk kedua gugur
    expect(searchNames('bumbu rempah'))->toBeEmpty();

    expect(searchNames('bumbu rendang'))->toContain('Bumbu Rendang Instan');
});

it('ranks names containing the full query phrase first', function () {
    $category = makeCategory();
    searchProduct($category, 'Rendang Bumbu Instan'); // token lengkap, bukan frasa
    searchProduct($category, 'Bumbu Rendang Ulek'); // frasa persis "bumbu rendang"

    expect(searchNames('bumbu rendang'))->toBe(['Bumbu Rendang Ulek', 'Rendang Bumbu Instan']);
});

it('returns nothing for queries without words', function () {
    $category = makeCategory();
    searchProduct($category, 'Sambal Bawang Botol');

    expect(searchNames('???'))->toBeEmpty()
        ->and(searchNames(''))->toBeEmpty();
});
