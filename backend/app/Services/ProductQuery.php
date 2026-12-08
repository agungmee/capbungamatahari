<?php

namespace App\Services;

use App\Http\Resources\ProductCardResource;
use App\Models\Product;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Query listing produk: filter kontrak + sort + pencarian nama produk.
 *
 * Pencarian spesifik ke NAMA produk: semua token kueri wajib muncul di
 * nama (AND), tidak mengambil kata dari deskripsi/material/tags.
 *
 * Filter kontrak:
 *   filter[age]=0-6|6-12|12-24|24-72|72-144 (bulan)
 *   filter[gender], filter[size], filter[color], filter[price_min],
 *   filter[price_max], filter[material], filter[in_stock]=1
 */
class ProductQuery
{
    protected Builder $query;

    protected string $searchTerm = '';

    public function __construct(protected Request $request)
    {
        $this->query = Product::query()->with(['category', 'variants', 'images']);
    }

    public static function forRequest(Request $request): self
    {
        return new self($request);
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function whereActive(): static
    {
        $this->query->where('status', Product::STATUS_AKTIF);

        return $this;
    }

    /**
     * @param  list<int>  $categoryIds
     */
    public function whereCategoryIn(array $categoryIds): static
    {
        $this->query->whereIn('category_id', $categoryIds);

        return $this;
    }

    /**
     * Full-text + trgm. Kata disusun OR agar recall tetap tinggi.
     */
    public function search(string $q): static
    {
        $this->searchTerm = trim($q);

        if ($this->searchTerm === '') {
            $this->query->whereRaw('1 = 0'); // pencarian kosong → hasil kosong

            return $this;
        }

        // Spesifik: hanya nama produk yang dicari; semua token kueri wajib
        // ada di nama (AND antar token) — bukan dari deskripsi/material/tags.
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($this->searchTerm), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($tokens === []) {
            $this->query->whereRaw('1 = 0'); // kueri tanpa kata (simbol saja) → hasil kosong

            return $this;
        }

        foreach ($tokens as $token) {
            $this->query->whereRaw('name ILIKE ?', ['%'.$token.'%']);
        }

        return $this;
    }

    public function applyFilters(): static
    {
        $r = $this->request;

        // Usia: rentang produk tumpang tindih dengan rentang filter
        $age = $r->query('filter') && isset($r->query('filter')['age'])
            ? (string) $r->query('filter')['age'] : null;
        if ($age && preg_match('/^(\d+)-(\d+)$/', $age, $m)) {
            $this->query
                ->where('age_min_months', '<=', (int) $m[2])
                ->where('age_max_months', '>=', (int) $m[1]);
        }

        $gender = $this->filter('gender');
        if ($gender && in_array($gender, ['laki-laki', 'perempuan', 'unisex'], true)) {
            // unisex selalu ikut tampil
            $this->query->whereIn('gender', array_unique([$gender, 'unisex']));
        }

        $size = $this->filter('size');
        if ($size !== null && $size !== '') {
            $this->query->whereHas('variants', fn ($q) => $q->where('size', $size));
        }

        $color = $this->filter('color');
        if ($color !== null && $color !== '') {
            // Terima nama bentuk (Bubuk/Utuh/Basah/Paket) maupun hex (#rrggbb).
            $this->query->whereHas('variants', function ($q) use ($color) {
                $q->whereRaw('LOWER(color) = ?', [mb_strtolower($color)])
                    ->orWhereRaw('LOWER(color_hex) = ?', [mb_strtolower($color)]);
            });
        }

        $priceMin = $r->query('filter[price_min]') ?? $this->filter('price_min');
        if (is_numeric($priceMin)) {
            $this->query->whereRaw(Product::EFFECTIVE_PRICE_SQL.' >= ?', [(int) $priceMin]);
        }
        $priceMax = $r->query('filter[price_max]') ?? $this->filter('price_max');
        if (is_numeric($priceMax)) {
            $this->query->whereRaw(Product::EFFECTIVE_PRICE_SQL.' <= ?', [(int) $priceMax]);
        }

        $material = $this->filter('material');
        if ($material !== null && $material !== '') {
            $this->query->where('material', 'ilike', '%'.$material.'%');
        }

        if ($this->filter('in_stock') === '1') {
            $this->query->whereRaw(Product::STOCK_SQL.' > 0');
        }

        return $this;
    }

    public function applySort(): static
    {
        $sort = (string) $this->request->query('sort', 'terbaru');
        $explicit = (bool) $this->request->query('sort');

        // Urutkan sesuai sort; ranking relevansi search jadi tiebreak pertama
        // bila sort tidak dispesifikkan (relevansi jadi urutan utama).
        if (! $explicit && $this->searchTerm !== '') {
            $this->applySearchRank();

            return $this;
        }

        match ($sort) {
            'harga_asc' => $this->query->orderByRaw(Product::EFFECTIVE_PRICE_SQL.' ASC'),
            'harga_desc' => $this->query->orderByRaw(Product::EFFECTIVE_PRICE_SQL.' DESC'),
            'terpopuler' => $this->query
                ->orderByRaw('(SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi
                    JOIN product_variants v ON v.id = oi.variant_id WHERE v.product_id = products.id) DESC')
                ->orderByDesc('review_count'),
            'diskon' => $this->query->orderByRaw(sprintf(
                'CASE WHEN %1$s > 0 THEN (%1$s - %2$s)::numeric / %1$s ELSE 0 END DESC',
                Product::BASE_PRICE_SQL,
                Product::EFFECTIVE_PRICE_SQL
            )),
            // Urutan manual dari admin (section Semua Produk beranda); produk
            // yang belum diurutkan menyusul, terbaru dulu.
            'beranda' => $this->query
                ->orderByRaw('products.home_position IS NULL, products.home_position ASC')
                ->orderByDesc('created_at')->orderByDesc('id'),
            default => $this->query->orderByDesc('created_at')->orderByDesc('id'),
        };

        // Tiebreak ranking relevansi utk pencarian dengan sort eksplisit
        if ($this->searchTerm !== '') {
            $this->applySearchRank();
        }

        return $this;
    }

    /**
     * Ranking relevansi pencarian: frasa kueri utuh di nama paling dulu,
     * lalu kemiripan trigram nama, lalu alfabet (urutan stabil).
     */
    private function applySearchRank(): void
    {
        $this->query
            ->orderByRaw('CASE WHEN name ILIKE ? THEN 0 ELSE 1 END', ['%'.$this->searchTerm.'%'])
            ->orderByRaw('similarity(name, ?) DESC', [$this->searchTerm])
            ->orderByRaw('lower(name) ASC');
    }

    /**
     * @return array{0: list<array>, 1: Paginator}
     */
    public function paginate(int $perPage = 20): array
    {
        $perPage = max(1, min($perPage, 100));
        $paginator = $this->query->paginate($perPage);

        return [ProductCardResource::collection($paginator->items()), $paginator];
    }

    protected function filter(string $key): ?string
    {
        $filters = $this->request->query('filter');
        if (is_array($filters) && isset($filters[$key])) {
            $value = $filters[$key];

            return is_string($value) ? $value : null;
        }

        // dukung format filter[age] sebagai top-level query param (sudah dinormalisasi PHP)
        $flat = $this->request->query('filter['.$key.']');

        return is_string($flat) ? $flat : null;
    }
}
