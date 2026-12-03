<?php

use App\Models\Tutorial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Menu Tutorial admin: unggah video (MP4, maks 100 MB), daftar, ubah judul,
| dan hapus — video disajikan dari /storage/tutorials untuk modal player.
*/

function actingAsAdminTutorial(): void
{
    Sanctum::actingAs(\App\Models\User::factory()->create(['role' => 'super_admin']));
}

it('mengunggah video tutorial, mengembalikannya di daftar, lalu menghapus', function () {
    Storage::fake('public');
    actingAsAdminTutorial();

    $response = $this->post('/api/v1/admin/tutorials', [
        'title' => 'Cara Memproses Pesanan',
        'note' => 'Tutorial singkat utk staf.',
        'file' => UploadedFile::fake()->create('tutorial.mp4', 1024, 'video/mp4'),
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.title', 'Cara Memproses Pesanan');
    expect($response->json('data.url'))->toMatch('#^/storage/tutorials/.*\.mp4$#');

    $id = $response->json('data.id');
    getJson('/api/v1/admin/tutorials')
        ->assertStatus(200)
        ->assertJsonCount(1, 'data');

    // Ubah judul tanpa unggah ulang.
    patchJson("/api/v1/admin/tutorials/{$id}", ['title' => 'Judul Baru'])
        ->assertStatus(200)
        ->assertJsonPath('data.title', 'Judul Baru');
    expect(Tutorial::find($id)->title)->toBe('Judul Baru');

    deleteJson("/api/v1/admin/tutorials/{$id}")->assertStatus(200);
    expect(Tutorial::find($id))->toBeNull();
    getJson('/api/v1/admin/tutorials')->assertStatus(200)->assertJsonCount(0, 'data');
});

it('menolak file yang bukan video dan melebihi batas ukuran', function () {
    Storage::fake('public');
    actingAsAdminTutorial();

    $this->post('/api/v1/admin/tutorials', [
        'title' => 'Bukan Video',
        'file' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
    ])->assertStatus(422)->assertJsonValidationErrors(['file']);

    $this->post('/api/v1/admin/tutorials', [
        'title' => 'Terlalu Besar',
        'file' => UploadedFile::fake()->create('raksasa.mp4', 110 * 1024, 'video/mp4'),
    ])->assertStatus(422)->assertJsonValidationErrors(['file']);
});

it('hanya super_admin dan admin yang boleh mengunggah (staf lain ditolak)', function () {
    Storage::fake('public');
    Sanctum::actingAs(\App\Models\User::factory()->create(['role' => 'cs']));

    $this->post('/api/v1/admin/tutorials', [
        'title' => 'Dari CS',
        'file' => UploadedFile::fake()->create('x.mp4', 10, 'video/mp4'),
    ])->assertStatus(403);
});
