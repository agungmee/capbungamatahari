<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('type'); // persen|nominal|gratis_ongkir
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('min_spend')->default(0);
            $table->unsignedInteger('max_discount')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_per_user')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->jsonb('rules')->nullable(); // kategori/produk tertentu dsb.
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        // Partial index sesuai PRD §11
        DB::statement('CREATE INDEX vouchers_code_active ON vouchers (code) WHERE is_active = true');

        Schema::create('voucher_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->timestamp('used_at')->useCurrent();
            $table->unsignedInteger('discount')->default(0);
            $table->timestamps();
            $table->index(['voucher_id', 'user_id']);
            $table->index('order_id');
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('image_path');
            $table->string('mobile_image_path')->nullable();
            $table->string('link')->nullable();
            $table->string('type')->default('hero'); // hero|promo
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('body');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel');    // whatsapp|email
            $table->string('template');   // otp|order_paid|order_shipped|...
            $table->string('status')->default('queued'); // queued|sent|failed
            $table->timestamp('sent_at')->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'channel']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->jsonb('value');
            $table->timestamps();
        });

        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->string('courier');   // JNE|J&T|SiCepat|Kurir Sendiri
            $table->string('service');   // REG|YES|ECO|...
            $table->unsignedInteger('base_cost');
            $table->unsignedInteger('cost_per_kg')->default(0);
            $table->unsignedInteger('etd_days')->default(1);
            $table->string('province')->nullable(); // null = semua wilayah
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('size_guide_rows', function (Blueprint $table) {
            $table->id();
            $table->string('age_label');     // "0-3 bln"
            $table->unsignedInteger('min_months');
            $table->unsignedInteger('max_months');
            $table->unsignedInteger('height_cm');
            $table->unsignedInteger('chest_cm');
            $table->unsignedInteger('length_cm');
            $table->string('size');          // padanan S/M/L/XL/NB
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('size_guide_rows');
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('voucher_usages');
        Schema::dropIfExists('vouchers');
        DB::statement('DROP INDEX IF EXISTS vouchers_code_active');
    }
};
