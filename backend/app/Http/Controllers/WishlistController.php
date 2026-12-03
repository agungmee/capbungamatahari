<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\ProductCardResource;
use App\Models\Product;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class WishlistController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        return $this->ok($this->resource($request));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        $exists = Wishlist::where('user_id', $request->user()->id)
            ->where('product_id', $data['product_id'])
            ->exists();

        if (! $exists) {
            Wishlist::create([
                'user_id' => $request->user()->id,
                'product_id' => $data['product_id'],
            ]);
        }

        return $this->ok($this->resource($request));
    }

    public function destroy(Request $request, int $productId)
    {
        Wishlist::where('user_id', $request->user()->id)
            ->where('product_id', $productId)
            ->delete();

        return $this->ok($this->resource($request));
    }

    /**
     * DELETE /me/wishlist dengan body {product_id} (dukungan alternatif).
     */
    public function destroyByBody(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
        ]);

        return $this->destroy($request, (int) $data['product_id']);
    }

    /**
     * Bentuk kontrak: data: WishlistItem[] = [{product: ProductCard}].
     */
    protected function resource(Request $request): array
    {
        return $request->user()
            ->wishlist()
            ->with(['product.category', 'product.variants', 'product.images'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Wishlist $w) => [
                'product' => ProductCardResource::make($w->product),
            ])
            ->values()
            ->all();
    }
}
