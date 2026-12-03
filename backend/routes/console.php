<?php

use App\Console\Commands\ReleaseExpiredOrders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pesanan menunggu pembayaran kedaluwarsa → stok dilepas (PRD §9.3/§16)
Schedule::command(ReleaseExpiredOrders::class)->everyMinute();
