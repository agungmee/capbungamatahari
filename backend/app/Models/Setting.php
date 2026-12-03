<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Settings key/value JSON (profil toko, rekening bank, metode bayar, WA number).
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function allAsArray(): array
    {
        return Cache::remember('settings.all', 60, fn () => static::query()
            ->get()
            ->mapWithKeys(fn ($s) => [$s->key => $s->value])
            ->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::allAsArray()[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        if ($value === null) {
            // Kolom value NOT NULL: null di PATCH berarti "kembalikan ke
            // default" — hapus key agar Setting::get() mengembalikan default.
            static::where('key', $key)->delete();
            Cache::forget('settings.all');

            return;
        }

        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    /**
     * Merge subset PATCH ke nilai tersimpan (per top-level key).
     */
    public static function merge(array $patch): void
    {
        foreach ($patch as $key => $value) {
            static::put($key, $value);
        }
        Cache::forget('settings.all');
    }
}
