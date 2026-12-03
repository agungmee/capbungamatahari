<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Panduan Ukuran dihapus saat rebrand ke toko bumbu
 * Cap Bunga Matahari — tabel data ukuran baju tidak relevan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('size_guide_rows');
    }

    public function down(): void
    {
        Schema::create('size_guide_rows', function (Blueprint $table) {
            $table->id();
            $table->string('age_label');
            $table->unsignedInteger('min_months');
            $table->unsignedInteger('max_months');
            $table->unsignedInteger('height_cm');
            $table->unsignedInteger('chest_cm');
            $table->unsignedInteger('length_cm');
            $table->string('size');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }
};
