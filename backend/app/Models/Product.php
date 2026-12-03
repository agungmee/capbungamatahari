<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_ARSIP = 'arsip';

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'material',
        'care_instructions', 'gender', 'age_min_months', 'age_max_months',
        'tags', 'status', 'weight_gram', 'meta', 'rating', 'review_count',
    ];

    /**
     * Kunci acak untuk URL edit (/admin/produk/{key}) — id internal tak pernah
     * muncul di URL. Diisi otomatis saat create (duplikat/import ikut dapat
     * kunci baru; kolom sengaja tidak di-fillable agar tak bisa dipaksa).
     */
    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            if (! $product->edit_key) {
                $product->edit_key = bin2hex(random_bytes(8));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'meta' => 'array',
            'rating' => 'float',
            'review_count' => 'integer',
            'age_min_months' => 'integer',
            'age_max_months' => 'integer',
            'weight_gram' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function firstImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    /**
     * Harga efektif minimum seluruh varian (sale aktif → sale_price).
     * Dipakai untuk filter/sort harga di query listing.
     */
    public const EFFECTIVE_PRICE_SQL = "(SELECT MIN(CASE
            WHEN v.sale_price IS NOT NULL
                 AND (v.sale_starts_at IS NULL OR v.sale_starts_at <= now())
                 AND (v.sale_ends_at IS NULL OR v.sale_ends_at >= now())
            THEN v.sale_price ELSE v.price END)
        FROM product_variants v WHERE v.product_id = products.id)";

    public const BASE_PRICE_SQL = '(SELECT MIN(v.price) FROM product_variants v WHERE v.product_id = products.id)';

    /**
     * Total stok tersedia (stock - reserved) seluruh varian.
     */
    public const STOCK_SQL = '(SELECT COALESCE(SUM(GREATEST(v.stock - v.reserved_stock, 0)), 0)
        FROM product_variants v WHERE v.product_id = products.id)';
}
