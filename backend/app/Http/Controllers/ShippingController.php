<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Services\BiteshipWebhook;
use App\Services\Shipping\ShippingService;
use App\Services\VoucherService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ShippingController extends Controller
{
    use RespondsJson;

    public function __construct(
        private readonly ShippingService $shipping,
        private readonly VoucherService $vouchers,
        private readonly BiteshipWebhook $biteship,
    ) {}

    /**
     * POST /vouchers/validate {code, subtotal} → {code, type, value, discount}
     */
    public function validateVoucher(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'subtotal' => ['required', 'integer', 'min:0'],
        ]);

        $result = $this->vouchers->evaluate($data['code'], (int) $data['subtotal'], $request->user()?->id);

        if (! $result) {
            $reason = $this->vouchers->rejectionReason($data['code'], (int) $data['subtotal'])
                ?? 'Voucher tidak valid.';

            return $this->fieldErrors(['code' => [$reason]]);
        }

        // Simpan voucher ke cart agar tampil di GET /cart
        $cartToken = $request->header('X-Cart-Token');
        if ($request->user() || $cartToken) {
            $cart = app(\App\Services\CartService::class)->resolve($request);
            $cart?->update(['voucher_code' => $result['code']]);
        }

        return $this->ok([
            'code' => $result['code'],
            'type' => $result['type'],
            'value' => $result['value'],
            'discount' => $result['discount'],
        ]);
    }

    /**
     * POST /shipping/rates {address: {province, city}, total_weight_gram}
     */
    public function rates(Request $request)
    {
        $data = $request->validate([
            'address' => ['required', 'array'],
            'address.province' => ['required', 'string', 'max:100'],
            'address.city' => ['required', 'string', 'max:100'],
            // Opsional: dipakai driver Biteship utk pencarian area tujuan.
            'address.district' => ['nullable', 'string', 'max:100'],
            'address.postal_code' => ['nullable', 'string', 'max:10'],
            'total_weight_gram' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $rates = $this->shipping->rates($data['address'], (int) $data['total_weight_gram']);

        if ($rates === []) {
            return $this->fail('Pengiriman tidak tersedia untuk alamat ini. Coba ganti alamat.', 422, [
                'address' => ['Pengiriman tidak tersedia untuk alamat ini.'],
            ]);
        }

        return $this->ok($rates);
    }

    /**
     * POST /shipping/wilayah {level, id} — proxy dataset wilayah Indonesia
     * (provinsi/kabupaten/kecamatan/kelurahan) untuk dropdown cascading
     * form alamat. Sumber statis, di-cache6 jam.
     */
    public function wilayah(Request $request)
    {
        $data = $request->validate([
            'level' => ['required', \Illuminate\Validation\Rule::in(['provinces', 'regencies', 'districts', 'villages'])],
            'id' => ['nullable', 'string', 'max:20'],
        ]);

        $level = $data['level'];
        $id = (string) ($data['id'] ?? '');

        if ($level !== 'provinces' && $id === '') {
            return $this->fail('id wajib untuk level ini.', 422);
        }
        if (! preg_match('/^[0-9]+$/', $id) && $level !== 'provinces') {
            return $this->fail('id tidak valid.', 422);
        }

        $path = match ($level) {
            'provinces' => 'provinces.json',
            'regencies' => "regencies/{$id}.json",
            'districts' => "districts/{$id}.json",
            'villages' => "villages/{$id}.json",
        };

        $items = \Illuminate\Support\Facades\Cache::remember(
            'wilayah.'.$path,
            now()->addHours(6),
            function () use ($path) {
                $response = \Illuminate\Support\Facades\Http::timeout(12)
                    ->get('https://www.emsifa.com/api-wilayah-indonesia/api/'.$path);

                return $response->ok() ? ($response->json() ?? []) : [];
            }
        );

        if ($items === []) {
            return $this->fail('Data wilayah tidak tersedia.', 502);
        }

        return $this->ok(['items' => $items]);
    }

    /**
     * POST /shipping/kodepos {village, district, city} — kode pos spesifik
     * kelurahan (CariKodePos.ID, gratis tanpa auth). Satu kecamatan bisa
     * punya beberapa kode pos, jadi kodepos ikut berubah saat kelurahan
     * berganti. Gagal/tak ketemu -> null (kolom tetap bisa diisi manual).
     */
    public function kodepos(Request $request)
    {
        $data = $request->validate([
            'village' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
        ]);

        $key = 'kodepos.'.strtolower($data['district'].'|'.$data['city'].'|'.$data['village']);
        $code = \Illuminate\Support\Facades\Cache::remember($key, now()->addHours(6), function () use ($data) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(12)
                    ->get('https://carikodepos.id/api/postal-codes', [
                        // Cukup nama kelurahan — query multi-kata ("Bedahan
                        // Kota Depok") tidak menemukan apa pun; penyaringan
                        // kecamatan/kota dilakukan manual di bawah.
                        'search' => $data['village'],
                        'limit' => 20,
                    ]);

                if (! $response->ok()) {
                    return null;
                }

                $hit = collect($response->json('data.postalCodes') ?? [])->first(function (array $pc) use ($data) {
                    $village = strtolower((string) ($pc['village']['name'] ?? ''));
                    $district = strtolower((string) ($pc['district']['name'] ?? ''));

                    return $village === strtolower($data['village'])
                        && str_contains($district, strtolower($this->plainDistrict($data['district'])));
                });

                return $hit['code'] ?? null;
            } catch (\Throwable) {
                return null;
            }
        });

        return $this->ok(['postal_code' => $code]);
    }

    /** Nama kecamatan tanpa awalan 'Kec.' agar cocok dgn data kode pos. */
    private function plainDistrict(string $district): string
    {
        return preg_replace('/^(kec\.?\s*)/i', '', trim($district));
    }

    /**
     * POST /shipping/areas {keyword} — proxy Maps API Biteship (pencarian
     * wilayah utk form alamat checkout). Token tetap di server.
     */
    public function areas(Request $request)
    {
        $data = $request->validate([
            'keyword' => ['required', 'string', 'min:3', 'max:100'],
        ]);

        $token = (string) config('cbm.biteship.api_token');
        if ($token === '') {
            return $this->fail('BITE_API_TOKEN belum diisi di server.', 422);
        }

        $base = rtrim((string) config('cbm.biteship.base_url', 'https://api.biteship.com'), '/');

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($token)->timeout(12)
                ->get($base.'/v1/maps/areas', ['keyword' => $data['keyword']]);
        } catch (\Throwable $e) {
            return $this->fail('Gagal menghubungi layanan wilayah: '.$e->getMessage(), 502);
        }

        if (! $response->ok()) {
            return $this->fail('Layanan wilayah tidak tersedia (HTTP '.$response->status().').', 502);
        }

        $areas = collect($response->json('areas') ?? [])->map(function (array $a): array {
            $name = (string) ($a['name'] ?? '');

            return [
                'id' => $a['id'] ?? null,
                'name' => $name,
                'province' => $a['administrative_division_level_1_name'] ?? '',
                'city' => $a['administrative_division_level_2_name'] ?? '',
                'district' => $a['administrative_division_level_3_name'] ?? '',
                // Kodepos ada di nama area ("Sawangan, Depok, Jawa Barat. 16511")
                'postal_code' => preg_match('/\.\s*(\d{5})$/', $name, $m) ? $m[1] : null,
            ];
        })->values()->all();

        return $this->ok(['areas' => $areas]);
    }

    /**
     * POST /webhooks/biteship/{secret} — update tracking pengiriman.
     * Secret path = sha256(BITE_API_TOKEN)[0:32]; Biteship tanpa signature.
     */
    public function biteshipWebhook(Request $request, string $secret)
    {
        $expected = BiteshipWebhook::secretPath();

        if ($expected === '' || ! hash_equals($expected, $secret)) {
            return $this->fail('Webhook tidak valid.', 401);
        }

        return $this->ok($this->biteship->handle($request->all()));
    }
}
