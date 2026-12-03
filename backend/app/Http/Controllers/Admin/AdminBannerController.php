<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Banner;
use App\Services\CatalogCache;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Banner: POST/PUT multipart (image/mobile_image) ATAU JSON biasa.
 */
class AdminBannerController extends Controller
{
    use RespondsJson;

    public function index()
    {
        $banners = Banner::orderBy('sort_order')->get()
            ->map(fn (Banner $b) => $this->resource($b))
            ->values();

        return $this->ok($banners->all());
    }

    public function store(Request $request)
    {
        $data = $this->validateBanner($request, true);

        if (! $request->hasFile('image')) {
            return $this->fieldErrors(['image' => ['Gambar banner wajib diunggah.']]);
        }

        $data['image_path'] = $this->storeFile($request, 'image');
        if ($request->hasFile('mobile_image')) {
            $data['mobile_image_path'] = $this->storeFile($request, 'mobile_image');
        }

        $banner = Banner::create($data);

        CatalogCache::flushCatalog();

        return $this->ok($this->resource($banner))->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $banner = Banner::findOrFail($id);
        $data = $this->validateBanner($request, false);

        if ($request->hasFile('image')) {
            Storage::disk('public')->delete($banner->image_path);
            $data['image_path'] = $this->storeFile($request, 'image');
        }
        if ($request->hasFile('mobile_image')) {
            $data['mobile_image_path'] = $this->storeFile($request, 'mobile_image');
        } elseif (array_key_exists('mobile_image', $data) && $data['mobile_image'] === null) {
            // "" dikirim saat clear → hapus gambar mobile
            if ($banner->mobile_image_path) {
                Storage::disk('public')->delete($banner->mobile_image_path);
            }
            $data['mobile_image_path'] = null;
        }

        unset($data['mobile_image']);
        $banner->update($data);

        CatalogCache::flushCatalog();

        return $this->ok($this->resource($banner->fresh()));
    }

    public function destroy(int $id)
    {
        $banner = Banner::findOrFail($id);

        Storage::disk('public')->delete($banner->image_path);
        if ($banner->mobile_image_path) {
            Storage::disk('public')->delete($banner->mobile_image_path);
        }

        $banner->delete();
        CatalogCache::flushCatalog();

        return response()->noContent();
    }

    protected function validateBanner(Request $request, bool $isCreate): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'link' => ['nullable', 'string', 'max:300'],
            'type' => ['sometimes', 'in:hero,promo'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes'],
            'mobile_image' => ['nullable'],
        ]);

        // is_active datang sebagai "true"/"false" dari multipart
        if (array_key_exists('is_active', $data)) {
            $value = $data['is_active'];
            $data['is_active'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
        }

        return $data;
    }

    protected function storeFile(Request $request, string $field): string
    {
        $file = $request->file($field);
        $ext = strtolower($file->extension() ?: 'svg');
        $name = 'banner-'.Str::lower(Str::random(10)).'.'.$ext;

        return $file->storeAs('banners', $name, 'public');
    }

    protected function resource(Banner $b): array
    {
        return [
            'id' => $b->id,
            'title' => $b->title,
            'subtitle' => $b->subtitle,
            // Path kosong -> null, bukan URL rusak '…/storage/' yang membuat
            // <img> menampilkan ikon gambar pecah di admin & storefront.
            'image' => $b->image_path
                ? Storage::disk('public')->url($b->image_path)
                : null,
            'mobile_image' => $b->mobile_image_path
                ? Storage::disk('public')->url($b->mobile_image_path)
                : null,
            'link' => $b->link,
            'type' => $b->type,
            'starts_at' => $b->starts_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'sort_order' => (int) $b->sort_order,
            'is_active' => (bool) $b->is_active,
        ];
    }
}
