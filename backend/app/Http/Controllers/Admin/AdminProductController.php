<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\ProductCardResource;
use App\Http\Resources\ProductDetailResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\CatalogCache;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminProductController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $query = Product::with(['category', 'variants', 'images']);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(fn ($q) => $q->where('name', 'ilike', $term)->orWhere('slug', 'ilike', $term));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }
        if ($request->query('low_stock') === '1') {
            $query->whereHas('variants', fn ($q) => $q->whereRaw('stock - reserved_stock <= 5'));
        }

        $query->orderByDesc('updated_at');

        $paginator = $query->paginate(max(1, min($request->integer('per_page', 20), 100)));

        $data = collect($paginator->items())->map(fn (Product $p) => $this->adminResource($p))->values()->all();

        return $this->paginated($data, $paginator);
    }

    /**
     * GET /admin/products/{key} — memakai edit_key (kunci acak), bukan id.
     */
    public function show(string $key)
    {
        $product = Product::with(['category', 'variants', 'images'])
            ->where('edit_key', $key)
            ->firstOrFail();

        return $this->ok($this->adminResource($product));
    }

    /**
     * POST /admin/products — payload ProductInput kontrak + meta SEO opsional.
     */
    public function store(Request $request)
    {
        $data = $this->validateProduct($request);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($this->toModelAttributes($data));
            $this->syncVariants($product, $data['variants']);

            return $product;
        });

        CatalogCache::flushCatalog();

        return $this->ok($this->adminResource($product->fresh(['category', 'variants', 'images'])))->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $product = Product::with(['category', 'variants', 'images'])->findOrFail($id);
        $data = $this->validateProduct($request, $product);

        DB::transaction(function () use ($product, $data) {
            $product->update($this->toModelAttributes($data));
            $this->syncVariants($product, $data['variants']);
        });

        CatalogCache::flushCatalog();

        return $this->ok($this->adminResource($product->fresh(['category', 'variants', 'images'])));
    }

    public function destroy(int $id)
    {
        $product = Product::findOrFail($id);
        $product->delete();

        CatalogCache::flushCatalog();

        return $this->ok(['message' => 'Produk dihapus.']);
    }

    public function duplicate(int $id)
    {
        $source = Product::with(['variants', 'images'])->findOrFail($id);

        $copy = DB::transaction(function () use ($source) {
            $attributes = $source->only([
                'category_id', 'description', 'material', 'care_instructions', 'gender',
                'age_min_months', 'age_max_months', 'tags', 'weight_gram', 'meta',
                'rating', 'review_count',
            ]);
            $attributes['name'] = $source->name.' (Salinan)';
            $attributes['slug'] = Str::slug($attributes['name']).'-'.Str::lower(Str::random(5));
            $attributes['status'] = Product::STATUS_DRAFT;

            $copy = Product::create($attributes);

            foreach ($source->variants as $variant) {
                $copy->variants()->create($variant->only(['color', 'color_hex', 'size', 'price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'weight_gram'])
                    + ['sku' => $variant->sku.'-COPY'.Str::upper(Str::random(3)), 'stock' => $variant->stock]);
            }

            foreach ($source->images as $image) {
                $copy->images()->create($image->only(['path', 'alt', 'sort_order']));
            }

            return $copy;
        });

        CatalogCache::flushCatalog();

        return $this->ok($this->adminResource($copy->fresh(['category', 'variants', 'images'])))->setStatusCode(201);
    }

    /**
     * POST /admin/products/{id}/images — multipart file + alt.
     */
    public function uploadImage(Request $request, int $id)
    {
        $product = Product::findOrFail($id);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,svg,gif'],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        $file = $request->file('file');
        $dir = 'products';
        $name = $product->slug.'-'.Str::lower(Str::random(8)).'.'.($file->extension() ?: 'png');
        $path = $file->storeAs($dir, $name, 'public');

        $image = ProductImage::create([
            'product_id' => $product->id,
            'path' => $path,
            'alt' => $data['alt'] ?? $product->name,
            'sort_order' => (int) $product->images()->max('sort_order') + 1,
        ]);

        CatalogCache::flushCatalog();

        return $this->ok([
            'id' => $image->id,
            'path' => $image->path,
            'url' => Storage::disk('public')->url($image->path),
            'sort_order' => $image->sort_order,
        ])->setStatusCode(201);
    }

    /**
     * GET /admin/products/export — CSV.
     */
    public function exportCsv()
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'name', 'slug', 'category', 'description', 'material', 'care_instructions',
            'gender', 'age_min_months', 'age_max_months', 'status', 'weight_gram',
            'tags', 'seo_title', 'seo_description', 'rating', 'review_count',
            'sku', 'color', 'color_hex', 'size', 'price', 'sale_price', 'stock',
        ], ',', '"', '\\');

        Product::with(['category', 'variants'])->orderBy('id')->each(function (Product $product) use ($handle) {
            $meta = $product->meta ?? [];

            foreach ($product->variants as $variant) {
                fputcsv($handle, [
                    $product->name,
                    $product->slug,
                    $product->category->slug,
                    $product->description,
                    $product->material,
                    $product->care_instructions,
                    $product->gender,
                    $product->age_min_months,
                    $product->age_max_months,
                    $product->status,
                    $product->weight_gram,
                    implode('|', $product->tags ?? []),
                    $meta['seo_title'] ?? '',
                    $meta['seo_description'] ?? '',
                    $product->rating,
                    $product->review_count,
                    $variant->sku,
                    $variant->color,
                    $variant->color_hex,
                    $variant->size,
                    $variant->price,
                    $variant->sale_price,
                    $variant->stock,
                ], ',', '"', '\\');
            }
        });

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products-'.now()->format('Ymd-His').'.csv"',
        ]);
    }

    /**
     * POST /admin/products/import — multipart CSV; laporan error per baris.
     */
    public function importCsv(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle, 0, ',', '"', '\\');

        if (! $header || ! in_array('name', $header, true)) {
            return $this->fieldErrors(['file' => ['CSV harus memiliki kolom header "name".']]);
        }

        $imported = 0;
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $line++;

            if (count($row) === 1 && trim((string) $row[0]) === '') {
                continue;
            }

            $record = array_combine($header, array_pad($row, count($header), ''));

            try {
                DB::transaction(function () use ($record) {
                    $this->importRow($record);
                });
                $imported++;
            } catch (\Throwable $e) {
                $errors[] = ['line' => $line, 'reason' => $e->getMessage()];
            }
        }

        fclose($handle);
        CatalogCache::flushCatalog();

        return $this->ok([
            'imported' => $imported,
            'errors' => $errors,
        ]);
    }

    protected function importRow(array $record): void
    {
        $name = trim((string) ($record['name'] ?? ''));

        if ($name === '') {
            throw new \RuntimeException('Nama produk wajib diisi.');
        }

        $categorySlug = trim((string) ($record['category'] ?? ''));
        $category = $categorySlug !== '' ? Category::where('slug', $categorySlug)->first() : null;

        if (! $category) {
            throw new \RuntimeException('Kategori "'.$categorySlug.'" tidak ditemukan.');
        }

        $sku = trim((string) ($record['sku'] ?? ''));
        if ($sku === '') {
            throw new \RuntimeException('SKU wajib diisi.');
        }
        if (! is_numeric($record['price'] ?? null)) {
            throw new \RuntimeException('Harga (price) harus angka.');
        }

        $slug = trim((string) ($record['slug'] ?? '')) ?: Str::slug($name);
        $product = Product::withTrashed()->where('slug', $slug)->first();

        if (! $product) {
            $product = new Product(['slug' => $slug]);
        }

        $product->forceFill([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'description' => (string) ($record['description'] ?? ''),
            'material' => (string) ($record['material'] ?? 'Katun'),
            'care_instructions' => (string) ($record['care_instructions'] ?? ''),
            'gender' => in_array($record['gender'] ?? '', ['laki-laki', 'perempuan', 'unisex'], true)
                ? $record['gender'] : 'unisex',
            'age_min_months' => (int) ($record['age_min_months'] ?? 0),
            'age_max_months' => (int) ($record['age_max_months'] ?? 144),
            'tags' => array_values(array_filter(array_map('trim', explode('|', (string) ($record['tags'] ?? ''))))),
            'status' => in_array($record['status'] ?? '', ['draft', 'aktif', 'arsip'], true)
                ? $record['status'] : 'aktif',
            'weight_gram' => (int) ($record['weight_gram'] ?? 200),
            'meta' => [
                'seo_title' => (string) ($record['seo_title'] ?? ''),
                'seo_description' => (string) ($record['seo_description'] ?? ''),
            ],
            'rating' => (float) ($record['rating'] ?? 0),
            'review_count' => (int) ($record['review_count'] ?? 0),
        ])->save();

        $existing = $product->variants()->where('sku', $sku)->first();

        $attributes = [
            'color' => (string) ($record['color'] ?? 'Default'),
            'color_hex' => (string) ($record['color_hex'] ?? '') ?: null,
            'size' => (string) ($record['size'] ?? 'M'),
            'price' => (int) $record['price'],
            'sale_price' => is_numeric($record['sale_price'] ?? null) ? (int) $record['sale_price'] : null,
            'stock' => (int) ($record['stock'] ?? 0),
        ];

        if ($existing) {
            $existing->update($attributes);
        } else {
            $product->variants()->create($attributes + ['sku' => $sku]);
        }
    }

    /**
     * ProductDetail + status/updated_at untuk tampilan admin
     * (status tidak ada di ProductCard kontrak publik).
     */
    protected function adminResource(Product $product): array
    {
        // Spread (bukan operator +): key 'images' harus menimpa resource
        // publik yang mengirimnya sebagai array string URL.
        return [
            ...ProductDetailResource::make($product),
            // Field yang dibutuhkan form edit tapi tidak ada di resource publik.
            // Tanpa ini kategori tampak kosong setelah refresh, dan menyimpan
            // ulang produk menghapus tag & SEO yang sudah ada.
            'category_id' => $product->category_id,
            'tags' => array_values($product->tags ?? []),
            'meta' => [
                'seo_title' => (string) ($product->meta['seo_title'] ?? ''),
                'seo_description' => (string) ($product->meta['seo_description'] ?? ''),
            ],
            'variants' => collect(ProductDetailResource::make($product)['variants'] ?? [])
                ->map(function (array $v) use ($product) {
                    $model = $product->variants->firstWhere('id', $v['id']);

                    return $v + [
                        'sale_starts_at' => $model?->sale_starts_at?->toIso8601String(),
                        'sale_ends_at' => $model?->sale_ends_at?->toIso8601String(),
                    ];
                })->all(),
            'status' => $product->status,
            'updated_at' => $product->updated_at?->toIso8601String(),
            // Kunci acak untuk URL edit — id internal tidak dikirim ke UI list.
            'edit_key' => $product->edit_key,
            // Admin membutuhkan object (id utk ubah alt/hapus, url utk preview).
            'images' => $product->images
                ->sortBy('sort_order')
                ->values()
                ->map(fn (ProductImage $img) => [
                    'id' => $img->id,
                    'path' => $img->path,
                    'url' => Storage::disk('public')->url($img->path),
                    'sort_order' => $img->sort_order,
                    'alt' => $img->alt,
                ])->all(),
        ];
    }

    protected function validateProduct(Request $request, ?Product $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'description' => ['required', 'string', 'max:5000'],
            'material' => ['required', 'string', 'max:100'],
            'care_instructions' => ['required', 'string', 'max:1000'],
            'gender' => ['required', 'in:laki-laki,perempuan,unisex'],
            'age_min_months' => ['required', 'integer', 'min:0', 'max:144'],
            'age_max_months' => ['required', 'integer', 'min:0', 'max:144'],
            'tags' => ['array'],
            'tags.*' => ['string', 'max:50'],
            'status' => ['required', 'in:draft,aktif,arsip'],
            'weight_gram' => ['required', 'integer', 'min:0', 'max:20000'],
            'meta' => ['nullable', 'array'],
            'meta.seo_title' => ['nullable', 'string', 'max:200'],
            'meta.seo_description' => ['nullable', 'string', 'max:400'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.sku' => ['required', 'string', 'max:60'],
            'variants.*.color' => ['required', 'string', 'max:60'],
            'variants.*.color_hex' => ['nullable', 'string', 'max:20'],
            'variants.*.size' => ['required', 'string', 'max:30'],
            'variants.*.price' => ['required', 'integer', 'min:0'],
            'variants.*.sale_price' => ['nullable', 'integer', 'min:0'],
            'variants.*.sale_starts_at' => ['nullable', 'date'],
            'variants.*.sale_ends_at' => ['nullable', 'date'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
            'variants.*.weight_gram' => ['nullable', 'integer', 'min:0', 'max:20000'],
        ], [
            'age_max_months.gte' => 'Usia maksimal harus ≥ usia minimal.',
        ]);

        $skus = array_column($data['variants'], 'sku');
        if (count($skus) !== count(array_unique($skus))) {
            abort(response()->json([
                'data' => null, 'meta' => null,
                'errors' => ['variants' => ['SKU tidak boleh duplikat dalam satu produk.']],
            ], 422));
        }

        $duplicates = ProductVariant::whereIn('sku', $skus)
            ->when($ignore, fn ($q) => $q->where('product_id', '!=', $ignore->id))
            ->pluck('sku');

        if ($duplicates->isNotEmpty()) {
            abort(response()->json([
                'data' => null, 'meta' => null,
                'errors' => ['variants' => ['SKU sudah dipakai: '.implode(', ', $duplicates).'.']],
            ], 422));
        }

        if ($data['age_max_months'] < $data['age_min_months']) {
            abort(response()->json([
                'data' => null, 'meta' => null,
                'errors' => ['age_max_months' => ['Usia maksimal harus ≥ usia minimal.']],
            ], 422));
        }

        return $data;
    }

    protected function toModelAttributes(array $data): array
    {
        return [
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Str::slug($data['name']),
            'description' => $data['description'],
            'material' => $data['material'],
            'care_instructions' => $data['care_instructions'],
            'gender' => $data['gender'],
            'age_min_months' => $data['age_min_months'],
            'age_max_months' => $data['age_max_months'],
            'tags' => $data['tags'] ?? [],
            'status' => $data['status'],
            'weight_gram' => $data['weight_gram'],
            'meta' => $data['meta'] ?? null,
        ];
    }

    /**
     * Sinkron varian: update yang id-nya dikirim, buang yang hilang, tambah baru.
     */
    protected function syncVariants(Product $product, array $variants): void
    {
        $seen = [];

        foreach ($variants as $row) {
            $existing = $product->variants()->where('sku', $row['sku'])->first();

            $attributes = [
                'color' => $row['color'],
                'color_hex' => $row['color_hex'] ?? null,
                'size' => $row['size'],
                'price' => $row['price'],
                'sale_price' => $row['sale_price'] ?? null,
                'sale_starts_at' => $row['sale_starts_at'] ?? null,
                'sale_ends_at' => $row['sale_ends_at'] ?? null,
                'stock' => $row['stock'],
                // Berat per varian (kosong = ikut berat produk)
                'weight_gram' => $row['weight_gram'] ?? null,
            ];

            if ($existing) {
                $existing->update($attributes);
                $seen[] = $existing->id;
            } else {
                $seen[] = $product->variants()->create($attributes + ['sku' => $row['sku']])->id;
            }
        }

        // Varian yang tidak dikirim lagi dihapus (asal tidak dipakai order aktif)
        $product->variants()->whereNotIn('id', $seen)->delete();
    }
}
