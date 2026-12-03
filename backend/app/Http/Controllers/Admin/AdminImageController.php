<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\ProductImage;
use App\Services\CatalogCache;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

class AdminImageController extends Controller
{
    use RespondsJson;

    /**
     * PATCH /admin/images/{id} — {sort_order, alt} atau {delete: true}.
     */
    public function update(Request $request, int $id)
    {
        $image = ProductImage::findOrFail($id);

        $data = $request->validate([
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'alt' => ['nullable', 'string', 'max:255'],
            'delete' => ['sometimes', 'boolean'],
        ]);

        if ($request->boolean('delete')) {
            return $this->destroy($id);
        }

        $image->update(array_intersect_key($data, array_flip(['sort_order', 'alt'])));

        CatalogCache::flushCatalog();

        return $this->ok([
            'id' => $image->id,
            'path' => $image->path,
            'url' => Storage::disk('public')->url($image->path),
            'sort_order' => $image->sort_order,
            'alt' => $image->alt,
        ]);
    }

    /**
     * DELETE /admin/images/{id} → {data: null} (200) / 204.
     */
    public function destroy(int $id)
    {
        $image = ProductImage::findOrFail($id);

        Storage::disk('public')->delete($image->path);
        $image->delete();

        CatalogCache::flushCatalog();

        return response()->noContent();
    }
}
