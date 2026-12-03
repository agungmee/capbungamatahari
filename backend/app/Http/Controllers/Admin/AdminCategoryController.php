<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CatalogCache;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminCategoryController extends Controller
{
    use RespondsJson;

    public function index()
    {
        return $this->ok(CategoryResource::tree());
    }

    public function store(Request $request)
    {
        $data = $this->validateCategory($request);

        $category = Category::create($data + [
            'slug' => $data['slug'] ?: Str::slug($data['name']),
        ]);

        CatalogCache::flushCatalog();

        return $this->ok(CategoryResource::make($category->fresh()))->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $category = Category::findOrFail($id);
        $data = $this->validateCategory($request, $category);

        $category->update($data + [
            'slug' => $data['slug'] ?: $category->slug,
        ]);

        CatalogCache::flushCatalog();

        return $this->ok(CategoryResource::make($category->fresh()));
    }

    /**
     * POST /admin/categories/{id}/icon-image — upload gambar ikon kategori
     * (menggantikan ikon vektor saat tampil). File disimpan menimpa nama
     * per kategori; DELETE menghapusnya (kembali ke ikon vektor).
     */
    public function iconImage(Request $request, int $id)
    {
        $category = Category::findOrFail($id);
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,svg,gif', 'max:2048'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $path = $file->storeAs('categories', 'icon-'.$category->id.'.'.$ext, 'public');

        if ($path === false) {
            return $this->fail('Gagal menyimpan gambar ikon.', 500);
        }

        // Bersihkan file ekstensi lama agar tak menumpuk (URL tetap stabil).
        foreach (['jpg', 'jpeg', 'png', 'webp', 'svg', 'gif'] as $old) {
            $oldPath = 'categories/icon-'.$category->id.'.'.$old;
            // $path dari storeAs sudah berprefix 'categories/' — jangan
            // ditambah lagi (komparasi ganda ini dulu membuat file baru
            // dianggap ekstensi lama dan terhapus oleh pembersihnya sendiri).
            if ($oldPath !== $path && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $category->update(['icon_image' => '/storage/'.$path]);
        CatalogCache::flushCatalog();

        return $this->ok(['icon_image' => '/storage/'.$path]);
    }

    /**
     * DELETE /admin/categories/{id}/icon-image — kembali ke ikon vektor.
     */
    public function destroyIconImage(int $id)
    {
        $category = Category::findOrFail($id);

        if ($category->icon_image) {
            $relative = preg_replace('#^/storage/#', '', $category->icon_image);
            if ($relative && Storage::disk('public')->exists($relative)) {
                Storage::disk('public')->delete($relative);
            }
        }

        $category->update(['icon_image' => null]);
        CatalogCache::flushCatalog();

        return $this->ok(['icon_image' => null]);
    }

    public function destroy(int $id)
    {
        $category = Category::withCount('products')->findOrFail($id);

        if ($category->products_count > 0 || $category->children()->exists()) {
            return $this->fail('Kategori masih berisi produk atau sub-kategori.', 409);
        }

        $category->delete();
        CatalogCache::flushCatalog();

        return $this->ok(['message' => 'Kategori dihapus.']);
    }

    protected function validateCategory(Request $request, ?Category $ignore = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'icon' => ['required', 'in:ulekan,cabai,rempah,botol,sachet,bubuk,paket,saus,minyak,cuka'],
            'color' => ['required', 'string', 'max:20'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);
    }
}
