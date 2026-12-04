<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pembayaran manual: transfer BCA & QRIS statis toko.
 *
 * Tiap pesanan mendapat:
 *  - payment_code (CBM-XXXXXX) untuk berita transfer, dan
 *  - unique_code 1–999 yang ditambahkan ke nominal (Rp 150.000 → Rp 150.123),
 *    unik di antara pembayaran yang masih terbuka, sehingga satu baris mutasi
 *    rekening / riwayat QRIS menunjuk tepat satu pesanan.
 * Pelanggan mengunggah bukti; admin memverifikasi (terima / tolak).
 */
class ManualPayment
{
    /** Metode yang tersedia di checkout saat gateway manual. */
    public const METHODS = ['transfer_bca', 'qris'];

    /** Bukti disimpan di disk privat — hanya admin yang bisa melihatnya. */
    public const PROOF_DISK = 'local';

    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // tanpa 0/O/1/I/L

    public function __construct(private readonly PaymentService $payments) {}

    public static function isManual(string $method): bool
    {
        return in_array($method, self::METHODS, true);
    }

    public static function generatePaymentCode(): string
    {
        do {
            $code = 'CBM-';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Payment::where('payment_code', $code)->exists());

        return $code;
    }

    /**
     * Kode unik 1–999 sehingga (total + kode) tidak sama dengan nominal
     * pembayaran lain yang masih terbuka. Total 0 → tanpa kode.
     */
    public static function pickUniqueCode(int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        $taken = Payment::query()
            ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_AWAITING_VERIFICATION, Payment::STATUS_REJECTED])
            ->whereBetween('amount', [$total + 1, $total + 999])
            ->pluck('amount')
            ->map(fn ($a) => (int) $a - $total)
            ->flip();

        $free = array_values(array_filter(range(1, 999), fn ($c) => ! isset($taken[$c])));

        return $free === [] ? random_int(1, 999) : $free[random_int(0, count($free) - 1)];
    }

    /**
     * Rekening tujuan transfer — hanya dari konfigurasi server
     * (cbm.payment_lock), bukan database/admin panel.
     *
     * @return array{bank: string, account_number: string, account_name: string}|null
     */
    public static function bankAccount(): ?array
    {
        $lock = (array) config('cbm.payment_lock', []);
        $number = preg_replace('/\D/', '', (string) ($lock['account_number'] ?? ''));

        if ($number === '') {
            return null;
        }

        return [
            'bank' => strtoupper((string) ($lock['bank'] ?? 'BCA')),
            'account_number' => $number,
            'account_name' => (string) ($lock['account_name'] ?? ''),
        ];
    }

    public static function qrisMerchantName(): ?string
    {
        $name = trim((string) config('cbm.payment_lock.qris_merchant_name', ''));

        return $name !== '' ? $name : null;
    }

    /**
     * Path file QRIS yang lolos verifikasi sidik jari SHA-256, atau null.
     * File tertukar/diubah -> null + log critical (QRIS tidak ditampilkan
     * sama sekali daripada menampilkan QRIS orang lain).
     */
    public static function verifiedQrisPath(): ?string
    {
        $path = (string) config('cbm.payment_lock.qris_path', '');
        $pin = strtolower(trim((string) config('cbm.payment_lock.qris_sha256', '')));

        if ($path === '' || $pin === '' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $actual = hash_file('sha256', $path);
        if (! hash_equals($pin, (string) $actual)) {
            \Illuminate\Support\Facades\Log::critical('payment.qris_tampered', ['path' => $path, 'expected' => $pin, 'actual' => $actual]);

            return null;
        }

        return $path;
    }

    /** URL publik gambar QRIS (disajikan lewat API, bukan folder storage). */
    public static function qrisImage(): ?string
    {
        if (self::verifiedQrisPath() === null) {
            return null;
        }

        $pin = substr(strtolower((string) config('cbm.payment_lock.qris_sha256')), 0, 12);

        return url('/api/v1/payment/qris').'?v='.$pin;
    }

    /**
     * Simpan bukti pembayaran pelanggan; status → menunggu verifikasi.
     */
    public function attachProof(Order $order, UploadedFile $file, ?string $senderName): Payment
    {
        $payment = $order->payment;

        if (! $payment || $order->status !== Order::STATUS_AWAITING) {
            throw new \DomainException('Pesanan ini tidak lagi menunggu pembayaran.');
        }
        if (! in_array($payment->status, [Payment::STATUS_PENDING, Payment::STATUS_AWAITING_VERIFICATION, Payment::STATUS_REJECTED], true)) {
            throw new \DomainException('Pembayaran pesanan ini sudah diproses.');
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $path = $file->storeAs(
            'payment-proofs',
            $order->order_number.'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$ext,
            self::PROOF_DISK,
        );

        if ($path === false) {
            throw new \RuntimeException('Gagal menyimpan bukti pembayaran.');
        }

        $old = $payment->proof_path;

        $payment->update([
            'proof_path' => $path,
            'proof_uploaded_at' => now(),
            'sender_name' => $senderName !== null && trim($senderName) !== '' ? trim($senderName) : null,
            'status' => Payment::STATUS_AWAITING_VERIFICATION,
            'verification_note' => null,
        ]);

        if ($old && $old !== $path) {
            Storage::disk(self::PROOF_DISK)->delete($old);
        }

        return $payment->fresh();
    }

    /** Admin: uang sudah masuk → pesanan dibayar. */
    public function approve(Order $order, int $adminId, ?string $note = null): void
    {
        if ($order->status !== Order::STATUS_AWAITING) {
            throw new \DomainException('Hanya pesanan yang menunggu pembayaran yang bisa diverifikasi.');
        }

        DB::transaction(function () use ($order, $adminId, $note) {
            $changed = $this->payments->markPaid($order, 'manual', null, [], $adminId, 'Pembayaran manual diverifikasi admin.');
            if (! $changed) {
                throw new \DomainException('Pembayaran sudah diproses sebelumnya.');
            }

            Payment::where('order_id', $order->id)->update([
                'verified_at' => now(),
                'verified_by' => $adminId,
                'verification_note' => $note,
            ]);
        });
    }

    /** Admin: dana belum/tidak masuk → pelanggan diminta unggah ulang. */
    public function reject(Order $order, int $adminId, string $note): void
    {
        $payment = $order->payment;

        if ($order->status !== Order::STATUS_AWAITING || ! $payment) {
            throw new \DomainException('Hanya pesanan yang menunggu pembayaran yang bisa diverifikasi.');
        }

        $payment->update([
            'status' => Payment::STATUS_REJECTED,
            'verified_at' => now(),
            'verified_by' => $adminId,
            'verification_note' => $note,
        ]);

        // Beri waktu pelanggan untuk membayar/unggah ulang.
        $minimum = now()->addHours((int) config('cbm.manual_payment_hours', 24));
        if (! $order->expires_at || $order->expires_at->lt($minimum)) {
            $order->update(['expires_at' => $minimum]);
        }
    }
}
