<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->default('kemeja');   // kemeja|dress|jaket|celana|aksesoris|bayi|setelan
            $table->string('color')->default('#B8E0D2'); // hex pastel
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->jsonb('meta')->nullable();           // SEO per kategori
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug'); // unique partial (deleted_at is null) — dibuat manual di bawah
            $table->text('description');
            $table->string('material');
            $table->text('care_instructions');
            $table->string('gender')->default('unisex'); // laki-laki|perempuan|unisex
            $table->unsignedInteger('age_min_months')->default(0);
            $table->unsignedInteger('age_max_months')->default(144);
            $table->jsonb('tags')->nullable();
            $table->string('status')->default('draft');   // draft|aktif|arsip
            $table->unsignedInteger('weight_gram')->default(0);
            $table->jsonb('meta')->nullable();            // {seo_title, seo_description}
            $table->decimal('rating', 2, 1)->default(0);
            $table->unsignedInteger('review_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['category_id', 'status']);
            $table->index('status');
        });

        // Slug unik hanya untuk produk yang tidak di-soft-delete
        DB::statement('CREATE UNIQUE INDEX products_slug_unique ON products (slug) WHERE deleted_at IS NULL');

        // Search: tsvector (bobot nama lebih tinggi) + pg_trgm untuk toleransi typo
        DB::statement(<<<SQL
            ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('indonesian', coalesce(name, '')), 'A')
                || setweight(to_tsvector('indonesian', coalesce(description, '')), 'B')
                || setweight(to_tsvector('indonesian', coalesce(material, '') || ' ' || coalesce(care_instructions, '') || ' ' || coalesce(tags::text, '')), 'C')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
        DB::statement('CREATE INDEX products_name_trgm ON products USING GIN (name gin_trgm_ops)');

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->string('color');
            $table->string('color_hex')->nullable(); // #F9D5C5 dst — untuk filter warna
            $table->string('size');
            $table->unsignedInteger('price');
            $table->unsignedInteger('sale_price')->nullable();
            $table->timestamp('sale_starts_at')->nullable();
            $table->timestamp('sale_ends_at')->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedInteger('reserved_stock')->default(0);
            $table->timestamps();

            $table->index('product_id');
            $table->index(['color_hex']);
            $table->index('size');
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
        DB::statement('DROP INDEX IF EXISTS products_name_trgm');
    }
};
