<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Services\CatalogCache;
use App\Services\FlashSale;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * GET /flash-sale — campaign flash sale yang sedang berjalan + itemnya.
 * Respons null saat tak ada campaign (storefront menyembunyikan section).
 */
class FlashSaleController extends Controller
{
    use RespondsJson;

    /** TTL singkat: countdown & kuota terjual harus segar. */
    protected const TTL = 60;

    public function index()
    {
        $data = CatalogCache::remember('flashsale.public', self::TTL, function () {
            $campaign = FlashSale::activeCampaign();
            if ($campaign === null) {
                return null;
            }

            $map = FlashSale::activeItems();
            if ($map->isEmpty()) {
                return null;
            }

            $products = Product::with('images')
                ->whereIn('id', $map->pluck('item.variant.product_id')->unique()->all())
                ->get()
                ->keyBy('id');

            return [
                'campaign' => [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'starts_at' => $campaign->starts_at?->toIso8601String(),
                    'ends_at' => $campaign->ends_at?->toIso8601String(),
                ],
                'items' => $map->values()
                    ->map(fn (array $entry) => $this->itemResource(
                        $entry['item'],
                        $products->get($entry['item']->variant->product_id),
                        $entry['sold'],
                    ))
                    ->reject(fn (array $r) => $r['product'] === null)
                    ->values()
                    ->all(),
            ];
        });

        return $this->ok($data);
    }

    protected function itemResource(FlashSaleItem $item, ?Product $product, int $sold): array
    {
        $variant = $item->variant;

        // Cover produk; bila kosong, foto varian.
        $image = $product?->images->whereNull('variant_id')->first()
            ?? $product?->images->first()
            ?? $variant->images->first();

        $original = (int) $variant->price;
        $discount = $original > 0
            ? min(99, (int) round((($original - $item->flash_price) / $original) * 100))
            : 0;

        return [
            'product' => $product === null ? null : [
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => $product->name,
            ],
            'image' => $image ? Storage::disk('public')->url($image->path) : null,
            'original_price' => $original,
            'flash_price' => (int) $item->flash_price,
            'discount_percent' => $discount,
            'variant' => [
                'id' => $variant->id,
                'size' => $variant->size,
                'color' => $variant->color,
            ],
            'sold' => $item->stock_limit > 0 ? min($sold, $item->stock_limit) : $sold,
            'stock_limit' => (int) $item->stock_limit,
        ];
    }
}
