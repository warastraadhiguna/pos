<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductStockResource;
use App\Models\CompanySetting;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\Warehouse;
use App\Services\BranchService;
use App\Services\InventoryService;
use App\Support\SyncWatermark;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly BranchService $branches,
    ) {}

    /**
     * Product catalog for the mobile client to cache offline — including
     * barcode, tax rate, category, and BOM components (for display only;
     * the real stock deduction always happens server-side when the sale is
     * synced, exactly like the web Kasir).
     *
     * Supports incremental sync via ?updated_since=<ISO8601>: omit it for a
     * full pull, or pass the `synced_at` a previous call returned to get
     * only what changed. Returns every matching product regardless of
     * is_active, so the client can also learn about products that were
     * deactivated since — filtering for display is the client's job.
     *
     * `meta.ppn_active` piggybacks the global PPN switch onto this same
     * response so an offline-first client refreshes it on the same sync
     * cadence it already uses for products — no separate endpoint. Prices
     * (`sell_price`) are tax-inclusive; this flag plus each product's own
     * `tax_rate` are what the client needs to estimate a receipt total
     * offline. The server's own recomputation at sync time is always what
     * actually posts to the books — the client's total is an estimate,
     * same trust model as the web Kasir screen.
     *
     * `meta.product_display_mode` rides along the same way — 'all' (grid
     * penuh) or 'search_only' (grid kosong sampai kasir mengetik). Murni
     * preferensi tampilan, tidak memengaruhi data produk itu sendiri.
     *
     * `meta.store_name`/`store_address`/`store_phone`/`receipt_footer`/
     * `show_stock_on_button`/`show_product_image`/`payment_quick_amounts`/
     * `mobile_print_receipt` piggyback the same way — semuanya preferensi/identitas ringan yang
     * jarang berubah, jadi cukup ikut sync produk yang sudah ada, bukan
     * endpoint terpisah. BEDA dari stok itu sendiri (lihat stock() di
     * bawah) yang berubah setiap transaksi dan sengaja endpoint TERPISAH
     * non-incremental.
     *
     * Identitas per-cabang (lihat rancangan yang disetujui, Multi-Cabang) --
     * `store_name`/`store_address`/`store_phone`/`receipt_footer` di sini
     * BUKAN lagi `company_settings` mentah, melainkan identitas cabang
     * TEMPAT DEVICE INI berada (`resolveCurrentOutlet()`, sama seperti
     * penjualan/stok), sudah termasuk fallback ke identitas pusat/global
     * kalau cabang belum diisi (BranchService::resolveReceiptIdentity()).
     * Mobile TIDAK PERLU tahu ada resolusi cabang sama sekali — field yang
     * diterima sudah final, disimpan lokal (`StoreIdentity`) lewat pipa
     * sync yang SUDAH ADA, dipakai `ReceiptFormatter` untuk cetak struk
     * OFFLINE dengan identitas cabang device ini, persis seperti
     * PPN/product_display_mode/dst sudah bekerja.
     *
     * `meta.member_enabled` adalah saklar fitur Member/Pelanggan — mobile
     * client HARUS memeriksa ini sebelum menarik data member (lihat
     * Api\MemberController) atau menampilkan field pelanggan di checkout:
     * kalau false, jangan sync member sama sekali (data pelanggan berisi
     * PII/no. HP yang tidak perlu ada di device kalau fiturnya memang tidak
     * dipakai toko itu), dan jangan tampilkan field pelanggan di mana pun.
     *
     * `meta.table_enabled` adalah saklar fitur Nomor Meja — pola identik
     * `member_enabled` di atas: mobile client HARUS memeriksa ini sebelum
     * menarik data meja (lihat Api\TableController) atau menampilkan field
     * meja di checkout.
     *
     * `meta.note_enabled` adalah saklar fitur Catatan + Template — pola
     * identik `member_enabled`/`table_enabled` di atas: mobile client
     * HARUS memeriksa ini sebelum menarik template catatan (lihat
     * Api\NoteTemplateController) atau menampilkan field catatan di
     * checkout/keranjang.
     *
     * `meta.variation_enabled` adalah saklar fitur Variasi Berbayar
     * (Tahap 1, harga-saja) — BEDA dari member_enabled/table_enabled/
     * note_enabled: data variasi (`variations` di setiap produk, lihat
     * ProductResource) SELALU ikut sync terlepas dari saklar ini, sama
     * seperti `components` (BOM) selalu ikut — yang digerbangi cuma
     * tampilan pemilih variasi di checkout mobile.
     *
     * `meta.draft_enabled` adalah saklar fitur Draft — BEDA dari SEMUA
     * saklar lain di atas: draft murni fitur LOKAL di SQLite mobile,
     * server tidak pernah menyimpan/memproses draft apa pun sama sekali.
     * Kolom ini ditumpangkan di sini (bukan endpoint baru) semata supaya
     * HP tahu status saklarnya lewat jalur sync yang SUDAH ADA, pola sama
     * kolom saklar lain — bukan karena draft "milik" data produk.
     *
     * `meta.qris_enabled` adalah saklar metode pembayaran QRIS (Tafsir A --
     * pencatatan, BUKAN integrasi payment gateway; lihat rancangan fitur
     * QRIS). Mobile client HARUS memeriksa ini sebelum menampilkan opsi
     * QRIS di checkout — kalau false, checkout selalu Tunai saja, identik
     * sebelum fitur ini ada. BEDA dari member_enabled/table_enabled/dst:
     * tidak ada akun Bank yang ikut disinkronkan ke mobile sama sekali
     * (mobile tidak pernah mengirim cash_account_code, lihat
     * SaleService::createSale()) — server yang meresolve akun tujuan QRIS
     * sepenuhnya sendiri dari CompanySetting::qris_cash_account_code saat
     * sale QRIS itu benar-benar dibuat.
     *
     * `meta.discount_enabled` adalah saklar fitur Diskon nota (persen/
     * Rupiah, diisi kasir di dialog Bayar) — kalau false, field Diskon tidak
     * ditampilkan sama sekali; SaleController::store() juga menolak sale
     * yang membawa discount_value > 0 saat saklar ini mati (jaring pengaman
     * kedua, pola sama qris_enabled).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['updated_since' => ['nullable', 'date']]);
        $syncedAt = SyncWatermark::now();

        $products = SyncWatermark::applyIncrementalFilter(
            Product::with(['taxRate', 'productCategory', 'components.uom', 'variations']),
            $validated['updated_since'] ?? null,
        )->orderBy('id')->get();

        $setting = CompanySetting::current();

        $deviceId = $request->user()->currentAccessToken()?->device_id;
        $outlet = $this->branches->resolveCurrentOutlet($request->user(), $deviceId);
        $identity = $this->branches->resolveReceiptIdentity($outlet);

        return ProductResource::collection($products)
            ->additional(['meta' => [
                'synced_at' => $syncedAt->toIso8601String(),
                'ppn_active' => $setting->ppn_active,
                'product_display_mode' => $setting->product_display_mode,
                'store_name' => $identity['name'],
                'store_address' => $identity['address'],
                'store_phone' => $identity['phone'],
                'receipt_footer' => $identity['receipt_footer'],
                'show_stock_on_button' => $setting->show_stock_on_button,
                'show_product_image' => $setting->show_product_image,
                'payment_quick_amounts' => $setting->payment_quick_amounts,
                'mobile_print_receipt' => $setting->mobile_print_receipt,
                'member_enabled' => $setting->member_enabled,
                'table_enabled' => $setting->table_enabled,
                'note_enabled' => $setting->note_enabled,
                'variation_enabled' => $setting->variation_enabled,
                'draft_enabled' => $setting->draft_enabled,
                'qris_enabled' => $setting->qris_enabled,
                'discount_enabled' => $setting->discount_enabled,
                // Metode pembayaran tambahan yang aktif [{code, name}] --
                // field baru; aplikasi lama mengabaikannya (tetap Tunai/QRIS).
                'payment_methods' => PaymentMethod::activeOptions(),
                // Kanal Penjualan aktif di cabang perangkat ini + harga
                // produknya {product_id: harga} -- dikirim penuh setiap
                // sinkron (bukan incremental) supaya perubahan harga kanal
                // selalu sampai. Aplikasi lama mengabaikannya.
                'sales_channels' => SalesChannel::availableFor($outlet->id),
            ]]);
    }

    /**
     * Berapa banyak tiap Product bisa dijual SAAT INI, dari stok komponen
     * BOM-nya — snapshot penuh, BUKAN incremental (sama alasannya dengan
     * Api\ItemController::stock(): stok berubah di setiap transaksi dari
     * perangkat manapun, "apa yang berubah sejak X" tidak berarti apa-apa
     * untuk ini; klien cukup refresh berkala). Murni advisory (badge di
     * tombol kasir) — pengurangan stok sesungguhnya selalu terjadi di
     * server saat sale disinkronkan, identik jalur web Kasir.
     *
     * Lihat InventoryService::producibleQtyForProducts() untuk rumus
     * (min atas komponen BOM, komponen cost_only dilewati, null berarti
     * "tidak dibatasi stok" bukan 0).
     */
    public function stock(Request $request): AnonymousResourceCollection
    {
        // Tanpa warehouse_id (aplikasi kasir tidak pernah mengirimnya): stok
        // gudang cabang PERANGKAT ini, sama dengan gudang yang dipotong saat
        // sale-nya disinkronkan (Api\SaleController). Multi-Cabang mati ->
        // selalu gudang pusat.
        if ($request->filled('warehouse_id')) {
            $warehouse = Warehouse::findOrFail((int) $request->query('warehouse_id'));
        } else {
            $deviceId = $request->user()->currentAccessToken()?->device_id;
            $warehouse = $this->branches->resolveCurrentOutlet($request->user(), $deviceId)
                ->warehouses()->firstOrFail();
        }
        $asOf = SyncWatermark::now();

        $products = Product::with(['components.item', 'components.uom'])
            ->where('is_active', true)
            ->get();

        $producible = $this->inventory->producibleQtyForProducts($products, $warehouse);

        $rows = $products->map(fn (Product $product) => [
            'product_id' => $product->id,
            'producible_qty' => $producible[$product->id],
        ]);

        return ProductStockResource::collection($rows)
            ->additional(['meta' => ['as_of' => $asOf->toIso8601String()]]);
    }
}
