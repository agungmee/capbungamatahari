<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Gambar ikon kategori (opsional) — bila terisi, storefront menampilkan
 * gambar ini menggantikan ikon vektor bawaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function ($table) {
            $table->string('icon_image')->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function ($table) {
            $table->dropColumn('icon_image');
        });
    }
};
