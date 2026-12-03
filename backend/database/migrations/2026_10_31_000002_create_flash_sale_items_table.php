<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Item campaign: satu varian produk dengan harga flash + kuota terjual.
     * Harga flash berlaku di checkout selama kuota belum habis (lihat FlashSale).
     */
    public function up(): void
    {
        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')
                ->constrained('flash_sale_campaigns')
                ->cascadeOnDelete();
            $table->foreignId('variant_id')
                ->constrained('product_variants')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('flash_price');
            $table->unsignedInteger('stock_limit')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['campaign_id', 'variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_items');
    }
};
