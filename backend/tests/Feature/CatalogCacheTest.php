<?php

use App\Services\CatalogCache;
use Illuminate\Support\Facades\Cache;

it('changes the version on the very first flush', function () {
    Cache::forget(CatalogCache::VERSION_KEY);
    $before = CatalogCache::version();

    CatalogCache::remember('home', 300, fn () => 'lama');
    CatalogCache::flushCatalog();

    expect(CatalogCache::version())->not->toBe($before)
        ->and(CatalogCache::remember('home', 300, fn () => 'baru'))->toBe('baru');
});
