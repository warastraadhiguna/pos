<?php

use App\Models\Account;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kanal Penjualan (mis. ShopeeFood, GoFood) -- lihat rancangan yang
 * disetujui:
 * - `sales_channels`: kanal + metode bayar yang dipakai + akun beban
 *   "bagian platform".
 * - `sales_channel_outlet`: kanal aktif di cabang mana (kosong = semua).
 * - `product_channel_prices`: harga produk per kanal (kosong = produk itu
 *   tidak dijual di kanal tsb). Sama untuk semua cabang (Tahap 1).
 * - `payment_method_outlet_accounts`: akun penampung metode bayar khusus
 *   per cabang (mis. Saldo ShopeePay tiap cabang); tanpa baris = akun default.
 * - sales: kanal, nomor order platform, total bagian platform.
 * - sale_lines: harga toko saat transaksi (dasar hitung bagian platform).
 * - Akun beban "Biaya Platform Online" (kode sistem 5-5000).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_channels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('payment_method_code', 50);
            $table->string('fee_account_code', 20);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_channel_outlet', function (Blueprint $table) {
            $table->foreignId('sales_channel_id')->constrained('sales_channels')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->primary(['sales_channel_id', 'outlet_id']);
        });

        Schema::create('product_channel_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('sales_channel_id')->constrained('sales_channels')->cascadeOnDelete();
            $table->decimal('price', 18, 4);
            $table->timestamps();
            $table->unique(['product_id', 'sales_channel_id']);
        });

        Schema::create('payment_method_outlet_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->string('cash_account_code', 20);
            $table->timestamps();
            // Nama eksplisit: nama otomatis melebihi batas 64 karakter MySQL.
            $table->unique(['payment_method_id', 'outlet_id'], 'pm_outlet_accounts_unique');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('sales_channel_id')->nullable()->after('payment_method')
                ->constrained('sales_channels')->restrictOnDelete();
            $table->string('channel_order_ref', 100)->nullable()->after('sales_channel_id');
            $table->decimal('platform_fee_total', 18, 4)->default(0)->after('channel_order_ref');
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->decimal('store_unit_price', 18, 4)->nullable()->after('unit_price');
        });

        // Akun sistem di luar rentang "5-3xxx" yang dipakai admin untuk akun
        // beban buatan sendiri (ExpenseService) -- pola sama Beban
        // Penyusutan 5-4000. Kalau 5-5000 ternyata sudah terpakai, cari
        // kode kosong berikutnya di rentang 5-5xxx.
        if (! Account::where('name', 'Biaya Platform Online')->exists()) {
            $code = 5000;
            while (Account::where('code', "5-{$code}")->exists()) {
                $code++;
            }
            Account::create([
                'code' => "5-{$code}",
                'name' => 'Biaya Platform Online',
                'type' => 'expense',
                'normal_balance' => 'debit',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $table) {
            $table->dropColumn('store_unit_price');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_channel_id');
            $table->dropColumn(['channel_order_ref', 'platform_fee_total']);
        });
        Schema::dropIfExists('payment_method_outlet_accounts');
        Schema::dropIfExists('product_channel_prices');
        Schema::dropIfExists('sales_channel_outlet');
        Schema::dropIfExists('sales_channels');
    }
};
