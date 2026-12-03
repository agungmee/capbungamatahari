<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    use HasFactory;

    protected $table = 'product_variants';

    protected $fillable = [
        'product_id', 'sku', 'color', 'color_hex', 'size', 'price',
        'sale_price', 'sale_starts_at', 'sale_ends_at', 'stock', 'reserved_stock',
        'weight_gram',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'sale_price' => 'integer',
            'stock' => 'integer',
            'reserved_stock' => 'integer',
            'weight_gram' => 'integer',
            'sale_starts_at' => 'datetime',
            'sale_ends_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Foto khusus varian ini (pilihan warna/ukuran). */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'variant_id');
    }

    /**
     * Harga efektif: sale_price bila jadwal sale sedang aktif, selain itu price.
     */
    public function effectivePrice(): int
    {
        if ($this->sale_price === null) {
            return $this->price;
        }

        $now = now();
        if ($this->sale_starts_at && $now->lt($this->sale_starts_at)) {
            return $this->price;
        }
        if ($this->sale_ends_at && $now->gt($this->sale_ends_at)) {
            return $this->price;
        }

        return $this->sale_price;
    }

    public function isSaleActive(): bool
    {
        return $this->effectivePrice() !== $this->price;
    }

    /**
     * Stok yang tersedia untuk dibeli (reserved tidak boleh terjual lagi).
     */
    public function availableStock(): int
    {
        return max(0, $this->stock - $this->reserved_stock);
    }
}
