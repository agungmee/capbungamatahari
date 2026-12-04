<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\Product;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\Shipping\ShippingService;
use App\Services\VoucherService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    use RespondsJson;

    public function __construct(
        private readonly CartService $carts,
        private readonly ShippingService $shipping,
        private readonly VoucherService $vouchers,
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
    ) {}

    /**
     * POST /checkout — tamu (X-Cart-Token) atau login (Bearer).
     * Order menunggu_pembayaran + reserve stok 60 menit.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'address' => ['required_without:address_id', 'array'],
            'address_id' => ['nullable', 'integer', 'exists:addresses,id'],
            'address.label' => ['required_with:address', 'string', 'max:50'],
            'address.recipient' => ['required_with:address', 'string', 'max:100'],
            'address.phone' => ['required_with:address', 'regex:/^(08|\+628)[0-9]{7,12}$/'],
            'address.province' => ['required_with:address', 'string', 'max:100'],
            'address.city' => ['required_with:address', 'string', 'max:100'],
            'address.district' => ['required_with:address', 'string', 'max:100'],
            'address.postal_code' => ['required_with:address', 'regex:/^[0-9]{5}$/'],
            'address.detail' => ['required_with:address', 'string', 'min:10', 'max:500'],
            'courier' => ['required', 'string', 'max:50'],
            'service' => ['required', 'string', 'max:50'],
            'shipping_cost' => ['required', 'integer', 'min:0'],
            'voucher_code' => ['nullable', 'string', 'max:50'],
            // Metode aktif: transfer BCA & QRIS (manual, diverifikasi admin);
            // Mayar hanya bila kunci API-nya terisi.
            'payment_method' => [
                'required',
                \Illuminate\Validation\Rule::in(array_merge(
                    \App\Services\ManualPayment::METHODS,
                    config('cbm.mayar.api_key') ? ['mayar'] : [],
                )),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
            // Item keranjang yang ikut dibayar (kosong/absen = semua item).
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['integer'],
        ], [
            'address.phone.regex' => 'Nomor telepon harus diawali 08 atau +62.',
            'address.postal_code.regex' => 'Kode pos harus 5 digit.',
            'address.detail.min' => 'Detail alamat minimal 10 karakter.',
        ], [
            'address' => 'alamat',
            'address.phone' => 'telepon',
            'address.postal_code' => 'kode pos',
            'address.detail' => 'detail alamat',
        ]);

        $user = $request->user();
        $cart = $this->carts->resolve($request);

        if (! $cart || $cart->items->isEmpty()) {
            return $this->fieldErrors(['cart' => ['Keranjang kosong.']]);
        }

        // Alamat: pakai tersimpan atau snapshot baru
        $address = $this->resolveAddress($request, $data);

        if ($address === null) {
            return $this->fieldErrors(['address' => ['Alamat tidak ditemukan.']]);
        }

        // Susun line items + hitung total berat (hanya item terpilih bila
        // item_ids dikirim — sisanya tetap di keranjang).
        $selectedIds = array_values(array_unique(array_map('intval', $data['item_ids'] ?? [])));
        $cartItems = $cart->items;

        if ($selectedIds !== []) {
            $cartItems = $cart->items->whereIn('id', $selectedIds);

            if ($cartItems->isEmpty() || $cartItems->count() !== count($selectedIds)) {
                return $this->fieldErrors(['item_ids' => ['Sebagian item terpilih tidak ada di keranjang.']]);
            }
        }

        $lineItems = [];
        $totalWeight = 0;

        foreach ($cartItems as $item) {
            $variant = $item->variant;
            $product = $variant->product;

            if ($variant->availableStock() < $item->quantity) {
                return $this->fail(
                    'Stok "'.$product->name.'" ('.$variant->size.' '.$variant->color.') tinggal '
                    .$variant->availableStock().' pcs. Kurangi jumlah atau hapus item.',
                    409
                );
            }

            // Harga flash sale (campaign aktif) diprioritaskan di atas sale biasa.
            $unit = \App\Services\FlashSale::priceFor($variant) ?? $variant->effectivePrice();
            // Berat ongkir per varian (data marketplace); fallback ke berat produk.
            $weight = $variant->weight_gram ?? $product->weight_gram;
            // Snapshot gambar memakai galeri produk, bukan foto varian.
            $coverPath = $product->images->whereNull('variant_id')->first()?->path
                ?? $product->images->first()?->path;
            $lineItems[] = [
                'variant_id' => $variant->id,
                'quantity' => $item->quantity,
                'unit_price' => $unit,
                'product_name' => $product->name,
                'image' => $coverPath
                    ? \Illuminate\Support\Facades\Storage::disk('public')->url($coverPath)
                    : null,
                'sku' => $variant->sku,
                'color' => $variant->color,
                'size' => $variant->size,
                'subtotal' => $unit * $item->quantity,
                'weight_gram' => $weight,
            ];
            $totalWeight += $weight * $item->quantity;
        }

        $subtotal = array_sum(array_column($lineItems, 'subtotal'));

        // Validasi ongkir vs driver (kontrak: shipping_cost wajib cocok)
        $matched = $this->shipping->match($address, $totalWeight, $data['courier'], $data['service'], (int) $data['shipping_cost']);

        if (! $matched) {
            return $this->fieldErrors(['shipping_cost' => [
                'Biaya pengiriman tidak sesuai dengan tarif yang berlaku. Muat ulang pilihan ekspedisi.',
            ]]);
        }

        // Validasi voucher server-side (kontrak: 422 bila tidak valid/habis)
        $discount = 0;
        $voucherCode = null;

        if (! empty($data['voucher_code'])) {
            $result = $this->vouchers->evaluate($data['voucher_code'], $subtotal, $user?->id);

            if (! $result) {
                $reason = $this->vouchers->rejectionReason($data['voucher_code'], $subtotal)
                    ?? 'Voucher tidak valid.';

                return $this->fieldErrors(['voucher_code' => [$reason]]);
            }

            $voucherCode = $result['code'];
            $discount = $result['discount'];

            if ($result['type'] === 'gratis_ongkir') {
                $discount = (int) $matched['cost'];
            }
        }

        try {
            $order = $this->orders->createFromCart(
                userId: $user?->id,
                guestToken: $user ? null : $request->header('X-Cart-Token'),
                address: $address,
                shipping: $matched,
                paymentMethod: $data['payment_method'],
                lineItems: $lineItems,
                voucherCode: $voucherCode,
                notes: $data['notes'] ?? null,
                subtotal: $subtotal,
                discount: $discount,
            );
        } catch (\DomainException $e) {
            return $this->fail($e->getMessage(), 409);
        }

        // Hanya item yang dibeli yang dihapus; sisa keranjang dibiarkan utuh.
        if ($selectedIds === []) {
            $cart->items()->delete();
        } else {
            $cart->items()->whereIn('id', $selectedIds)->delete();
        }
        $cart->update(['voucher_code' => null]);

        // Mayar: payment link dibuat sekali di sini — id link disimpan untuk
        // pencocokan webhook, URL checkout tampil di halaman pembayaran.
        // Gagal bikin link tidak membatalkan order (instruksi manual tetap ada).
        if ($data['payment_method'] === 'mayar') {
            $this->payments->provisionMayar($order);
            // Relasi payment sudah terbaca sebelum provisioning — buang cache
            // agar respons checkout langsung memuat checkout_url Mayar.
            $order->unsetRelation('payment');
        }

        return $this->ok(['order' => OrderResource::make($order, true)]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveAddress(Request $request, array $data): ?array
    {
        if (! empty($data['address_id'])) {
            $stored = $request->user()
                ?->addresses()
                ->find($data['address_id']);

            if (! $stored) {
                return null;
            }

            return [
                'label' => $stored->label,
                'recipient' => $stored->recipient,
                'phone' => $stored->phone,
                'province' => $stored->province,
                'city' => $stored->city,
                'district' => $stored->district,
                'postal_code' => $stored->postal_code,
                'detail' => $stored->detail,
            ];
        }

        return $data['address'] ?? null;
    }
}
