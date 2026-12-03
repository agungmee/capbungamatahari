<?php

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Services\OrderService;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
| Transisi status pesanan: sah vs ditolak (kontrak).
| Skenario: menunggu_pembayaran → dibayar → diproses → dikirim → selesai;
|           dibatalkan/kedaluwarsa dari status yang sah; ditolak melompati status.
*/

beforeEach(function () {
    makeShippingRates();
    $category = makeCategory();
    $product = makeProduct($category);
    $variant = makeVariant($product, ['stock' => 5]);

    $this->cart = Cart::create(['guest_token' => (string) \Str::uuid()]);
    CartItem::create(['cart_id' => $this->cart->id, 'variant_id' => $variant->id, 'quantity' => 1]);

    $response = postJson('/api/v1/checkout', [
        'address' => validAddress(),
        'courier' => 'JNE',
        'service' => 'REG',
        'shipping_cost' => 13000,
        'payment_method' => 'transfer_bca',
    ], ['X-Cart-Token' => $this->cart->guest_token]);

    $response->assertStatus(200);
    $this->orderNumber = $response->json('data.order.order_number');
    $this->order = Order::where('order_number', $this->orderNumber)->firstOrFail();

    $this->admin = makeAdmin('admin');
    $this->actorId = $this->admin->id;
});

it('allows legal transitions and logs them', function () {
    $service = app(OrderService::class);
    $service->transition($this->order, 'dibayar', $this->actorId, 'Lunas');
    expect($this->order->fresh()->status)->toBe('dibayar');

    $service->transition($this->order->fresh(), 'diproses', $this->actorId, 'Diproses');
    $service->transition($this->order->fresh(), 'dikirim', $this->actorId, 'Dikirim');
    $service->transition($this->order->fresh(), 'selesai', $this->actorId, 'Selesai');

    $order = $this->order->fresh();
    expect($order->status)->toBe('selesai');

    // Setiap perpindahan tercatat di order_status_logs
    $logs = $order->statusLogs()->pluck('to_status')->all();
    expect($logs)->toBe([
        'menunggu_pembayaran', 'dibayar', 'diproses', 'dikirim', 'selesai',
    ]);

    // Log menyimpan actor
    expect($order->statusLogs()->whereNotNull('actor_id')->count())->toBe(4);
});

it('rejects illegal transitions', function () {
    $service = app(OrderService::class);

    // menunggu_pembayaran → dikirim tidak sah
    expect(fn () => $service->transition($this->order, 'dikirim', $this->actorId, null))
        ->toThrow(DomainException::class, 'Transisi status tidak sah');

    // lewati dibayar: menunggu_pembayaran → diproses juga tidak sah
    expect(fn () => $service->transition($this->order->fresh(), 'diproses', $this->actorId, null))
        ->toThrow(DomainException::class);

    // status terminal tidak bisa berubah
    $this->order->update(['status' => 'dibatalkan']);
    expect(fn () => $service->transition($this->order->fresh(), 'dibayar', $this->actorId, null))
        ->toThrow(DomainException::class);

    expect($this->order->fresh()->status)->toBe('dibatalkan');
});

it('applies stock rules on cancel and payment transitions', function () {
    $service = app(OrderService::class);
    $variant = \App\Models\ProductVariant::first();

    // Bayar → stok turun permanen, reserved dilepas
    $service->transition($this->order, 'dibayar', null, 'bayar');
    $variant->refresh();
    expect($variant->stock)->toBe(4)
        ->and($variant->reserved_stock)->toBe(0);

    // Dibatalkan setelah dibayar → stok dikembalikan
    $service->transition($this->order->fresh(), 'dibatalkan', $this->actorId, 'refund');
    $variant->refresh();
    expect($variant->stock)->toBe(5);

    // Ada stock_movement dengan alasan
    $movements = \App\Models\StockMovement::where('variant_id', $variant->id)->get();
    expect($movements->pluck('change')->all())->toBe([-1, 1])
        ->and($movements->pluck('reason')->implode(' '))->not->toBeEmpty();
});
