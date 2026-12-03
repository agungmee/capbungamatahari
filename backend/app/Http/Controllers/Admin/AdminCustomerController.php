<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Http\Resources\OrderResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminCustomerController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $query = User::where('role', 'customer')->orderBy('name');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(fn ($q) => $q->where('name', 'ilike', $term)
                ->orWhere('email', 'ilike', $term)
                ->orWhere('phone', 'ilike', $term));
        }

        $paginator = $query->paginate(max(1, min($request->integer('per_page', 20), 100)));

        $data = collect($paginator->items())->map(function (User $u) {
            $paidStatuses = ['dibayar', 'diproses', 'dikirim', 'selesai'];

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'total_spent' => (int) $u->orders()->whereIn('status', $paidStatuses)->sum('total'),
                'orders_count' => $u->orders()->count(),
                'last_order_at' => $u->orders()->max('created_at'),
            ];
        })->values()->all();

        return $this->paginated($data, $paginator);
    }

    public function show(int $id)
    {
        $user = User::where('role', 'customer')->findOrFail($id);

        $orders = $user->orders()->with(['items', 'shipment', 'payment', 'statusLogs'])
            ->latest('created_at')
            ->get();

        return $this->ok([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'created_at' => $user->created_at?->toIso8601String(),
            'total_spent' => (int) $orders->whereIn('status', ['dibayar', 'diproses', 'dikirim', 'selesai'])->sum('total'),
            'orders_count' => $orders->count(),
            'last_order_at' => $orders->max('created_at')?->toIso8601String(),
            'addresses' => $user->addresses()->get()->map(fn ($a) => \App\Http\Controllers\MeController::addressResource($a))->values()->all(),
            'orders' => OrderResource::collection($orders, false),
        ]);
    }
}
