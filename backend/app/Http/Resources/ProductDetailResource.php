<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Services\FlashSale;
use Illuminate\Support\Facades\Storage;

/**
 * ProductDetail = ProductCard + galeri, deskripsi, varian, jadwal sale.
 */
class ProductDetailResource
{
    public static function make(Product $product): array
    {
        $product->loadMissing(['category', 'variants', 'images']);

        $card = ProductCardResource::make($product);

        $saleStarts = $product->variants->whereNotNull('sale_starts_at')->min('sale_starts_at');
        $saleEnds = $product->variants->whereNotNull('sale_ends_at')->max('sale_ends_at');

        // Galeri = gambar produk tanpa varian. Gambar yang menempel pada
        // varian tertentu dikirim lewat varian.image agar bisa berganti saat
        // pelanggan memilih warna/ukuran.
        $gallery = $product->images->whereNull('variant_id');
        $imageByVariant = $product->images
            ->whereNotNull('variant_id')
            ->groupBy('variant_id')
            ->map(fn ($imgs) => Storage::disk('public')->url($imgs->first()->path));

        // Harga flash per varian (null bila varian tidak ikut campaign aktif
        // atau kuota sudah habis) + info campaign utk badge & hitung mundur.
        $flashPrices = $product->variants
            ->mapWithKeys(fn ($v) => [$v->id => FlashSale::priceFor($v)])
            ->filter();
        $campaign = $flashPrices->isNotEmpty() ? FlashSale::activeCampaign() : null;

        return $card + [
            'images' => $gallery->map(fn ($img) => Storage::disk('public')->url($img->path))->values()->all(),
            'description' => $product->description,
            'material' => $product->material,
            'care_instructions' => $product->care_instructions,
            'gender' => $product->gender,
            'weight_gram' => (int) $product->weight_gram,
            'variants' => $product->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'color' => $v->color,
                'color_hex' => $v->color_hex,
                'size' => $v->size,
                'price' => (int) $v->price,
                'sale_price' => $v->sale_price !== null ? (int) $v->sale_price : null,
                'flash_price' => $flashPrices->get($v->id) !== null ? (int) $flashPrices->get($v->id) : null,
                'stock' => (int) $v->stock,
                'reserved_stock' => (int) $v->reserved_stock,
                // Berat per varian; null = pakai berat produk (lihat OrderService).
                'weight_gram' => $v->weight_gram !== null ? (int) $v->weight_gram : null,
                // Foto khusus varian ini (bila ada); null = tampilkan galeri produk.
                'image' => $imageByVariant->get($v->id),
                'available' => $v->availableStock() > 0,
            ])->values()->all(),
            'sale_starts_at' => $saleStarts?->toIso8601String(),
            'sale_ends_at' => $saleEnds?->toIso8601String(),
            // Campaign flash sale yang memuat varian produk ini (null = tak ikut).
            'flash_sale' => $campaign !== null ? [
                'name' => $campaign->name,
                'ends_at' => $campaign->ends_at?->toIso8601String(),
            ] : null,
        ];
    }
}
