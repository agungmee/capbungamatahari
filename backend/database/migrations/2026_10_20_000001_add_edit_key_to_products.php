<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci acak untuk URL edit produk (/admin/produk/{key}) — id internal tidak
 * pernah tampil di URL. Data lama di-backfill; baru di-generate saat create.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function ($table) {
            $table->string('edit_key', 16)->nullable()->unique()->after('slug');
        });

        // Backfill data lama (unik, non-kolisi)
        $used = DB::table('products')->whereNotNull('edit_key')->pluck('edit_key')->all();
        $used = array_flip($used);

        DB::table('products')->whereNull('edit_key')->orderBy('id')->chunkById(200, function ($rows) use (&$used) {
            foreach ($rows as $row) {
                do {
                    $key = bin2hex(random_bytes(8));
                } while (isset($used[$key]));
                $used[$key] = true;

                DB::table('products')->where('id', $row->id)->update(['edit_key' => $key]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function ($table) {
            $table->dropUnique(['edit_key']);
            $table->dropColumn('edit_key');
        });
    }
};
