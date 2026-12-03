<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // Berat kotor per varian (gram) — data marketplace menyimpan berat
            // yang berbeda antar varian. Nullable: bila kosong, ongkir memakai
            // products.weight_gram sebagai default.
            $table->unsignedInteger('weight_gram')->nullable()->after('reserved_stock');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('weight_gram');
        });
    }
};
