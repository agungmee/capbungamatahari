<?php

namespace Database\Seeders;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Database\Seeder;

/**
 * Keranjang berisi item untuk tiap pelanggan (+1 keranjang tamu)
 * dan wishlist 2-3 produk per pelanggan, sesuai brief QA demo.
 */
class CartSeeder extends Seeder
{
    public function run(): void
    {
        $customers = User::where('role', User::ROLE_CUSTOMER)
            ->orderBy('id')
            ->get();

        $wishlistMap = [
            'siti.rahayu@example.com' => [
                'saos-tiram-premium-rasa-gurih-lezat-ala-chinese-food-60ml',
                'kecap-ikan-asli-rahasia-rasa-gurih-masakan-asia-60ml',
                'cuka-masak-asli-rasa-asam-segar-untuk-acar-masakan-orien',
            ],
            'dimas.pratama@example.com' => [
                'garlic-oil-minyak-bawang-putih-tambah-wangi-dan-gurih-ma',
                'minyak-wijen-asli-premium-aroma-harum-khas-masakan-asia-27',
                'paket-6-bumbu-masak-saos-dan-minyak-cap-bunga-matahari',
            ],
        ];

        $cartItems = [
            'siti.rahayu@example.com' => [
                'saos-raja-rasa-600ml-cap-bunga-matahari-12pcs',
                'cuka-vinegar-cap-bunga-matahari-135ml-siap-packing-12pcs',
            ],
            'dimas.pratama@example.com' => [
                'paket-6-bumbu-masak-saos-dan-minyak-cap-bunga-matahari',
            ],
        ];

        foreach ($customers as $customer) {
            foreach ($wishlistMap[$customer->email] ?? [] as $slug) {
                $product = Product::where('slug', $slug)->first();
                if ($product !== null) {
                    Wishlist::firstOrCreate(['user_id' => $customer->id, 'product_id' => $product->id]);
                }
            }

            $cart = Cart::firstOrCreate(
                ['user_id' => $customer->id, 'guest_token' => null],
                ['voucher_code' => null]
            );

            foreach ($cartItems[$customer->email] ?? [] as $slug) {
                $variant = ProductVariant::query()
                    ->whereHas('product', fn ($q) => $q->where('slug', $slug)->where('status', Product::STATUS_AKTIF))
                    ->where('stock', '>', 0)
                    ->orderBy('id')
                    ->first();

                if ($variant !== null) {
                    CartItem::firstOrCreate(
                        ['cart_id' => $cart->id, 'variant_id' => $variant->id],
                        ['quantity' => 1]
                    );
                }
            }
        }

        // keranjang tamu contoh (token UUID statis untuk demo QA)
        $guestCart = Cart::firstOrCreate(
            ['guest_token' => '3f6b4a2e-8f5d-4c3a-9b21-7d8e5f0a1c4b'],
            ['user_id' => null, 'voucher_code' => 'BARU15']
        );
        $guestVariant = ProductVariant::query()
            ->whereHas('product', fn ($q) => $q->where('slug', 'kecap-ikan-asli-cap-bunga-matahari-135ml-siap-packing-12pcs')->where('status', Product::STATUS_AKTIF))
            ->where('stock', '>', 0)
            ->orderBy('id')
            ->first();
        if ($guestVariant !== null) {
            CartItem::firstOrCreate(
                ['cart_id' => $guestCart->id, 'variant_id' => $guestVariant->id],
                ['quantity' => 2]
            );
        }
    }
}
