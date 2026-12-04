<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUsage;

use function Pest\Laravel\postJson;

/**
 * Fixture minimal untuk Feature tests (berjalan di DB test — lihat phpunit.xml).
 */
function makeCategory(array $overrides = []): Category
{
    static $i = 0;
    $i++;

    return Category::create(array_merge([
        'name' => 'Bumbu '.$i,
        'slug' => 'bumbu-'.$i.'-'.uniqid(),
        'icon' => 'ulekan',
        'color' => '#B8E0D2',
        'sort_order' => $i,
        'is_active' => true,
    ], $overrides));
}

function makeProduct(Category $category, array $overrides = []): Product
{
    $product = Product::create(array_merge([
        'category_id' => $category->id,
        'name' => 'Bumbu Dasar Merah Ulek Unik',
        'slug' => 'bumbu-dasar-merah-ulek-'.uniqid(),
        'description' => 'Bumbu dasar cabe merah diulek halus, wajib punya di dapur.',
        'material' => 'Cabai merah, bawang, garam',
        'care_instructions' => 'Simpan di wadah tertutup, jauhkan dari sinar matahari langsung.',
        'gender' => 'unisex',
        'age_min_months' => 0,
        'age_max_months' => 144,
        'tags' => ['bumbu dasar', 'cabe'],
        'status' => 'aktif',
        'weight_gram' => 120,
        'meta' => ['seo_title' => 'Bumbu Cap Bunga Matahari', 'seo_description' => 'Bumbu dasar cabe merah ulek'],
        'rating' => 4.6,
        'review_count' => 42,
    ], $overrides));

    ProductImage::create([
        'product_id' => $product->id,
        'path' => 'products/placeholder.svg',
        'alt' => $product->name,
        'sort_order' => 0,
    ]);

    return $product->fresh();
}

function makeVariant(Product $product, array $overrides = []): ProductVariant
{
    static $i = 0;
    $i++;

    return ProductVariant::create(array_merge([
        'product_id' => $product->id,
        'sku' => 'CBM-TEST-'.strtoupper(uniqid()).'-'.$i,
        'color' => 'Bubuk',
        'color_hex' => '#C0392B',
        'size' => '250 gr',
        'price' => 89000,
        'sale_price' => null,
        'stock' => 10,
        'reserved_stock' => 0,
    ], $overrides));
}

function makeShippingRates(): void
{
    ShippingRate::create([
        'courier' => 'JNE', 'service' => 'REG',
        'base_cost' => 9000, 'cost_per_kg' => 4000, 'etd_days' => 3, 'is_active' => true,
    ]);
}

function makeVoucher(array $overrides = []): Voucher
{
    static $i = 0;
    $i++;

    return Voucher::create(array_merge([
        'code' => 'HEMAT'.strtoupper(uniqid()).$i,
        'type' => 'persen',
        'value' => 10,
        'min_spend' => 10000,
        'max_discount' => 50000,
        'usage_limit' => null,
        'usage_per_user' => null,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonth(),
        'is_active' => true,
    ], $overrides));
}

function makeCustomer(array $overrides = []): User
{
    static $i = 0;
    $i++;

    return User::create(array_merge([
        'name' => 'Bunda Sari '.$i,
        'email' => 'bunda'.$i.'@example.com',
        'phone' => '0812345678'.$i,
        'password' => 'password',
        'role' => 'customer',
        'phone_verified_at' => now(),
    ], $overrides));
}

function makeAdmin(string $role = 'admin'): User
{
    static $i = 0;
    $i++;

    return User::create([
        'name' => 'Admin '.ucfirst($role),
        'email' => $role.'-'.uniqid().'@cbm.example',
        'phone' => '08999999'.$i,
        'password' => 'password',
        'role' => $role,
    ]);
}

function validAddress(array $overrides = []): array
{
    return array_merge([
        'label' => 'Rumah',
        'recipient' => 'Sari Rahayu',
        'phone' => '081234567890',
        'province' => 'Jawa Barat',
        'city' => 'Kota Depok',
        'district' => 'Sawangan',
        'postal_code' => '16511',
        'detail' => 'Jl. Melati No. 12, RT 03 RW 05 dekat masjid besar.',
    ], $overrides);
}
function makeUserOrder(string $status, ?\App\Models\User $user = null): Order
{
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 10]);

    // Checkout sebagai tamu (pola teruji), order lalu diatribusikan ke user.
    $token = (string) \Str::uuid();
    Cart::create(['guest_token' => $token]);
    CartItem::create([
        'cart_id' => \App\Models\Cart::where('guest_token', $token)->first()->id,
        'variant_id' => $variant->id,
        'quantity' => 1,
    ]);
    makeShippingRates();

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => $token]);
    $response->assertStatus(200);

    $order = Order::where('order_number', $response->json('data.order.order_number'))->firstOrFail();
    $user ??= \App\Models\User::factory()->create(['role' => 'customer']);
    Order::where('id', $order->id)->update(['status' => $status, 'user_id' => $user->id]);

    return $order->fresh();
}

/** Alamat gudang lengkap di Pengaturan > Alamat Toko (asal Biteship). */
function setStoreOrigin(array $overrides = []): void
{
    foreach (array_merge([
        'store_address' => 'Jl. Pemuda No. 10, RT 02/RW 03',
        'store_district' => 'Pulo Gadung',
        'store_city' => 'Jakarta Timur',
        'store_province' => 'DKI Jakarta',
        'store_postal_code' => '13260',
        'store_phone' => '081200001111',
    ], $overrides) as $key => $value) {
        \App\Models\Setting::put($key, $value);
    }
}

/**
 * Pasang tujuan pembayaran terkunci (config cbm.payment_lock) dengan file
 * QRIS sementara; kembalikan path file QRIS-nya.
 */
function lockPaymentTarget(string $accountNumber = '5485229598', string $accountName = 'Muhammad Ashar Kasbati'): string
{
    $path = tempnam(sys_get_temp_dir(), 'qris').'.png';
    file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

    config(['cbm.payment_lock' => [
        'bank' => 'BCA',
        'account_number' => $accountNumber,
        'account_name' => $accountName,
        'qris_path' => $path,
        'qris_sha256' => hash_file('sha256', $path),
        'qris_merchant_name' => 'CANDRA FOOD STORE - GROCERY',
    ]]);

    return $path;
}
