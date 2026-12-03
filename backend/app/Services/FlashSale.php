<?php

namespace App\Services;

use App\Models\FlashSaleCampaign;
use App\Models\FlashSaleItem;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * Logika inti flash sale: campaign aktif, kuota terjual, dan harga flash
 * yang dipakai checkout. Data item di-cache singkat (60 detik) dan
 * terinvalidasi otomatis lewat versi CatalogCache saat admin mengubah campaign.
 */
class FlashSale
{
    /** Cache item campaign aktif: variant_id => ['item' => FlashSaleItem, 'sold' => int]. */
    protected const ITEMS_TTL = 60;

    /**
     * Campaign yang sedang berjalan (aktif + dalam periode) pertama; null bila tak ada.
     */
    public static function activeCampaign(): ?FlashSaleCampaign
    {
        return FlashSaleCampaign::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    /**
     * Item campaign aktif + jumlah terjual (kuota), keyed by variant_id.
     *
     * @return Collection<int, array{item: FlashSaleItem, sold: int}>
     */
    public static function activeItems(): Collection
    {
        $campaign = self::activeCampaign();
        if ($campaign === null) {
            return collect();
        }

        return CatalogCache::remember('flashsale.active-items', self::ITEMS_TTL, function () use ($campaign) {
            $items = $campaign->items()->with('variant')->orderBy('sort_order')->orderBy('id')->get();

            $sold = self::soldCounts($campaign, $items->pluck('variant_id')->all());

            return $items->mapWithKeys(fn (FlashSaleItem $item) => [
                $item->variant_id => [
                    'item' => $item,
                    'sold' => $sold[$item->variant_id] ?? 0,
                ],
            ]);
        });
    }

    /**
     * Harga flash untuk varian pada campaign aktif; null bila varian tidak
     * ikut flash sale atau kuota terjual sudah habis.
     */
    public static function priceFor(ProductVariant $variant): ?int
    {
        $entry = self::activeItems()->get($variant->id);
        if ($entry === null) {
            return null;
        }

        $item = $entry['item'];
        if ($item->stock_limit > 0 && $entry['sold'] >= $item->stock_limit) {
            return null; // kuota habis -> harga normal
        }

        return $item->flash_price;
    }

    /**
     * Jumlah terjual per varian sejak awal periode campaign (kuota flash sale).
     * Tanpa starts_at dianggap 0 (belum ada dasar hitung).
     *
     * @param  list<int>  $variantIds
     * @return array<int, int>
     */
    public static function soldCounts(FlashSaleCampaign $campaign, array $variantIds): array
    {
        if ($campaign->starts_at === null || $variantIds === []) {
            return [];
        }

        return OrderItem::query()
            ->whereIn('variant_id', $variantIds)
            ->where('created_at', '>=', $campaign->starts_at)
            ->groupBy('variant_id')
            ->selectRaw('variant_id, SUM(quantity) as total')
            ->pluck('total', 'variant_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
