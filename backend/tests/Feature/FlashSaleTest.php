<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\FlashSaleCampaign;
use App\Models\FlashSaleItem;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\Setting;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| Flash sale: endpoint publik (campaign aktif + item), CRUD admin (campaign +
| item per campaign), dan harga flash yang dipakai checkout.
*/

function makeFlashCampaign(array $overrides = []): FlashSaleCampaign
{
    return FlashSaleCampaign::create(array_merge([
        'name' => 'Flash Sale Pekan Ini',
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
        'is_active' => true,
        'sort_order' => 0,
    ], $overrides));
}

function makeFlashItem(FlashSaleCampaign $campaign, ProductVariant $variant, array $overrides = []): FlashSaleItem
{
    return $campaign->items()->create(array_merge([
        'variant_id' => $variant->id,
        'flash_price' => 50000,
        'stock_limit' => 20,
        'sort_order' => 0,
    ], $overrides));
}

it('returns null data when there is no running campaign', function () {
    getJson('/api/v1/flash-sale')
        ->assertStatus(200)
        ->assertJsonPath('data', null);

    // campaign nonaktif juga tidak tampil
    makeFlashCampaign(['is_active' => false]);
    getJson('/api/v1/flash-sale')->assertJsonPath('data', null);

    // campaign berakhir juga tidak tampil
    makeFlashCampaign(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    getJson('/api/v1/flash-sale')->assertJsonPath('data', null);
});

it('returns the running campaign with items, discount, and sold counts', function () {
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['price' => 89000, 'stock' => 30]);

    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant, ['flash_price' => 50000, 'stock_limit' => 10]);

    // 3 pcs terjual sejak awal periode campaign
    OrderItem::create([
        'order_id' => \App\Models\Order::create([
            'order_number' => 'CBM-'.uniqid(),
            'user_id' => null,
            'status' => 'menunggu_pembayaran',
            'payment_method' => 'transfer_bca',
            'subtotal' => 150000,
            'shipping_cost' => 9000,
            'discount' => 0,
            'total' => 159000,
            'address_snapshot' => [],
        ])->id,
        'variant_id' => $variant->id,
        'product_name_snapshot' => $product->name,
        'sku' => $variant->sku,
        'color' => $variant->color,
        'size' => $variant->size,
        'unit_price' => 50000,
        'quantity' => 3,
        'subtotal' => 150000,
    ]);

    getJson('/api/v1/flash-sale')
        ->assertStatus(200)
        ->assertJsonPath('data.campaign.name', 'Flash Sale Pekan Ini')
        ->assertJsonPath('data.items.0.flash_price', 50000)
        ->assertJsonPath('data.items.0.original_price', 89000)
        ->assertJsonPath('data.items.0.discount_percent', 44)
        ->assertJsonPath('data.items.0.sold', 3)
        ->assertJsonPath('data.items.0.stock_limit', 10)
        ->assertJsonPath('data.items.0.product.slug', $product->slug)
        ->assertJsonPath('data.items.0.variant.id', $variant->id);
});

it('lets admin create, update, and delete a campaign with items', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['price' => 89000]);

    $created = postJson('/api/v1/admin/flash-sales', [
        'name' => 'Flash Sale 11.11',
        'starts_at' => now()->addDay()->toIso8601String(),
        'ends_at' => now()->addDays(2)->toIso8601String(),
        'is_active' => true,
    ])->assertStatus(201)
        ->assertJsonPath('data.name', 'Flash Sale 11.11')
        ->assertJsonPath('data.status', 'terjadwal');

    $id = $created->json('data.id');

    postJson("/api/v1/admin/flash-sales/{$id}/items", [
        'variant_id' => $variant->id,
        'flash_price' => 69000,
        'stock_limit' => 5,
    ])->assertStatus(201)
        ->assertJsonPath('data.flash_price', 69000)
        ->assertJsonPath('data.stock_limit', 5)
        ->assertJsonPath('data.product.id', $product->id);

    getJson("/api/v1/admin/flash-sales/{$id}")
        ->assertStatus(200)
        ->assertJsonPath('data.items_count', 1)
        ->assertJsonPath('data.items.0.variant.price', 89000);

    getJson('/api/v1/admin/flash-sales')
        ->assertStatus(200)
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.items_count', 1);

    $itemId = \App\Models\FlashSaleItem::where('campaign_id', $id)->value('id');

    putJson("/api/v1/admin/flash-sales/{$id}/items/{$itemId}", [
        'flash_price' => 59000,
    ])->assertStatus(200)
        ->assertJsonPath('data.flash_price', 59000);

    deleteJson("/api/v1/admin/flash-sales/{$id}/items/{$itemId}")->assertStatus(204);
    expect(FlashSaleItem::where('campaign_id', $id)->count())->toBe(0);

    putJson("/api/v1/admin/flash-sales/{$id}", ['name' => 'Flash Sale 12.12'])
        ->assertStatus(200)
        ->assertJsonPath('data.name', 'Flash Sale 12.12');

    deleteJson("/api/v1/admin/flash-sales/{$id}")->assertStatus(204);
    expect(FlashSaleCampaign::where('id', $id)->exists())->toBeFalse();
});

it('rejects a flash price that is not below the normal price', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $variant = makeVariant(makeProduct(makeCategory()), ['price' => 89000]);
    $campaign = makeFlashCampaign();

    postJson("/api/v1/admin/flash-sales/{$campaign->id}/items", [
        'variant_id' => $variant->id,
        'flash_price' => 90000,
        'stock_limit' => 5,
    ])->assertStatus(422)
        ->assertJsonPath('errors.flash_price.0', fn ($e) => str_contains($e, 'lebih kecil'));
});

it('rejects a duplicate variant in the same campaign', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $variant = makeVariant(makeProduct(makeCategory()), ['price' => 89000]);
    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant);

    postJson("/api/v1/admin/flash-sales/{$campaign->id}/items", [
        'variant_id' => $variant->id,
        'flash_price' => 50000,
        'stock_limit' => 5,
    ])->assertStatus(422)
        ->assertJsonPath('errors.variant_id.0', 'Varian ini sudah ada dalam campaign.');
});

it('round-trips campaign times as the same instant regardless of client timezone', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));

    // Admin UI mengirim UTC (Z); server menyimpan & mengembalikan instan yang sama.
    // DB menyimpan detik utuh — potong mikrodetik sebelum dibandingkan.
    $starts = now()->subHour()->setTimezone('UTC')->startOfSecond();
    $ends = now()->addHours(6)->setTimezone('UTC')->startOfSecond();

    $created = postJson('/api/v1/admin/flash-sales', [
        'name' => 'Zona Waktu',
        'starts_at' => $starts->toIso8601String(),
        'ends_at' => $ends->toIso8601String(),
    ])->assertStatus(201);

    $shown = getJson("/api/v1/admin/flash-sales/{$created->json('data.id')}")
        ->assertStatus(200);

    expect(\Illuminate\Support\Carbon::parse($shown->json('data.starts_at'))->equalTo($starts))->toBeTrue()
        ->and(\Illuminate\Support\Carbon::parse($shown->json('data.ends_at'))->equalTo($ends))->toBeTrue()
        ->and($shown->json('data.status'))->toBe('berlangsung');
});

it('lists active product variants for the item picker', function () {
    Sanctum::actingAs(makeAdmin('super_admin'));
    $product = makeProduct(makeCategory(), ['name' => 'Saos Raja Rasa 600ml']);
    $variant = makeVariant($product, ['price' => 45000]);

    getJson('/api/v1/admin/flash-sales/variants?search=raja')
        ->assertStatus(200)
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonPath('data.0.product_name', 'Saos Raja Rasa 600ml')
        ->assertJsonPath('data.0.price', 45000);
});

it('forbids gudang from managing flash sales', function () {
    Sanctum::actingAs(makeAdmin('gudang'));

    postJson('/api/v1/admin/flash-sales', ['name' => 'X'])->assertStatus(403);
    deleteJson('/api/v1/admin/flash-sales/1')->assertStatus(403);
});

it('shows the flash price on the product detail page', function () {
    $variant = makeVariant(makeProduct(makeCategory()), ['price' => 89000, 'stock' => 10]);
    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant, ['flash_price' => 50000, 'stock_limit' => 5]);

    $detail = getJson('/api/v1/products/'.$variant->product->slug)
        ->assertStatus(200);

    // Harga utama kartu terlipat: sale_price = harga flash, diskon ikut.
    $detail->assertJsonPath('data.sale_price', 50000)
        ->assertJsonPath('data.discount_percent', 44)
        // Varian membawa flash_price + info campaign utk badge & hitung mundur.
        ->assertJsonPath('data.variants.0.flash_price', 50000)
        ->assertJsonPath('data.flash_sale.name', 'Flash Sale Pekan Ini')
        ->assertJsonPath('data.flash_sale.ends_at', $campaign->fresh()->ends_at->toIso8601String());
});

it('applies the flash price to the cart', function () {
    $variant = makeVariant(makeProduct(makeCategory()), ['price' => 89000, 'stock' => 10]);
    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant, ['flash_price' => 50000, 'stock_limit' => 5]);

    $cart = Cart::create(['guest_token' => '99999999-8888-7777-6666-555555555555']);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 2]);

    getJson('/api/v1/cart', ['X-Cart-Token' => '99999999-8888-7777-6666-555555555555'])
        ->assertStatus(200)
        ->assertJsonPath('data.items.0.unit_price', 50000)
        ->assertJsonPath('data.items.0.subtotal', 100000);
});

it('applies the flash price at checkout while the quota lasts', function () {
    Setting::put('bank_accounts', [
        ['bank' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'Cap Bunga Matahari'],
    ]);

    $variant = makeVariant(makeProduct(makeCategory()), ['stock' => 10, 'price' => 89000]);
    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant, ['flash_price' => 50000, 'stock_limit' => 5]);

    $cart = Cart::create(['guest_token' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']);
    CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 2]);

    // ongkir: 0.24kg -> 1kg
    \App\Models\ShippingRate::create([
        'courier' => 'JNE', 'service' => 'REG',
        'base_cost' => 9000, 'cost_per_kg' => 4000, 'etd_days' => 3, 'is_active' => true,
    ]);

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']);

    $response->assertStatus(200)
        ->assertJsonPath('data.order.items.0.unit_price', 50000)
        ->assertJsonPath('data.order.subtotal', 100000)
        ->assertJsonPath('data.order.total', 113000);
});

it('falls back to the normal price once the flash quota is sold out', function () {
    $variant = makeVariant(makeProduct(makeCategory()), ['stock' => 10, 'price' => 89000]);
    $campaign = makeFlashCampaign();
    makeFlashItem($campaign, $variant, ['flash_price' => 50000, 'stock_limit' => 2]);

    // kuota 2 pcs sudah terjual semua
    $order = \App\Models\Order::create([
        'order_number' => 'CBM-'.uniqid(),
        'user_id' => null,
        'status' => 'menunggu_pembayaran',
        'payment_method' => 'transfer_bca',
        'subtotal' => 100000,
        'shipping_cost' => 9000,
        'discount' => 0,
        'total' => 109000,
        'address_snapshot' => [],
    ]);
    OrderItem::create([
        'order_id' => $order->id,
        'variant_id' => $variant->id,
        'product_name_snapshot' => 'X',
        'sku' => $variant->sku,
        'color' => $variant->color,
        'size' => $variant->size,
        'unit_price' => 50000,
        'quantity' => 2,
        'subtotal' => 100000,
    ]);

    \Illuminate\Support\Facades\Cache::forget(\App\Services\CatalogCache::VERSION_KEY);

    expect(\App\Services\FlashSale::priceFor($variant))->toBeNull();
});
