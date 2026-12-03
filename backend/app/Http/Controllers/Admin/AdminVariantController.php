<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\ProductVariant;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminVariantController extends Controller
{
    use RespondsJson;

    public function __construct(private readonly StockService $stock) {}

    /**
     * GET /admin/variants?search=&low_stock=1 — daftar varian utk halaman Stok.
     */
    public function index(Request $request)
    {
        $query = ProductVariant::query()->with('product:id,name,slug,edit_key');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('sku', 'ilike', $term)
                    ->orWhere('color', 'ilike', $term)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'ilike', $term));
            });
        }

        if ($request->query('low_stock') === '1') {
            $query->whereRaw('stock - reserved_stock <= 5');
        }

        $query->orderBy('id');

        $variants = $query->paginate(max(1, min($request->integer('per_page', 50), 100)))
            ->through(fn (ProductVariant $v) => [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'product_name' => $v->product->name,
                'product_edit_key' => $v->product->edit_key,
                'sku' => $v->sku,
                'color' => $v->color,
                'size' => $v->size,
                'stock' => (int) $v->stock,
                'reserved_stock' => (int) $v->reserved_stock,
                'price' => (int) $v->price,
                'sale_price' => $v->sale_price !== null ? (int) $v->sale_price : null,
            ]);

        return response()->json([
            'data' => $variants->items(),
            'meta' => [
                'current_page' => $variants->currentPage(),
                'last_page' => $variants->lastPage(),
                'per_page' => $variants->perPage(),
                'total' => $variants->total(),
            ],
            'errors' => null,
        ]);
    }

    /**
     * PATCH /admin/variants/{id}/stock — {change, reason} (alasan wajib).
     */
    public function updateStock(Request $request, int $id)
    {
        $data = $request->validate([
            'change' => ['required', 'integer', 'between:-10000,10000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [], ['reason' => 'alasan']);

        $variant = ProductVariant::findOrFail($id);

        $this->stock->adjust($variant, (int) $data['change'], $data['reason'], $request->user()->id);

        \App\Services\CatalogCache::flushCatalog();

        return $this->ok([
            'id' => $variant->id,
            'sku' => $variant->sku,
            'stock' => (int) $variant->refresh()->stock,
            'reserved_stock' => (int) $variant->reserved_stock,
        ]);
    }
}
