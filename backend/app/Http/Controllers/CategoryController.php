<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductCardResource;
use App\Models\Category;
use App\Services\CatalogCache;
use App\Services\ProductQuery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CategoryController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $ttl = (int) config('cbm.catalog_cache_ttl', 300);

        $tree = CatalogCache::remember('categories.tree', $ttl, fn () => CategoryResource::tree());

        return $this->ok($tree);
    }

    public function products(Request $request, string $slug)
    {
        $category = Category::active()->where('slug', $slug)->firstOrFail();

        $ids = $category->subtreeIds();

        [$items, $paginator] = ProductQuery::forRequest($request)
            ->whereActive()
            ->whereCategoryIn($ids)
            ->applyFilters()
            ->applySort()
            ->paginate($request->integer('per_page', 20) ?: 20);

        $parent = $category->parent;

        return $this->paginated($items, $paginator, [
            'category' => [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent' => $parent ? ['name' => $parent->name, 'slug' => $parent->slug] : null,
            ],
        ]);
    }
}
