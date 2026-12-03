<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;

class CategoryResource
{
    public static function make(Category $category, bool $withChildren = true): array
    {
        $children = $withChildren
            ? $category->children->filter->is_active->map(fn ($c) => self::make($c, true))->values()->all()
            : null;

        $iconImage = $category->icon_image
            ? Storage::disk('public')->url($category->icon_image)
            : null;

        return array_filter([
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'icon' => $category->icon,
            'icon_image' => $iconImage,
            'color' => $category->color,
            'sort_order' => (int) $category->sort_order,
            'is_active' => (bool) $category->is_active,
            'is_featured' => (bool) $category->is_featured,
            'product_count' => self::productCount($category),
            'children' => $children,
        ], fn ($v) => $v !== null);
    }

    protected static function productCount(Category $category): int
    {
        $ids = $category->subtreeIds();

        return Product::active()
            ->whereIn('category_id', $ids)
            ->count();
    }

    /**
     * Kategori ditonjolkan sebagai ikon bulat di beranda (PRD §7.4, maks 7).
     * Data datar tanpa anak agar ringan.
     *
     * @return list<array>
     */
    public static function featured(): array
    {
        $featured = Category::active()
            ->where('is_featured', true)
            ->orderBy('sort_order')
            ->limit(7)
            ->get();

        return $featured->map(fn ($c) => self::make($c, false))->values()->all();
    }

    /**
     * Pohon kategori aktif (hanya parent/children tanpa parent lain).
     *
     * @return list<array>
     */
    public static function tree(): array
    {
        $roots = Category::active()->whereNull('parent_id')->orderBy('sort_order')->get()->load('children');

        return $roots->map(fn ($c) => self::make($c, true))->values()->all();
    }
}
