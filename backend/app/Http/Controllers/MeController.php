<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\Address;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    use RespondsJson;

    public function show(Request $request)
    {
        return $this->ok(AuthController::userResource($request->user()));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($request->user()->id)],
            'phone' => ['sometimes', 'nullable', 'regex:/^(08|\+628)[0-9]{7,12}$/', Rule::unique('users', 'phone')->ignore($request->user()->id)],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        if (isset($data['phone']) && $data['phone']) {
            $data['phone'] = AuthController::normalizePhone($data['phone']);
        }

        $request->user()->update($data);

        return $this->ok(AuthController::userResource($request->user()->fresh()));
    }

    /*
    |------------------------------------------------------------------------
    | Alamat
    |------------------------------------------------------------------------
    */

    public function addresses(Request $request)
    {
        $addresses = $request->user()->addresses()->orderByDesc('is_default')->orderByDesc('updated_at')->get()
            ->map(fn (Address $a) => self::addressResource($a))
            ->values();

        return $this->ok($addresses->all());
    }

    public function storeAddress(Request $request)
    {
        $data = self::addressRules($request);

        $user = $request->user();

        $isDefault = $request->boolean('is_default') || $user->addresses()->count() === 0;

        if ($isDefault) {
            $user->addresses()->update(['is_default' => false]);
        }

        $address = $user->addresses()->create($data + ['is_default' => $isDefault]);

        return $this->ok(self::addressResource($address));
    }

    public function updateAddress(Request $request, int $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $data = self::addressRules($request, $address);

        if ($request->boolean('is_default')) {
            $request->user()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            $data['is_default'] = true;
        }

        $address->update($data);

        return $this->ok(self::addressResource($address->fresh()));
    }

    public function destroyAddress(Request $request, int $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $wasDefault = $address->is_default;
        $address->delete();

        if ($wasDefault) {
            $next = $request->user()->addresses()->orderBy('id')->first();
            $next?->update(['is_default' => true]);
        }

        return $this->ok(['message' => 'Alamat dihapus.']);
    }

    /*
    |------------------------------------------------------------------------
    | Pesanan
    |------------------------------------------------------------------------
    */

    public function orders(Request $request)
    {
        $query = $request->user()->orders()->with(['items', 'shipment', 'payment'])->latest('created_at');

        if ($request->filled('status')) {
            // Mendukung beberapa status dipisah koma (mis. tab "Dibatalkan"
            // mencakup kedaluwarsa) — satu nilai tetap perilaku lama.
            $statuses = array_values(array_filter(array_map('trim', explode(',', (string) $request->string('status')))));
            if ($statuses !== []) {
                $query->whereIn('status', $statuses);
            }
        }

        $orders = $query->get();

        // Ringkas: tanpa timeline (kontrak)
        return $this->ok(OrderResource::collection($orders, false));
    }

    public function orderDetail(Request $request, string $orderNumber)
    {
        $order = $request->user()
            ->orders()
            ->with(['items', 'shipment', 'payment', 'statusLogs'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return $this->ok(OrderResource::make($order, true));
    }

    public function tracking(Request $request, string $orderNumber)
    {
        $order = $request->user()
            ->orders()
            ->with(['shipment', 'statusLogs'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $shipment = $order->shipment;

        return $this->ok([
            'shipment' => $shipment ? [
                'courier' => $shipment->courier,
                'service' => $shipment->service,
                'tracking_number' => $shipment->tracking_number,
                'status' => $shipment->status,
                'shipped_at' => $shipment->shipped_at?->toIso8601String(),
            ] : null,
            'timeline' => $order->statusLogs->map(fn ($l) => [
                'from_status' => $l->from_status,
                'to_status' => $l->to_status,
                'note' => $l->note,
                'created_at' => $l->created_at->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public static function addressResource(Address $a): array
    {
        return [
            'id' => $a->id,
            'label' => $a->label,
            'recipient' => $a->recipient,
            'phone' => $a->phone,
            'province' => $a->province,
            'city' => $a->city,
            'district' => $a->district,
            'postal_code' => $a->postal_code,
            'detail' => $a->detail,
            'is_default' => (bool) $a->is_default,
        ];
    }

    protected static function addressRules(Request $request, ?Address $ignore = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'recipient' => ['required', 'string', 'max:100'],
            'phone' => [
                'required', 'string', 'regex:/^(08|\+628)[0-9]{7,12}$/',
            ],
            'province' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'regex:/^[0-9]{5}$/'],
            'detail' => ['required', 'string', 'min:10', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
        ], [
            'phone.regex' => 'Nomor telepon harus diawali 08 atau +62.',
            'postal_code.regex' => 'Kode pos harus 5 digit.',
            'detail.min' => 'Detail alamat minimal 10 karakter.',
        ], [
            'phone' => 'telepon',
            'postal_code' => 'kode pos',
            'detail' => 'detail alamat',
        ]);
    }
}
