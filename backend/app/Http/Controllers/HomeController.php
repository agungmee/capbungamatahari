<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductCardResource;
use App\Models\Banner;
use App\Models\Product;
use App\Services\CatalogCache;
use Illuminate\Routing\Controller;

class HomeController extends Controller
{
    use RespondsJson;

    /**
     * GET /brand — identitas visual toko (logo & favicon hasil upload di
     * pengaturan) untuk storefront. Ringan + cache singkat.
     */
    public function brand()
    {
        $data = \Illuminate\Support\Facades\Cache::remember('brand.public', 30, fn () => [
            'store_name' => \App\Models\Setting::get('store_name', config('app.name')),
            'logo_url' => \App\Models\Setting::get('store_logo_url'),
            'favicon_url' => \App\Models\Setting::get('store_favicon_url'),
        ]);

        return $this->ok($data);
    }

    public function index()
    {
        $ttl = (int) config('cbm.catalog_cache_ttl', 300);

        $data = CatalogCache::remember('home', $ttl, function () {
            $banners = Banner::query()
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
                })
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Banner $b) => [
                    'id' => $b->id,
                    'title' => $b->title,
                    'subtitle' => $b->subtitle,
                    'image' => \Illuminate\Support\Facades\Storage::disk('public')->url($b->image_path),
                    'link' => $b->link ?? '/',
                    'sort_order' => (int) $b->sort_order,
                ])->all();

            $popular = Product::active()
                ->with(['category', 'variants', 'images'])
                ->orderByDesc('review_count')
                ->orderByDesc('rating')
                ->limit(8)
                ->get();

            $new = Product::active()
                ->with(['category', 'variants', 'images'])
                ->latest('created_at')
                ->limit(8)
                ->get();

            return [
                'banners' => $banners,
                'categories' => CategoryResource::featured(),
                'popular_products' => ProductCardResource::collection($popular),
                'new_products' => ProductCardResource::collection($new),
            ];
        });

        return $this->ok($data);
    }
}
