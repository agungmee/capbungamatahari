<?php

namespace App\Services;

use App\Models\Voucher;
use App\Models\VoucherUsage;

/**
 * Validasi voucher di server (PRD §9.5): periode, min belanja, kuota total,
 * kuota per user, tipe persen/nominal/gratis_ongkir.
 */
class VoucherService
{
    /**
     * Evaluasi kode voucher thd subtotal. Return null bila tidak valid.
     *
     * @return array{code: string, type: string, value: int, discount: int, voucher: Voucher}|null
     */
    public function evaluate(string $code, int $subtotal, ?int $userId): ?array
    {
        $voucher = Voucher::whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])->first();

        if (! $voucher || ! $voucher->is_active) {
            return null;
        }

        $now = now();
        if ($voucher->starts_at && $now->lt($voucher->starts_at)) {
            return null;
        }
        if ($voucher->ends_at && $now->gt($voucher->ends_at)) {
            return null;
        }
        if ($subtotal < $voucher->min_spend) {
            return null;
        }

        // Kuota total
        if ($voucher->usage_limit !== null) {
            $used = VoucherUsage::where('voucher_id', $voucher->id)->count();
            if ($used >= $voucher->usage_limit) {
                return null;
            }
        }

        // Kuota per user (hanya bila sudah login)
        if ($voucher->usage_per_user !== null && $userId !== null) {
            $usedByUser = VoucherUsage::where('voucher_id', $voucher->id)
                ->where('user_id', $userId)
                ->count();
            if ($usedByUser >= $voucher->usage_per_user) {
                return null;
            }
        }

        return [
            'code' => strtoupper($voucher->code),
            'type' => $voucher->type,
            'value' => $voucher->value,
            'discount' => $this->discountFor($voucher, $subtotal),
            'voucher' => $voucher,
        ];
    }

    /**
     * Besaran diskon untuk subtotal tertentu (gratis_ongkir → 0 di sini,
     * potongan ongkir dihitung saat checkout).
     */
    public function discountFor(Voucher $voucher, int $subtotal): int
    {
        return match ($voucher->type) {
            Voucher::TYPE_PERSEN => min(
                (int) round($subtotal * $voucher->value / 100),
                $voucher->max_discount ?? PHP_INT_MAX
            ),
            Voucher::TYPE_NOMINAL => min($voucher->value, $subtotal),
            Voucher::TYPE_GRATIS_ONGKIR => 0, // diskon diterapkan ke shipping_cost di checkout
            default => 0,
        };
    }

    /**
     * Alasan penolakan yang jelas untuk 422 (voucher habis / belum aktif / dll).
     */
    public function rejectionReason(string $code, int $subtotal): ?string
    {
        $voucher = Voucher::whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])->first();

        if (! $voucher) {
            return 'Voucher tidak ditemukan.';
        }
        if (! $voucher->is_active) {
            return 'Voucher tidak aktif.';
        }
        if ($voucher->starts_at && now()->lt($voucher->starts_at)) {
            return 'Voucher belum berlaku.';
        }
        if ($voucher->ends_at && now()->gt($voucher->ends_at)) {
            return 'Voucher sudah kedaluwarsa.';
        }
        if ($voucher->usage_limit !== null && VoucherUsage::where('voucher_id', $voucher->id)->count() >= $voucher->usage_limit) {
            return 'Voucher sudah mencapai batas pemakaian.';
        }
        if ($subtotal < $voucher->min_spend) {
            return 'Minimal belanja Rp '.number_format($voucher->min_spend, 0, ',', '.').' untuk memakai voucher ini.';
        }

        return null;
    }
}
