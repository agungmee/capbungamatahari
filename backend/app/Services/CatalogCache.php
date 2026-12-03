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

    public static function forget(string $key): void
    {
        // Naikkan versi → seluruh key lama tidak terpakai lagi dan kadaluarsa sendiri.
        Cache::increment(self::VERSION_KEY);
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
        Cache::increment(self::VERSION_KEY);
    }
}
