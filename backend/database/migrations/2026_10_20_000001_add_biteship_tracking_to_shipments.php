<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Dua kolom tautan Biteship:
     * - biteship_order_id    = id pesanan di akun Biteship (pencocokan webhook cadangan)
     * - biteship_tracking_id = tracking id halaman lacak Biteship
     *                          (https://track.biteship.com/<id> — halaman track Biteship
     *                          hanya menerima tracking id, bukan nomor waybill WYB-…,
     *                          jadi kolom ini wajib agar link lacak berfungsi)
     */
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('biteship_order_id', 64)->nullable()->after('tracking_number');
            $table->string('biteship_tracking_id', 64)->nullable()->after('biteship_order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['biteship_order_id', 'biteship_tracking_id']);
        });
    }
};
