<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Cache katalog 5 menit (PRD §13.1) + invalidasi saat produk/banner berubah.
 * Database cache tidak mendukung tags → pakai versi sebagai bagian key.
 */
class CatalogCache
{
    public const VERSION_KEY = 'catalog:version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /**
     * Naikkan versi. Kunci yang belum ada harus diisi 1 dulu (= default
     * version()); tanpa itu increment pertama membuatnya 1 dan versi tidak
     * berubah, sehingga invalidasi pertama diam-diam tak berefek.
     */
    private static function bump(): void
    {
        Cache::add(self::VERSION_KEY, 1);
        Cache::increment(self::VERSION_KEY);
    }

    public static function forget(string $key): void
    {
        // Naikkan versi → seluruh key lama tidak terpakai lagi dan kadaluarsa sendiri.
        self::bump();
        Cache::forget('home:'.self::version());
        Cache::forget($key);
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function remember(string $key, int $ttl, callable $callback): mixed
    {
        $version = self::version();

        return Cache::remember("{$key}:v{$version}", $ttl, $callback);
    }

    /**
     * Invalidasi umum katalog (produk / banner / kategori berubah).
     */
    public static function flushCatalog(): void
    {
        self::bump();
    }
}
