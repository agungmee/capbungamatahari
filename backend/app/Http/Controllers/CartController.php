<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Cart;
use App\Models\CartItem;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CartController extends Controller
{
    use RespondsJson;

    public function __construct(private readonly CartService $carts) {}

    public function show(Request $request)
    {
        $cart = $this->carts->resolve($request, createIfMissing: (bool) $request->header('X-Cart-Token') || (bool) $request->user());

        if (! $cart) {
            return $this->ok($this->emptyCart());
        }

        return $this->ok($this->carts->toResource($cart));
    }

    public function addItem(Request $request)
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $cart = $this->carts->resolve($request);

        try {
            $this->carts->addItem($cart, (int) $data['variant_id'], (int) $data['quantity']);
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok($this->carts->toResource($cart->fresh()));
    }

    public function updateItem(Request $request, int $id)
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $cart = $this->carts->resolve($request);
        $item = CartItem::findOrFail($id);

        try {
            $this->carts->updateQuantity($cart, $item, (int) $data['quantity']);
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        return $this->ok($this->carts->toResource($cart->fresh()));
    }

    public function removeItem(Request $request, int $id)
    {
        $cart = $this->carts->resolve($request);
        $item = CartItem::findOrFail($id);

        $this->carts->removeItem($cart, $item);

        return $this->ok($this->carts->toResource($cart->fresh()));
    }

    /**
     * DELETE /cart/voucher — lepas voucher yang tersimpan di cart.
     */
    public function clearVoucher(Request $request)
    {
        $cart = $this->carts->resolve($request, createIfMissing: false);

        if ($cart) {
            $cart->update(['voucher_code' => null]);
        }

        return $this->ok($cart ? $this->carts->toResource($cart->fresh()) : $this->emptyCart());
    }

    /**
     * POST /cart/merge — gabungkan cart tamu (X-Cart-Token) ke cart user login.
     */
    public function merge(Request $request)
    {
        $user = $request->user();
        $userCart = Cart::firstWhere('user_id', $user->id) ?? Cart::create(['user_id' => $user->id]);

        $token = $request->header('X-Cart-Token');
        $guestCart = $token ? Cart::firstWhere('guest_token', $token) : null;

        if ($guestCart && $guestCart->id !== $userCart->id) {
            $userCart = $this->carts->merge($guestCart, $userCart);
        }

        return $this->ok($this->carts->toResource($userCart->fresh()));
    }

    protected function emptyCart(): array
    {
        return [
            'id' => 0,
            'items' => [],
            'item_count' => 0,
            'subtotal' => 0,
            'voucher' => null,
            'discount' => 0,
            'shipping_cost' => null,
            'total' => 0,
        ];
    }
}
