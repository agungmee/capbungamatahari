<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\XlsxReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Impor katalog dari export marketplace (TikTok Shop Seller Center).
 *
 * Enam file XLSX saling melengkapi; kuncinya:
 *   - basic_info   : id produk, nama, deskripsi
 *   - media_info   : cover + galeri (image.1..8) + GAMBAR per opsi varian
 *   - sales_info   : per varian — id, nama kemasan, SKU, harga, stok
 *   - shipping_info: per varian — berat (gram), dimensi
 *   - dts_info     : per varian — kategori marketplace
 *
 * Kategori marketplace dipetakan ke 4 kategori toko (Saus & Dressing, Minyak,
 * Cuka, Bumbu Masak Instant); kategori lain (mis. barang kemasan) dilewati.
 * Bentuk (Cair/Kental/Basah) diturunkan dari kategori, kemasan diekstrak dari
 * nama varian ("135ML 144pcs" -> 135ML/144PCS), SKU asli kosong digenerate
 * dari nama varian dengan prefiks CBM-.
 *
 * Semua gambar di-download ke storage (bukan hotlink) agar katalog mandiri.
 */
class MarketplaceProductImporter
{
    /** Pemetaan kategori marketplace -> slug kategori Cap Bunga Matahari. */
    protected const CATEGORY_MAP = [
        '101587' => 'saus-dressing',     // Seasonings & Condiments / Sauce
        '100803' => 'minyak',            // Cooking Essentials / Oil
        '101589' => 'cuka',              // Seasonings & Condiments / Vinegar
        '100808' => 'bumbu-masak-instant', // Cooking Paste & Kit
        // 101335 Carton Boxes & 101334 Bubble Wraps sengaja TIDAK dimasukkan:
        // barang kemasan tidak muat di 4 kategori toko (produk dilewati).
    ];

    /** Kata kunci nama produk -> slug kategori (fallback bila kode tak dikenal). */
    protected const NAME_KEYWORDS = [
        'saus' => 'saus-dressing', 'saos' => 'saus-dressing', 'kecap' => 'saus-dressing',
        'mayones' => 'saus-dressing', 'dressing' => 'saus-dressing',
        'minyak' => 'minyak', 'oil' => 'minyak', 'wijen' => 'minyak', 'zaitun' => 'minyak',
        'cuka' => 'cuka', 'vinegar' => 'cuka',
        'bumbu' => 'bumbu-masak-instant', 'paste' => 'bumbu-masak-instant',
    ];

    /** Kata kunci komposisi yang biasa disebut di deskripsi marketplace. */
    protected const MATERIAL_KEYWORDS = [
        'bawang putih' => 'Bawang putih', 'bawang merah' => 'Bawang merah',
        'cabai' => 'Cabai', 'cabe' => 'Cabai', 'kecap' => 'Kedelai & gula',
        'tiram' => 'Tiram', 'udang' => 'Udang', 'tomat' => 'Tomat',
        'wijen' => 'Kacang wijen', 'kacang' => 'Kacang', 'cuka' => 'Cuka asam',
        'minyak' => 'Minyak nabati', 'gula' => 'Gula', 'garam' => 'Garam',
        'jahe' => 'Jahe', 'kunyit' => 'Kunyit', 'ketumbar' => 'Ketumbar',
    ];

    /** Bentuk jual per slug kategori (field color -> filter Bentuk). */
    protected const FORM_BY_SLUG = [
        'minyak' => ['Cair', '#E8C46A'],
        'cuka' => ['Cair', '#E8C46A'],
        'saus-dressing' => ['Kental', '#F0DFB8'],
        'bumbu-masak-instant' => ['Basah', '#D96A4F'],
    ];

    /** Teks penyimpanan (field care_instructions) per bentuk. */
    protected const CARE_BY_FORM = [
        'Cair' => 'Tutup rapat setelah dibuka, simpan di tempat kering jauh dari kompor. Ikuti tanggal kedaluwarsa pada label.',
        'Kental' => 'Tutup rapat setelah dibuka; untuk yang berbahan susu/telur simpan di kulkas. Gunakan sendok bersih.',
        'Basah' => 'Simpan di kulkas setelah kemasan dibuka dan habiskan dalam 14 hari. Ambil dengan sendok kering.',
        'Bubuk' => 'Simpan di tempat kering dan sejuk, tutup rapat dengan klip setelah dibuka.',
    ];

    /** URL gambar -> path relatif storage (hindari download ganda). */
    protected array $imageCache = [];

    /** @var array<string, int> variation_id -> berat (gram). */
    protected array $weightByVariation = [];

    /** @var array<string, true> SKU yang sudah terpakai (dedup lintas produk). */
    protected array $usedSku = [];

    /** @var array{produk:int, varian:int, gambar:int, gambar_varian:int, gagal_gambar:int, kategori_dilewati:int} */
    protected array $stats = [
        'produk' => 0, 'varian' => 0, 'gambar' => 0, 'gambar_varian' => 0,
        'gagal_gambar' => 0, 'kategori_dilewati' => 0,
    ];

    /**
     * Impor seluruh katalog dari direktori berisi file export.
     *
     * @return array<string, int>
     */
    public function import(string $dir): array
    {
        $products = $this->collect($dir);

        DB::transaction(function () use ($products) {
            $this->clearExisting();

            foreach ($products as $row) {
                $this->insertProduct($row);
            }
        });

        return $this->stats;
    }

    /** Baca & gabungkan keenam file menjadi struktur siap impor. */
    protected function collect(string $dir): array
    {
        $basic = $this->rows($dir, 'mass_update_basic_info');
        $media = $this->rows($dir, 'mass_update_media_info');
        $sales = $this->rows($dir, 'mass_update_sales_info');
        $ship = $this->rows($dir, 'mass_update_shipping_info');
        $dts = $this->rows($dir, 'mass_update_dts_info');

        if ($basic === [] || $sales === []) {
            throw new RuntimeException("File export tidak terbaca: pastikan 6 file XLSX ada di {$dir}");
        }

        $mediaById = [];
        foreach ($media as $r) {
            $mediaById[$r[0]] = $r;
        }

        $weightByVar = [];
        foreach ($ship as $r) {
            $weightByVar[(string) $r[3]] = (int) ($r[5] ?? 0);
        }
        $this->weightByVariation = $weightByVar;

        $catByVar = [];
        foreach ($dts as $r) {
            $catByVar[$r[3]] = (string) ($r[5] ?? '');
        }

        // Kelompokkan varian per produk, pertahankan urutan file.
        // Kolom sales: [2]=variation_id, [3]=nama varian, [5]=SKU (kosong di
        // export ini), [6]=harga, [8]=stok (bukan 11 — kolom 11 = tanggal
        // Maks. Pembelian, angkanya null dan membuat semua stok jadi 0).
        $variantsByProduct = [];
        foreach ($sales as $r) {
            $variantsByProduct[$r[0]][] = [
                'variation_id' => (string) $r[2],
                'name' => (string) ($r[3] ?? ''),
                'sku' => (string) ($r[5] ?? ''),
                'price' => (int) ($r[6] ?? 0),
                'stock' => (int) ($r[8] ?? 0),
            ];
        }

        $out = [];
        foreach ($basic as $r) {
            $pid = $r[0];
            $m = $mediaById[$pid] ?? [];
            $variants = $variantsByProduct[$pid] ?? [];

            if ($variants === []) {
                continue;
            }

            // Kategori: yang paling sering muncul di varian produk ini.
            $cats = array_count_values(array_map(
                fn ($v) => $catByVar[$v['variation_id']] ?? '',
                $variants,
            ));
            arsort($cats);
            $sourceCategory = (string) array_key_first($cats);

            $out[] = [
                'source_id' => (string) $pid,
                'name' => $this->cleanName((string) ($r[2] ?? '')),
                'description' => $this->cleanDescription((string) ($r[3] ?? '')),
                'source_category' => $sourceCategory,
                'cover' => is_string($m[4] ?? null) && str_starts_with($m[4], 'http') ? $m[4] : '',
                'gallery' => array_values(array_filter(array_slice($m, 5, 8) ?? [], fn ($u) => is_string($u) && str_starts_with($u, 'http'))),
                'option_attr' => (string) ($m[15] ?? ''),
                'option_images' => $this->optionImages($m),
                'variants' => $variants,
            ];
        }

        return $out;
    }

    /** Nilai opsi varian -> URL gambarnya (dari kolom media). */
    protected function optionImages(array $mediaRow): array
    {
        $map = [];
        for ($i = 0, $opt = 1; $opt <= 17; $opt++, $i += 2) {
            $nameIdx = 16 + $i;
            $imgIdx = 17 + $i;
            $name = $mediaRow[$nameIdx] ?? null;
            $img = $mediaRow[$imgIdx] ?? null;
            if ($name && is_string($img) && str_starts_with($img, 'http')) {
                $map[mb_strtolower(trim((string) $name))] = $img;
            }
        }

        return $map;
    }

    /** Baris data (buang header teknis/metadata baris awal; sisanya yang id-nya digit). */
    protected function rows(string $dir, string $prefix): array
    {
        $files = glob(rtrim($dir, '/').'/'.$prefix.'*.xlsx');
        if ($files === []) {
            return [];
        }

        $matrix = XlsxReader::read($files[0]);

        return array_values(array_filter(
            $matrix,
            fn (array $r) => isset($r[0]) && is_string($r[0]) && ctype_digit(trim($r[0])),
        ));
    }

    /**
     * Kosongkan katalog lama tanpa menyentuh riwayat pesanan.
     *
     * Memakai query mentah, bukan model: Product memakai SoftDeletes sehingga
     * Product::delete() hanya menulis deleted_at — baris varian/gambar lama
     * tetap tertinggal dan mengotori tabel. DELETE tingkat database juga
     * memicu cascadeOnDelete di level DB.
     */
    protected function clearExisting(): void
    {
        // cart_items & stock_movements memakai FK restrict ke varian -> dahulukan.
        DB::table('cart_items')->delete();
        DB::table('stock_movements')->delete();
        DB::table('wishlists')->delete();
        DB::table('product_images')->delete();
        DB::table('product_variants')->delete();
        DB::table('products')->delete(); // termasuk baris soft-deleted

        // Bersihkan berkas gambar lama agar tak menumpuk (nama file lama
        // deterministik per source id; sisa file yatim tidak terlacak).
        // Risiko: bila import gagal di tengah, berkas sudah terlanjur hilang —
        // perbaikannya cukup jalankan ulang perintah ini.
        Storage::disk('public')->deleteDirectory('products');
    }

    protected function insertProduct(array $row): void
    {
        $category = $this->resolveCategory($row);

        if ($category === null) {
            return; // kategori tak dikenal/dilewati — sudah dihitung di resolveCategory
        }

        $slugBase = Str::slug(mb_substr($row['name'], 0, 60));
        if ($slugBase === '') {
            $slugBase = 'produk-'.$row['source_id'];
        }
        $slug = $this->uniqueSlug($slugBase);

        [$form, $formHex] = self::FORM_BY_SLUG[$category->slug] ?? ['Kental', '#F0DFB8'];

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $row['name'],
            'slug' => $slug,
            'description' => $row['description'],
            'material' => $this->guessMaterial($row['description']),
            'care_instructions' => self::CARE_BY_FORM[$form],
            'gender' => 'unisex',
            'age_min_months' => 0,
            'age_max_months' => 144,
            'tags' => [],
            'status' => 'aktif',
            // Berat produk = berat varian pertama (default bila varian tak punya berat).
            'weight_gram' => $this->fallbackWeight($row['variants'][0]['variation_id'] ?? null),
            'meta' => ['source_id' => $row['source_id']],
            'rating' => 0,
            'review_count' => 0,
        ]);

        $this->stats['produk']++;

        // Galeri produk: cover dulu, lalu gambar lain.
        $sort = 0;
        if ($row['cover'] !== '') {
            $path = $this->download($row['cover'], $row['source_id'], 'cover');
            if ($path) {
                ProductImage::create([
                    'product_id' => $product->id, 'variant_id' => null,
                    'path' => $path, 'alt' => $product->name, 'sort_order' => $sort++,
                ]);
                $this->stats['gambar']++;
            }
        }

        foreach ($row['gallery'] as $i => $url) {
            $path = $this->download($url, $row['source_id'], 'gallery-'.($i + 1));
            if ($path) {
                ProductImage::create([
                    'product_id' => $product->id, 'variant_id' => null,
                    'path' => $path, 'alt' => $product->name.' '.($i + 2), 'sort_order' => $sort++,
                ]);
                $this->stats['gambar']++;
            }
        }

        foreach ($row['variants'] as $v) {
            $sku = $this->uniqueSku($v['sku'] !== '' ? $v['sku'] : 'CBM-'.strtoupper(
                preg_replace('/[^A-Za-z0-9]+/', '-', $v['name']) ?: (string) $v['variation_id'],
            ));

            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $sku,
                'color' => $form,
                'color_hex' => $formHex,
                'size' => $this->extractPack($v['name']),
                'price' => $v['price'],
                'sale_price' => null,
                'stock' => $v['stock'],
                'reserved_stock' => 0,
                'weight_gram' => $this->variantWeight($v['variation_id']),
            ]);
            $this->stats['varian']++;

            // Foto khusus varian: ambil URL opsi yang nilainya muncul di nama varian.
            $imgUrl = $this->matchOptionImage($v['name'], $row['option_images']);
            if ($imgUrl) {
                $path = $this->download($imgUrl, $row['source_id'], 'var-'.($variant->id));
                if ($path) {
                    ProductImage::create([
                        'product_id' => $product->id, 'variant_id' => $variant->id,
                        'path' => $path, 'alt' => $product->name.' '.$form.' '.$variant->size, 'sort_order' => 0,
                    ]);
                    $this->stats['gambar_varian']++;
                }
            }
        }
    }

    /**
     * Ekstrak label kemasan dari nama varian marketplace.
     * "135ML 144pcs" -> "135ML/144PCS", "Garlic Oil 60ML" -> "60ML",
     * tanpa pola ukuran -> nama varian apa adanya (jujur, itu identitas varian).
     */
    protected function extractPack(string $variationName): string
    {
        $name = trim($variationName);
        if ($name === '') {
            return 'Default';
        }

        $parts = [];
        if (preg_match_all('/\d+\s*(?:ml|pcs|gr|kg|liter|l)\b/iu', $name, $m)) {
            foreach ($m[0] as $found) {
                $token = strtoupper(preg_replace('/\s+/', '', $found));
                if (! in_array($token, $parts, true)) {
                    $parts[] = $token;
                }
            }
        }

        return $parts !== [] ? implode('/', $parts) : $name;
    }

    /** Cocokkan nama varian dengan opsi yang punya gambar. */
    protected function matchOptionImage(string $variationName, array $optionImages): ?string
    {
        if ($optionImages === [] || trim($variationName) === '') {
            return null;
        }

        foreach (explode(',', $variationName) as $part) {
            $key = mb_strtolower(trim($part));
            if ($key !== '' && isset($optionImages[$key])) {
                return $optionImages[$key];
            }
        }

        return null;
    }

    /** Download gambar sekali per URL; kembalikan path relatif storage. */
    protected function download(string $url, string $productId, string $label): ?string
    {
        if (isset($this->imageCache[$url])) {
            return $this->imageCache[$url];
        }

        $dir = 'products/'.$productId;

        try {
            $response = Http::withOptions(['timeout' => 30, 'connect_timeout' => 10])
                ->retry(3, 500, throw: false)
                ->get($url);

            if (! $response->ok() || $response->body() === '') {
                $this->stats['gagal_gambar']++;

                return null;
            }

            $ext = match ($response->header('Content-Type')) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
                default => 'jpg',
            };

            $filename = $label.'.'.$ext;
            Storage::disk('public')->put($dir.'/'.$filename, $response->body());

            $path = $dir.'/'.$filename;
            $this->imageCache[$url] = $path;

            return $path;
        } catch (\Throwable) {
            $this->stats['gagal_gambar']++;

            return null;
        }
    }

    protected function variantWeight(?string $variationId): ?int
    {
        // Berat marketplace sudah gram; nilai 0/absen -> null (fallback berat produk).
        $w = $this->weightByVariation[$variationId] ?? 0;

        return $w > 0 ? $w : null;
    }

    protected function fallbackWeight(?string $variationId): int
    {
        return $this->variantWeight($variationId) ?? 200;
    }

    /** @return Category|null null = produk dilewati (kategori tak dikenal/tak muat). */
    protected function resolveCategory(array $row): ?Category
    {
        $code = '';
        if (preg_match('/^(\d+)\s*-/', $row['source_category'], $m)) {
            $code = $m[1];
        }

        $slug = self::CATEGORY_MAP[$code] ?? null;

        if ($slug === null && $code !== '') {
            // Kategori di luar 4 kategori toko (mis. barang kemasan) -> lewati.
            $this->stats['kategori_dilewati']++;

            return null;
        }

        if ($slug === null) {
            $slug = $this->categoryFromName($row['name']);
            if ($slug === null) {
                $this->stats['kategori_dilewati']++;

                return null;
            }
        }

        $category = Category::where('slug', $slug)->first();

        if (! $category) {
            $this->stats['kategori_dilewati']++;
        }

        return $category;
    }

    protected function categoryFromName(string $name): ?string
    {
        $n = mb_strtolower($name);

        foreach (self::NAME_KEYWORDS as $keyword => $slug) {
            if (str_contains($n, $keyword)) {
                return $slug;
            }
        }

        return null;
    }

    protected function guessMaterial(string $description): string
    {
        $d = mb_strtolower($description);

        foreach (self::MATERIAL_KEYWORDS as $keyword => $label) {
            if (str_contains($d, $keyword)) {
                return $label;
            }
        }

        return 'Komposisi sesuai label kemasan';
    }

    protected function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $name) ?? '';
        $name = preg_replace('/\s+/u', ' ', $name) ?? '';

        return trim($name);
    }

    protected function cleanDescription(string $desc): string
    {
        $desc = str_replace(['**', '__', '~~'], '', $desc);
        $desc = preg_replace('/^#{1,6}\s*/mu', '', $desc) ?? $desc;
        $desc = preg_replace('/\n{3,}/u', "\n\n", $desc) ?? $desc;
        $desc = preg_replace('/[ \t]{2,}/u', ' ', $desc) ?? $desc;

        return trim($desc);
    }

    protected function uniqueSlug(string $base): string
    {
        $slug = $base;
        $i = 2;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * SKU asli sering dipakai ulang antar produk & antar varian -> tambalkan
     * nomor urut agar unik global (constraint product_variants_sku_unique).
     */
    protected function uniqueSku(string $base): string
    {
        $base = trim($base);
        if ($base === '') {
            $base = 'SKU';
        }

        $sku = $base;
        $i = 2;
        while (isset($this->usedSku[mb_strtoupper($sku)])) {
            $sku = $base.'-'.$i++;
        }

        $this->usedSku[mb_strtoupper($sku)] = true;

        return $sku;
    }
}
