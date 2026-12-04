<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat tracking per pengiriman (setiap webhook Biteship = satu baris) dan
 * ongkos kurir aktual dari Biteship (saat booking & update order.price).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('biteship_status', 40);   // status mentah Biteship (snake_case)
            $table->string('status', 30)->nullable(); // status lokal hasil pemetaan
            $table->string('note', 300)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['shipment_id', 'occurred_at']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->string('courier_code', 30)->nullable()->after('service');
            $table->string('service_code', 30)->nullable()->after('courier_code');
            $table->unsignedInteger('biteship_price')->nullable()->after('biteship_tracking_id');
            $table->index('biteship_order_id');
            $table->index('biteship_tracking_id');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['biteship_order_id']);
            $table->dropIndex(['biteship_tracking_id']);
            $table->dropColumn(['courier_code', 'service_code', 'biteship_price']);
        });
        Schema::dropIfExists('shipment_events');
    }
};
