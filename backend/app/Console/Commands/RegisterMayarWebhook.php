<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Daftarkan URL webhook Cap Bunga Matahari ke Mayar:
 *   POST {base}/hl/v2/webhooks/update  { "urlHook": "https://..." }
 *
 * Pakai: php artisan mayar:register-webhook
 *        php artisan mayar:register-webhook https://capbungamatahari.com/api/v1/webhooks/payment/mayar
 */
class RegisterMayarWebhook extends Command
{
    protected $signature = 'mayar:register-webhook {url? : URL penerima webhook (default: /api/v1/webhooks/payment/mayar domain toko)}';

    protected $description = 'Daftarkan URL webhook Cap Bunga Matahari ke Mayar (event payment.received)';

    public function handle(): int
    {
        $key = (string) config('cbm.mayar.api_key');

        if ($key === '') {
            $this->error('MAYAR_API_KEY belum diisi di .env.');

            return self::FAILURE;
        }

        if ($this->argument('url') === null && (string) config('cbm.mayar.web_token') === '') {
            $this->error('MAYAR_WEB_TOKEN belum diisi — URL webhook memakainya sebagai secret path.');

            return self::FAILURE;
        }

        $url = $this->argument('url') ?? $this->defaultWebhookUrl();

        if (! preg_match('#^https?://#', $url)) {
            $this->error('URL tidak valid: '.$url);

            return self::FAILURE;
        }

        $baseUrl = rtrim((string) config('cbm.mayar.base_url', 'https://api.mayar.id'), '/');

        $response = Http::withToken($key)->timeout(20)
            ->post($baseUrl.'/hl/v2/webhooks/update', ['urlHook' => $url]);

        if ($response->ok()) {
            $this->info('Webhook terdaftar: '.$url);
            $this->line('Respons: '.$response->body());

            return self::SUCCESS;
        }

        $this->error('Gagal mendaftarkan webhook (HTTP '.$response->status().'): '.$response->body());

        return self::FAILURE;
    }

    /**
     * URL default: path ber-secret — Mayar hanya meneruskan URL apa adanya,
     * jadi token menjadi lapisan verifikasi pertama di sisi kita.
     */
    private function defaultWebhookUrl(): string
    {
        return url('/api/v1/webhooks/payment/mayar/'.(string) config('cbm.mayar.web_token'));
    }
}
