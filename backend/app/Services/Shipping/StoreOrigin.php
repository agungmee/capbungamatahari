<?php

namespace App\Services\Shipping;

use App\Models\Setting;

/**
 * Asal pengiriman = Pengaturan > Alamat Toko di admin (satu-satunya sumber).
 *
 * Dibaca ulang setiap dipakai (Setting::put menghapus cache), jadi alamat
 * yang diubah admin langsung berlaku untuk ongkir checkout & booking kurir
 * Biteship tanpa deploy/ubah .env.
 */
final class StoreOrigin
{
    public static function name(): string
    {
        return trim((string) Setting::get('store_name', 'Cap Bunga Matahari'));
    }

    /** Nomor HP untuk kurir: telepon toko, jatuh ke nomor WhatsApp toko. */
    public static function phone(): string
    {
        $phone = trim((string) Setting::get('store_phone', ''));

        return $phone !== '' ? $phone : trim((string) Setting::get('whatsapp_number', ''));
    }

    public static function street(): string
    {
        return trim((string) Setting::get('store_address', ''));
    }

    public static function district(): string
    {
        return trim((string) Setting::get('store_district', ''));
    }

    public static function city(): string
    {
        return trim((string) Setting::get('store_city', ''));
    }

    public static function province(): string
    {
        return trim((string) Setting::get('store_province', ''));
    }

    public static function postalCode(): string
    {
        return trim((string) Setting::get('store_postal_code', ''));
    }

    /** @return array{0: float, 1: float}|null */
    public static function coordinates(): ?array
    {
        $lat = (float) (Setting::get('store_latitude') ?? 0);
        $lng = (float) (Setting::get('store_longitude') ?? 0);

        return $lat !== 0.0 && $lng !== 0.0 ? [$lat, $lng] : null;
    }

    /** Alamat satu baris: jalan + kecamatan/kota/provinsi yang belum tertulis. */
    public static function fullAddress(): string
    {
        $street = self::street();
        $parts = [$street];
        // Bagian yang sudah ditulis admin di alamat jalan (dipisah koma) tidak
        // diulang; cocokkan per segmen agar "Jl. Raya Sawangan" tidak
        // dianggap sudah memuat kecamatan "Sawangan".
        $segments = array_map(fn ($s) => strtolower(trim($s)), explode(',', $street));

        foreach ([self::district(), self::city(), self::province()] as $part) {
            if ($part !== '' && ! in_array(strtolower($part), $segments, true)) {
                $parts[] = $part;
            }
        }

        return trim(implode(', ', array_filter($parts)), ', ');
    }

    /**
     * Kolom yang masih kurang agar Biteship bisa dipakai (kosong = siap).
     *
     * @return list<string>
     */
    public static function missing(): array
    {
        $missing = [];

        if (self::street() === '' || self::isPlaceholder()) {
            $missing[] = 'alamat jalan';
        }
        if (self::district() === '') {
            $missing[] = 'kecamatan';
        }
        if (self::city() === '') {
            $missing[] = 'kota/kabupaten';
        }
        if (! preg_match('/^\d{5}$/', self::postalCode())) {
            $missing[] = 'kode pos (5 digit)';
        }
        if (self::phone() === '') {
            $missing[] = 'nomor telepon toko';
        }

        return $missing;
    }

    public static function isReady(): bool
    {
        return self::missing() === [];
    }

    /** Alamat contoh bawaan seeder ("Jl. Contoh Alamat …"). */
    public static function isPlaceholder(): bool
    {
        return stripos(self::street(), 'contoh') !== false;
    }
}
