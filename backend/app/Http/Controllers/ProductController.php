<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\ProductCardResource;
use App\Http\Resources\ProductDetailResource;
use App\Models\Product;
use App\Services\CatalogCache;
use App\Services\ProductQuery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ProductController extends Controller
{
    use RespondsJson;

    /**
     * GET /products — seluruh produk aktif (urut terbaru), dipaginasi.
     * Dipakai section "Semua Produk" di beranda (infinite scroll).
     */
    public function index(Request $request)
    {
        [$items, $paginator] = ProductQuery::forRequest($request)
            ->whereActive()
            ->applyFilters()
            ->applySort()
            ->paginate($request->integer('per_page', 24) ?: 24);

        return $this->paginated($items, $paginator);
    }

    public function show(string $slug)
    {
        $ttl = (int) config('cbm.catalog_cache_ttl', 300);

        $data = CatalogCache::remember('product.'.$slug, $ttl, function () use ($slug) {
            $product = Product::active()
                ->with(['category', 'variants', 'images'])
                ->where('slug', $slug)
                ->firstOrFail();

            return ProductDetailResource::make($product);
        });

        return $this->ok($data);
    }

    public function related(string $slug)
    {
        $product = Product::active()->where('slug', $slug)->firstOrFail();

        $related = Product::active()
            ->with(['category', 'variants', 'images'])
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('category_id', $product->category_id)
                    ->orWhere(function ($q2) use ($product) {
                        $q2->where('age_min_months', '<=', $product->age_max_months)
                            ->where('age_max_months', '>=', $product->age_min_months);
                    });
            })
            ->orderByDesc('review_count')
            ->limit(8)
            ->get();

        return $this->ok(ProductCardResource::collection($related));
    }
}
