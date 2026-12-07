<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metode pembayaran TAMBAHAN non-tunai (mis. ShopeePay, GoPay, Transfer).
 * Tunai ('cash') dan QRIS ('qris') TIDAK disimpan di sini -- keduanya tetap
 * bawaan persis seperti sebelumnya (QRIS diatur di Pengaturan), supaya
 * alur lama tidak berubah sama sekali. `code` adalah nilai yang tersimpan
 * di sales.payment_method; `cash_account_code` akun Kas & Bank tempat
 * uangnya dicatat masuk (selalu akun Bank/saldo, bukan Kas laci).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('cash_account_code', 20);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
