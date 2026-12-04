<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembayaran manual (transfer BCA & QRIS statis):
 * - payment_code : kode referensi unik yang ditulis pelanggan di berita transfer
 * - unique_code  : 1–999 ditambahkan ke nominal agar mudah dicocokkan di mutasi
 * - bukti transfer (berkas privat) + jejak verifikasi admin
 * Status payments kini: pending | awaiting_verification | rejected | success | failed | refund
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_code', 20)->nullable()->unique()->after('gateway_transaction_id');
            $table->unsignedSmallInteger('unique_code')->default(0)->after('amount');
            $table->string('proof_path')->nullable()->after('unique_code');
            $table->timestamp('proof_uploaded_at')->nullable()->after('proof_path');
            $table->string('sender_name', 100)->nullable()->after('proof_uploaded_at');
            $table->timestamp('verified_at')->nullable()->after('paid_at');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
            $table->text('verification_note')->nullable()->after('verified_by');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropUnique(['payment_code']);
            $table->dropColumn([
                'payment_code', 'unique_code', 'proof_path', 'proof_uploaded_at',
                'sender_name', 'verified_at', 'verification_note',
            ]);
        });
    }
};
