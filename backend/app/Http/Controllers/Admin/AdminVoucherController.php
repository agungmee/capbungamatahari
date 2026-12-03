<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminVoucherController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $query = Voucher::orderByDesc('created_at');

        if ($request->filled('search')) {
            $query->where('code', 'ilike', '%'.$request->string('search').'%');
        }

        [$items, $paginator] = [null, $query->paginate(max(1, min($request->integer('per_page', 20), 100)))];

        return $this->paginated($paginator->items(), $paginator);
    }

    public function store(Request $request)
    {
        $voucher = Voucher::create($this->validateVoucher($request));

        return $this->ok($voucher)->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $voucher = Voucher::findOrFail($id);
        $voucher->update($this->validateVoucher($request));

        return $this->ok($voucher->fresh());
    }

    public function destroy(int $id)
    {
        Voucher::findOrFail($id)->delete();

        return $this->ok(['message' => 'Voucher dihapus.']);
    }

    /**
     * GET /admin/vouchers/{id}/usage → data: [{order_number, user_name, used_at, discount}]
     */
    public function usage(int $id)
    {
        $voucher = Voucher::findOrFail($id);

        $rows = VoucherUsage::with(['order:id,order_number', 'user:id,name'])
            ->where('voucher_id', $voucher->id)
            ->orderByDesc('used_at')
            ->get()
            ->map(fn (VoucherUsage $u) => [
                'order_number' => $u->order?->order_number,
                'user_name' => $u->user?->name ?? 'Tamu',
                'used_at' => $u->used_at?->toIso8601String(),
                'discount' => (int) $u->discount,
            ])
            ->values();

        return $this->ok($rows->all());
    }

    protected function validateVoucher(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:vouchers,code'],
            'type' => ['required', 'in:persen,nominal,gratis_ongkir'],
            'value' => ['required', 'integer', 'min:0', 'max:100'],
            'min_spend' => ['nullable', 'integer', 'min:0'],
            'max_discount' => ['nullable', 'integer', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_per_user' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
