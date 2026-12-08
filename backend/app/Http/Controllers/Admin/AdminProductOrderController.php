<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Urutan produk di section "Semua Produk" beranda storefront (sort=beranda).
 */
class AdminProductOrderController extends Controller
{
    use RespondsJson;

    /** Semua produk aktif sesuai urutan beranda saat ini. */
    public function index()
    {
        $products = Product::query()
            ->active()
            ->with('images')
            ->orderByRaw('home_position IS NULL, home_position ASC')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'slug', 'home_position', 'category_id', 'created_at']);

        return $this->ok($products->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'image' => ($img = $p->images->whereNull('variant_id')->first() ?? $p->images->first())
                ? Storage::disk('public')->url($img->path)
                : null,
            'home_position' => $p->home_position,
        ])->values());
    }

    /** Simpan urutan: `ids` berurutan dari atas; produk lain kembali tak berurutan. */
    public function update(Request $request)
    {
        $data = $request->validate([
            'ids' => ['present', 'array', 'max:5000'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        $ids = array_values(array_map('intval', $data['ids']));

        DB::transaction(function () use ($ids) {
            Product::query()->whereNotNull('home_position')->update(['home_position' => null]);

            foreach (array_chunk($ids, 500, true) as $chunk) {
                $cases = [];
                $bindings = [];
                foreach ($chunk as $index => $id) {
                    $cases[] = 'WHEN ?::bigint THEN ?::integer';
                    array_push($bindings, $id, $index + 1);
                }
                DB::update(
                    'UPDATE products SET home_position = CASE id '.implode(' ', $cases).' END WHERE id IN ('
                        .implode(',', array_fill(0, count($chunk), '?')).')',
                    [...$bindings, ...array_values($chunk)],
                );
            }
        });

        return $this->index();
    }
}
