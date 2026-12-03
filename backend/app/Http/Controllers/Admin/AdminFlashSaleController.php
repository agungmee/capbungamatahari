<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\FlashSaleCampaign;
use App\Models\FlashSaleItem;
use App\Models\ProductVariant;
use App\Services\CatalogCache;
use App\Services\FlashSale;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * CRUD campaign flash sale + item (produk per campaign) untuk panel admin.
 */
class AdminFlashSaleController extends Controller
{
    use RespondsJson;

    public function index()
    {
        $campaigns = FlashSaleCampaign::withCount('items')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (FlashSaleCampaign $c) => $this->campaignResource($c))
            ->values();

        return $this->ok($campaigns->all());
    }

    public function store(Request $request)
    {
        $campaign = FlashSaleCampaign::create($this->validateCampaign($request));

        CatalogCache::flushCatalog();

        return $this->ok($this->campaignResource($campaign->loadCount('items')))->setStatusCode(201);
    }

    public function show(int $id)
    {
        $campaign = FlashSaleCampaign::withCount('items')->findOrFail($id);

        $items = $campaign->items()
            ->with(['variant.product', 'variant.images'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $sold = FlashSale::soldCounts($campaign, $items->pluck('variant_id')->all());

        return $this->ok([
            ...$this->campaignResource($campaign),
            'items' => $items->map(fn (FlashSaleItem $item) => $this->itemResource(
                $item,
                $sold[$item->variant_id] ?? 0,
            ))->values()->all(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $campaign = FlashSaleCampaign::findOrFail($id);
        $campaign->update($this->validateCampaign($request));

        CatalogCache::flushCatalog();

        return $this->ok($this->campaignResource($campaign->fresh()->loadCount('items')));
    }

    public function destroy(int $id)
    {
        FlashSaleCampaign::findOrFail($id)->delete();

        CatalogCache::flushCatalog();

        return response()->noContent();
    }

    public function storeItem(Request $request, int $id)
    {
        $campaign = FlashSaleCampaign::findOrFail($id);

        $data = $request->validate([
            'variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'flash_price' => ['required', 'integer', 'min:1'],
            'stock_limit' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $variant = ProductVariant::with('product')->findOrFail($data['variant_id']);

        if ($data['flash_price'] >= $variant->price) {
            return $this->fieldErrors([
                'flash_price' => ['Harga flash harus lebih kecil dari harga normal (Rp'.number_format($variant->price, 0, ',', '.').').'],
            ]);
        }

        $exists = FlashSaleItem::where('campaign_id', $campaign->id)
            ->where('variant_id', $variant->id)
            ->exists();
        if ($exists) {
            return $this->fieldErrors(['variant_id' => ['Varian ini sudah ada dalam campaign.']]);
        }

        $maxSort = (int) $campaign->items()->max('sort_order');
        $item = $campaign->items()->create([...$data, 'sort_order' => $maxSort + 1]);

        CatalogCache::flushCatalog();

        return $this->ok($this->itemResource($item->load(['variant.product', 'variant.images']), 0))
            ->setStatusCode(201);
    }

    public function updateItem(Request $request, int $id, int $itemId)
    {
        $campaign = FlashSaleCampaign::findOrFail($id);
        $item = FlashSaleItem::where('campaign_id', $campaign->id)->findOrFail($itemId);

        $data = $request->validate([
            'flash_price' => ['sometimes', 'integer', 'min:1'],
            'stock_limit' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $variant = $item->variant()->with('product')->first();
        if (array_key_exists('flash_price', $data) && $data['flash_price'] >= $variant->price) {
            return $this->fieldErrors([
                'flash_price' => ['Harga flash harus lebih kecil dari harga normal (Rp'.number_format($variant->price, 0, ',', '.').').'],
            ]);
        }

        $item->update($data);

        CatalogCache::flushCatalog();

        return $this->ok($this->itemResource($item->fresh()->load(['variant.product', 'variant.images']), 0));
    }

    public function destroyItem(int $id, int $itemId)
    {
        $campaign = FlashSaleCampaign::findOrFail($id);
        FlashSaleItem::where('campaign_id', $campaign->id)->findOrFail($itemId)->delete();

        CatalogCache::flushCatalog();

        return response()->noContent();
    }

    /**
     * GET /admin/flash-sales/variants?search= — pemilih varian untuk item campaign.
     */
    public function variants(Request $request)
    {
        $query = ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('status', 'aktif'))
            ->with(['product:id,name,slug', 'product.images']);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('sku', 'ilike', $term)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'ilike', $term));
            });
        }

        $variants = $query->orderBy('id')
            ->paginate(max(1, min($request->integer('per_page', 20), 50)))
            ->through(function (ProductVariant $v) {
                $image = $v->product->images->whereNull('variant_id')->first()
                    ?? $v->product->images->first();

                return [
                    'id' => $v->id,
                    'product_id' => $v->product_id,
                    'product_name' => $v->product->name,
                    'product_slug' => $v->product->slug,
                    'size' => $v->size,
                    'color' => $v->color,
                    'sku' => $v->sku,
                    'price' => (int) $v->price,
                    'stock' => (int) $v->stock,
                    'image' => $image ? Storage::disk('public')->url($image->path) : null,
                ];
            });

        return response()->json([
            'data' => $variants->items(),
            'meta' => [
                'current_page' => $variants->currentPage(),
                'last_page' => $variants->lastPage(),
                'per_page' => $variants->perPage(),
                'total' => $variants->total(),
            ],
        ]);
    }

    protected function validateCampaign(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        // Request mengirim ISO8601 (sering ber-akhiran Z/UTC), tetapi cast
        // datetime model membaca nilai tersimpan sebagai timezone aplikasi.
        // Konversikan dulu agar tidak geser (mis. 7 jam, Jakarta).
        foreach (['starts_at', 'ends_at'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = \Illuminate\Support\Carbon::parse($data[$field])
                    ->setTimezone(config('app.timezone'));
            }
        }

        return $data;
    }

    protected function campaignResource(FlashSaleCampaign $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'ends_at' => $c->ends_at?->toIso8601String(),
            'is_active' => (bool) $c->is_active,
            'sort_order' => (int) $c->sort_order,
            'status' => $c->status(),
            'items_count' => (int) ($c->items_count ?? $c->items()->count()),
        ];
    }

    protected function itemResource(FlashSaleItem $item, int $sold): array
    {
        $variant = $item->variant;
        $product = $variant->product;
        $image = $product->images->whereNull('variant_id')->first() ?? $product->images->first();

        return [
            'id' => $item->id,
            'variant_id' => $item->variant_id,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
            ],
            'variant' => [
                'id' => $variant->id,
                'size' => $variant->size,
                'color' => $variant->color,
                'sku' => $variant->sku,
                'price' => (int) $variant->price,
                'stock' => (int) $variant->stock,
            ],
            'image' => $image ? Storage::disk('public')->url($image->path) : null,
            'flash_price' => (int) $item->flash_price,
            'stock_limit' => (int) $item->stock_limit,
            'sold' => $sold,
            'sort_order' => (int) $item->sort_order,
        ];
    }
}
