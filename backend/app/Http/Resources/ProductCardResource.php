<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Services\FlashSale;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk persis ProductCard di docs/api/contract.md.
 */
class ProductCardResource
{
    public static function make(Product $product): array
    {
        $product->loadMissing(['category', 'variants', 'images']);

        $variants = $product->variants;
        $basePrice = $variants->min('price');
        $activeSale = $variants->filter(fn ($v) => $v->sale_price !== null && $v->isSaleActive())
            ->min('sale_price');

        // Harga flash sale (campaign aktif, kuota masih ada) diprioritaskan
        // di atas sale biasa — dipakai PDP & semua listing kartu.
        $flashPrice = $variants
            ->map(fn ($v) => FlashSale::priceFor($v))
            ->filter()
            ->min();

        $best = collect([$activeSale, $flashPrice])->filter()->min();
        $salePrice = ($best !== null && $best < $basePrice) ? $best : null;

        $discount = 0;
        if ($salePrice !== null && $basePrice > 0) {
            $discount = min(99, (int) round((($basePrice - $salePrice) / $basePrice) * 100));
        }

        // Cover kartu memakai galeri produk, bukan foto varian.
        $image = $product->images->whereNull('variant_id')->first()
            ?? $product->images->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'category' => [
                'slug' => $product->category->slug,
                'name' => $product->category->name,
            ],
            'price' => (int) $basePrice,
            'sale_price' => $salePrice !== null ? (int) $salePrice : null,
            'discount_percent' => $discount,
            'image' => $image ? Storage::disk('public')->url($image->path) : null,
            'rating' => round((float) $product->rating, 1),
            'review_count' => (int) $product->review_count,
            'sizes' => self::sortSizes($variants->pluck('size')->unique()->values()->all()),
            'colors' => $variants->map(fn ($v) => ['name' => $v->color, 'hex' => $v->color_hex ?? '#CCCCCC'])
                ->unique(fn ($c) => $c['name'])
                ->values()
                ->all(),
            'stock' => (int) $variants->sum(fn ($v) => $v->availableStock()),
            'age_min_months' => (int) $product->age_min_months,
            'age_max_months' => (int) $product->age_max_months,
        ];
    }

    /**
     * Urut ukuran kanonik (NB → toddler → S/M/L/XL); selain itu alfabet.
     *
     * @param  list<string>  $sizes
     * @return list<string>
     */
    protected static function sortSizes(array $sizes): array
    {
        $order = ['NB', '0-3M', '3-6M', '6-12M', '12M', '18M', '2T', '3T', '4T', '5T',
            'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];

        usort($sizes, function ($a, $b) use ($order) {
            $ia = array_search(mb_strtoupper($a), $order, true);
            $ib = array_search(mb_strtoupper($b), $order, true);

            if ($ia === false && $ib === false) {
                return strcmp($a, $b);
            }
            if ($ia === false) {
                return 1;
            }
            if ($ib === false) {
                return -1;
            }

            return $ia <=> $ib;
        });

        return $sizes;
    }

    /**
     * @param  iterable<int, Product>  $products
     * @return list<array>
     */
    public static function collection(iterable $products): array
    {
        return array_map([self::class, 'make'], is_array($products) ? $products : $products->all());
    }
}
