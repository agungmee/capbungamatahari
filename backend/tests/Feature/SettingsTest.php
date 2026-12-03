<?php

use App\Models\Setting;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

/*
| Pengaturan admin: field alamat lengkap (asal ekspedisi), reset null,
| dan endpoint brand publik untuk logo/favicon storefront.
*/

function actingAsAdmin(): void
{
    Sanctum::actingAs(makeAdmin('super_admin'));
}

it('saves the full shipping address fields', function () {
    actingAsAdmin();

    patchJson('/api/v1/admin/settings', [
        'store_district' => 'Pulogadung',
        'store_city' => 'Jakarta Timur',
        'store_province' => 'DKI Jakarta',
        'store_postal_code' => '13260',
        'store_latitude' => -6.1889,
        'store_longitude' => 106.9078,
    ])->assertStatus(200)
        ->assertJsonPath('data.store_district', 'Pulogadung')
        ->assertJsonPath('data.store_postal_code', '13260')
        ->assertJsonPath('data.store_latitude', -6.1889);

    expect(Setting::get('store_city'))->toBe('Jakarta Timur');
});

it('resets a setting to its default when PATCHed with null', function () {
    actingAsAdmin();
    Setting::put('store_district', 'Lama');

    // Kolom settings.value NOT NULL — null dulu memicu500 (regresi).
    patchJson('/api/v1/admin/settings', ['store_district' => null])
        ->assertStatus(200)
        ->assertJsonPath('data.store_district', null);

    expect(Setting::get('store_district'))->toBeNull();
});

it('exposes brand logo and favicon to the public', function () {
    Setting::put('store_logo_url', '/storage/brand/logo.png');
    Setting::put('store_favicon_url', '/storage/brand/favicon.png');

    getJson('/api/v1/brand')->assertStatus(200)
        ->assertJsonPath('data.logo_url', '/storage/brand/logo.png')
        ->assertJsonPath('data.favicon_url', '/storage/brand/favicon.png');
});

it('keeps existing warehouse coordinates when payload sends null', function () {
    actingAsAdmin();
    Setting::put('store_latitude', -6.1869);
    Setting::put('store_longitude', 106.9166);

    // Form yang gagal memuat koordinat mengirim null — tidak boleh
    // menghapus titik asal ongkir gudang.
    patchJson('/api/v1/admin/settings', [
        'store_name' => 'Cap Bunga Matahari',
        'store_latitude' => null,
        'store_longitude' => null,
    ])->assertStatus(200);

    expect((float) Setting::get('store_latitude'))->toBe(-6.1869)
        ->and((float) Setting::get('store_longitude'))->toBe(106.9166);

    // Koordinat baru tetap bisa diubah lewat nilai numerik.
    patchJson('/api/v1/admin/settings', ['store_latitude' => -6.2011])->assertStatus(200);
    expect((float) Setting::get('store_latitude'))->toBe(-6.2011);
});

it('keeps logo and favicon when settings payload sends null', function () {
    actingAsAdmin();
    Setting::put('store_logo_url', '/storage/brand/logo.png');

    // Preview gagal memuat bisa mengosongkan field — payload null tidak
    // boleh menghapus logo yang tersimpan.
    patchJson('/api/v1/admin/settings', [
        'store_name' => 'Cap Bunga Matahari',
        'store_logo_url' => null,
    ])->assertStatus(200);

    expect(Setting::get('store_logo_url'))->toBe('/storage/brand/logo.png');

    // Unggah baru tetap mengganti nilai.
    patchJson('/api/v1/admin/settings', ['store_logo_url' => '/storage/brand/logo-baru.png'])
        ->assertStatus(200);
    expect(Setting::get('store_logo_url'))->toBe('/storage/brand/logo-baru.png');
});

it('versions the brand url on upload so browsers pick the new file', function () {
    actingAsAdmin();

    $file = \Illuminate\Http\UploadedFile::fake()->image('logo-baru.png', 120, 120);

    $response = $this->post('/api/v1/admin/settings/brand', ['type' => 'logo', 'file' => $file]);

    $response->assertStatus(200);
    $url = $response->json('data.store_logo_url');
    expect((string) $url)->toMatch('#^/storage/brand/logo\.png\?v=\d+$#');
    expect(Setting::get('store_logo_url'))->toBe($url);
});
