<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;

/**
 * Instruksi pembayaran sesuai metode + settings toko (rekening bank aktif).
 */
class PaymentInstructions
{
    public static function forOrder(Order $order): ?array
    {
        if (in_array($order->status, ['dibayar', 'diproses', 'dikirim', 'selesai', 'dikembalikan'], true)) {
            return null;
        }
        if (in_array($order->status, ['dibatalkan', 'kedaluwarsa'], true)) {
            return null;
        }

        $method = $order->payment_method;
        $amount = $order->total;
        $expires = $order->expires_at?->toIso8601String() ?? now()->addHour()->toIso8601String();

        // Manual BCA / QRIS dengan kode pembayaran & kode unik.
        if (ManualPayment::isManual($method) && $order->payment?->payment_code) {
            return self::manual($order, $expires);
        }

        // Mayar: checkout link dibuat saat proses checkout & disimpan di payments.
        if ($method === 'mayar') {
            $checkoutUrl = $order->payment?->raw_payload['checkout_url'] ?? null;

            // Prefill form Mayar: query parameter name/mobile/email (nama
            // input di halaman Mayar) mengisi data pelanggan otomatis —
            // diuji langsung, payment-link API sendiri mengabaikan field
            // customer, hanya query string yang dibaca halamannya.
            if ($checkoutUrl) {
                $address = $order->address_snapshot ?? [];
                $prefill = array_filter([
                    'name' => $address['recipient'] ?? null,
                    'mobile' => $address['phone'] ?? null,
                    'email' => $order->user?->email,
                ], fn ($v) => is_string($v) && trim($v) !== '');

                if ($prefill !== []) {
                    $checkoutUrl .= (str_contains($checkoutUrl, '?') ? '&' : '?').http_build_query($prefill);
                }
            }

            return [
                'kind' => 'mayar',
                'checkout_url' => $checkoutUrl,
                'amount' => $amount,
                'steps' => $checkoutUrl ? [
                    'Tap tombol "Bayar Sekarang" — halaman pembayaran Mayar terbuka.',
                    'Pilih metode: QRIS, transfer bank (VA), e-wallet, atau gerai mini market.',
                    'Selesaikan pembayaran; status pesanan berubah otomatis beberapa detik setelahnya.',
                ] : [
                    'Pembayaran online sedang tidak tersedia.',
                    'Hubungi WhatsApp Cap Bunga Matahari untuk alternatif pembayaran pesanan ini.',
                ],
                'expires_at' => $expires,
            ];
        }

        if ($method === 'cod') {
            return [
                'kind' => 'cod',
                'amount' => $amount,
                'steps' => [
                    'Pesanan akan diantar ke alamat kamu.',
                    'Siapkan uang tunai sesuai total pembayaran saat kurir tiba.',
                    'Periksa barang sebelum membayar kepada kurir.',
                ],
                'expires_at' => $expires,
            ];
        }

        if ($method === 'qris') {
            return [
                'kind' => 'qris',
                'amount' => $amount,
                'qr_image' => null,
                'steps' => [
                    'Buka aplikasi bank atau e-wallet yang mendukung QRIS.',
                    'Pindai kode QRIS Cap Bunga Matahari (minta kode lewat WhatsApp bila belum menerima).',
                    'Konfirmasi nominal Rp '.self::rp($amount).'.',
                    'Simpan bukti pembayaran sampai pesanan dikonfirmasi.',
                ],
                'expires_at' => $expires,
            ];
        }

        if (str_starts_with($method, 'ewallet_')) {
            $wallet = strtoupper(substr($method, strlen('ewallet_')));

            return [
                'kind' => 'ewallet',
                'account_number' => (string) Setting::get('whatsapp_number', '6285173056635'),
                'account_name' => 'Cap Bunga Matahari',
                'amount' => $amount,
                'steps' => [
                    "Buka aplikasi {$wallet} lalu pilih Transfer atau Kirim Uang.",
                    'Masukkan nomor tujuan Cap Bunga Matahari: '.Setting::get('whatsapp_number', '6285173056635').'.',
                    'Masukkan nominal Rp '.self::rp($amount).'.',
                    'Catat kode transaksi sebagai referensi pembayaran.',
                ],
                'expires_at' => $expires,
            ];
        }

        // transfer_* → rekening bank toko dari settings
        $bank = strtoupper(substr($method, strlen('transfer_')));
        $accounts = Setting::get('bank_accounts', []);
        $account = collect($accounts)->first(
            fn ($a) => strtoupper($a['bank'] ?? '') === $bank
        ) ?? $accounts[0] ?? null;

        if (! $account) {
            return [
                'kind' => 'bank',
                'bank' => $bank,
                'amount' => $amount,
                'steps' => [
                    'Hubungi WhatsApp Cap Bunga Matahari untuk konfirmasi rekening tujuan.',
                    'Transfer Rp '.self::rp($amount).' sesuai total pesanan.',
                ],
                'expires_at' => $expires,
            ];
        }

        return [
            'kind' => 'bank',
            'bank' => $account['bank'],
            'account_number' => $account['account_number'],
            'account_name' => $account['account_name'],
            'amount' => $amount,
            'steps' => [
                'Buka aplikasi mobile banking kamu.',
                'Pilih Transfer ke rekening '.$account['bank'].' '.($account['account_number']).'.',
                'Masukkan nominal Rp '.self::rp($amount).' (wajib sama persis).',
                'Simpan struk/bukti transfer sampai pesanan diproses.',
                'Unggah bukti atau kabari WhatsApp Cap Bunga Matahari bila pembayaran sudah selesai.',
            ],
            'expires_at' => $expires,
        ];
    }

    /**
     * Instruksi transfer BCA / QRIS statis + status bukti pembayaran.
     */
    private static function manual(Order $order, string $expires): array
    {
        $payment = $order->payment;
        $amount = (int) $payment->amount;
        $code = $payment->payment_code;
        $verification = [
            'status' => $payment->status, // pending | awaiting_verification | rejected
            'proof_uploaded_at' => $payment->proof_uploaded_at?->toIso8601String(),
            'sender_name' => $payment->sender_name,
            'note' => $payment->status === Payment::STATUS_REJECTED ? $payment->verification_note : null,
        ];

        $base = [
            'amount' => $amount,
            'base_amount' => (int) $order->total,
            'unique_code' => (int) $payment->unique_code,
            'payment_code' => $code,
            'expires_at' => $expires,
            'verification' => $verification,
        ];

        if ($order->payment_method === 'qris') {
            return $base + [
                'kind' => 'qris',
                'qr_image' => ManualPayment::qrisImage(),
                'merchant_name' => \App\Models\Setting::get('qris_merchant_name') ?: null,
                'steps' => [
                    'Buka aplikasi m-banking atau e-wallet yang mendukung QRIS.',
                    'Pindai kode QRIS di atas (atau simpan gambarnya lalu unggah dari galeri).',
                    'Ketik nominal tepat Rp '.self::rp($amount).' — termasuk kode unik '.str_pad((string) $payment->unique_code, 3, '0', STR_PAD_LEFT).'.',
                    'Tulis kode '.$code.' di kolom catatan bila tersedia.',
                    'Unggah bukti pembayaran di halaman ini.',
                ],
            ];
        }

        $account = ManualPayment::bankAccount();

        return $base + [
            'kind' => 'bank',
            'bank' => $account['bank'] ?? 'BCA',
            'bank_logo' => '/payment/bca.png',
            'account_number' => $account['account_number'] ?? null,
            'account_name' => $account['account_name'] ?? null,
            'steps' => [
                'Buka m-BCA, KlikBCA, atau aplikasi bank lain.',
                'Transfer ke rekening BCA di atas.',
                'Masukkan nominal tepat Rp '.self::rp($amount).' — termasuk kode unik '.str_pad((string) $payment->unique_code, 3, '0', STR_PAD_LEFT).'.',
                'Tulis kode '.$code.' di berita/keterangan transfer.',
                'Unggah bukti transfer di halaman ini.',
            ],
        ];
    }

    public static function rp(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
