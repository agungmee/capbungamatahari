<?php

namespace App\Console\Commands;

use App\Services\BiteshipWebhook;
use Illuminate\Console\Command;

/**
 * Cetak URL webhook tracking Biteship untuk didaftarkan di dashboard
 * (https://dashboard.biteship.com/integrations → Pengaturan → Tambah Webhook).
 * Pendaftaran webhook Biteship hanya via dashboard, tidak ada API-nya.
 */
class BiteshipWebhookUrl extends Command
{
    protected $signature = 'biteship:webhook-url';

    protected $description = 'Cetak URL webhook tracking Biteship (secret path dari sha256 token)';

    public function handle(): int
    {
        if ((string) config('cbm.biteship.api_token') === '') {
            $this->error('BITE_API_TOKEN belum diisi di .env — secret path dihitung dari token itu.');

            return self::FAILURE;
        }

        $this->info('Daftarkan URL ini di dashboard Biteship');
        $this->line('(Integration → Pengaturan → Tambah Webhook, pilih event');
        $this->line('order.status, order.waybill_id, dan order.price):');
        $this->newLine();
        $this->line('  '.url('/api/v1/webhooks/biteship/'.BiteshipWebhook::secretPath()));
        $this->newLine();
        $this->line('Base URL API: '.config('cbm.biteship.base_url'));

        return self::SUCCESS;
    }
}
