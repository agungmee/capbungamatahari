<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Driver lingkungan Cap Bunga Matahari
    |--------------------------------------------------------------------------
    | Lokal: PAYMENT_GATEWAY=manual, SHIPPING_DRIVER=flat, OTP_DRIVER=log
    | Produksi: midtrans / rajaongkir / whatsapp (butuh kredensial di .env)
    */

    'payment_gateway' => env('PAYMENT_GATEWAY', 'manual'),

    'shipping_driver' => env('SHIPPING_DRIVER', 'flat'),

    'otp_driver' => env('OTP_DRIVER', 'log'),

    // Order menunggu pembayaran berapa menit sebelum dilepas otomatis
    'reserve_minutes' => (int) env('ORDER_RESERVE_MINUTES', 60),

    // Pembayaran manual (transfer BCA & QRIS): batas waktu bayar, dalam jam.
    // Pesanan yang buktinya sudah diunggah tidak kedaluwarsa selama menunggu verifikasi.
    'manual_payment_hours' => (int) env('MANUAL_PAYMENT_HOURS', 24),

    /*
    | Tujuan pembayaran (rekening & QRIS) — DIKUNCI DI SERVER.
    | Sengaja tidak disimpan di database / tidak bisa diubah dari admin panel:
    | akun admin yang bocor tidak boleh bisa mengalihkan uang pelanggan.
    | Nilai di .env (milik ubuntu, tidak bisa ditulis proses web) dan file
    | QRIS di luar folder aplikasi (root:www-data 0640). Sidik jari SHA-256
    | QRIS dipin: file yang tertukar/diubah tidak akan ditampilkan.
    */
    'payment_lock' => [
        'bank' => env('PAYMENT_BANK', 'BCA'),
        'account_number' => env('PAYMENT_ACCOUNT_NUMBER'),
        'account_name' => env('PAYMENT_ACCOUNT_NAME'),
        'qris_path' => env('PAYMENT_QRIS_PATH'),
        'qris_sha256' => env('PAYMENT_QRIS_SHA256'),
        'qris_merchant_name' => env('PAYMENT_QRIS_MERCHANT'),
    ],

    // TTL cache katalog (PRD §13.1: katalog 5 menit)
    'catalog_cache_ttl' => (int) env('CATALOG_CACHE_TTL', 300),

    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    ],

    /*
    | Mayar (payment gateway): payment link per order + webhook payment.received.
    | API key = JWT dari dashboard Mayar (Header Authorization: Bearer).
    | Web token dipakai untuk verifikasi/identifikasi akun (disimpan di .env).
    */
    'mayar' => [
        'api_key' => env('MAYAR_API_KEY'),
        'web_token' => env('MAYAR_WEB_TOKEN'),
        'base_url' => env('MAYAR_BASE_URL', 'https://api.mayar.id'),
        'checkout_ttl_minutes' => (int) env('MAYAR_CHECKOUT_TTL_MINUTES', 60),
    ],

    'rajaongkir' => [
        'api_key' => env('RAJAONGKIR_API_KEY'),
        'base_url' => env('RAJAONGKIR_BASE_URL', 'https://api.rajaongkir.com/starter'),
    ],

    /*
    | Biteship (aggregator pengiriman): ongkir, booking resi, tracking.
    | Webhook tracking: POST /api/v1/webhooks/biteship/{secret} — event
    | order.status / order.waybill_id / order.price; didaftarkan via
    | dashboard Biteship (tidak ada API-nya). Secret path dihitung dari
    | sha256 token (lihat BiteshipWebhook::secretPath()).
    */
    'biteship' => [
        'api_token' => env('BITE_API_TOKEN'),
        'base_url' => env('BITE_BASE_URL', 'https://api.biteship.com'),
        'webhook_secret' => env('BITE_WEBHOOK_SECRET'),
    ],

    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v20.0'),
    ],

    'otp' => [
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'length' => 6,
    ],
];
