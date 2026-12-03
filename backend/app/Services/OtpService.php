<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * OTP WhatsApp: driver `log` (lokal, kode ke log + dev_otp) dan
 * `whatsapp` (Cloud API, aktif bila WHATSAPP_TOKEN diisi).
 */
class OtpService
{
    /**
     * Generate + kirim kode OTP. Return kode (hanya dipakai driver lokal).
     */
    public function issue(string $phone): string
    {
        $length = (int) config('cbm.otp.length', 6);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        Cache::put(self::key($phone), $code, now()->addMinutes(config('cbm.otp.ttl_minutes', 5)));

        if (config('cbm.otp_driver') === 'whatsapp' && config('cbm.whatsapp.token')) {
            $this->sendWhatsApp($phone, 'Kode OTP Cap Bunga Matahari kamu: '.$code.'. Berlaku '
                .config('cbm.otp.ttl_minutes', 5).' menit. Jangan bagikan kode ini.');
        } else {
            Log::info('otp.code', ['phone' => $phone, 'code' => $code]);
        }

        return $code;
    }

    public function verify(string $phone, string $code): bool
    {
        $stored = Cache::get(self::key($phone));

        if ($stored === null || ! hash_equals((string) $stored, $code)) {
            return false;
        }

        // Hanya konsumsi kode bila cocok (percobaan salah tidak menghapus kode)
        Cache::forget(self::key($phone));

        return true;
    }

    protected function key(string $phone): string
    {
        return 'otp:'.preg_replace('/[^0-9]/', '', $phone);
    }

    protected function sendWhatsApp(string $phone, string $message): void
    {
        try {
            $to = str_starts_with($phone, '0') ? '62'.substr($phone, 1) : $phone;

            \Illuminate\Support\Facades\Http::withToken(config('cbm.whatsapp.token'))
                ->post('https://graph.facebook.com/'.config('cbm.whatsapp.api_version').'/'
                    .config('cbm.whatsapp.phone_number_id').'/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => $message],
                ]);
        } catch (\Throwable $e) {
            Log::warning('whatsapp.send_failed', ['error' => $e->getMessage()]);
        }
    }
}
