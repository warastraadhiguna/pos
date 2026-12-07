<?php

namespace App\Http\Controllers\Api;

use Illuminate\Validation\Rule;
use App\Models\PaymentMethod;
use App\Exceptions\CashierMismatchException;
use App\Http\Controllers\Controller;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\BranchService;
use App\Services\SaleService;
use App\Support\SyncWatermark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly BranchService $branches,
    ) {}

    /**
     * Sync a sale created offline on the mobile client.
     *
     * local_uuid is required (not optional, unlike the web kasir) — this
     * endpoint exists specifically for offline-first sync, so the client
     * MUST generate it before the sale ever reaches the server. Retrying
     * this request with the same local_uuid after a dropped connection is
     * always safe and always returns 201 with identical data — see
     * SaleService::createSale() for the two-layer idempotency guarantee.
     * meta.replayed tells the caller whether this was a fresh sale or an
     * idempotent replay, purely for telemetry; the mobile client should
     * treat both as success and is free to ignore it.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'local_uuid' => ['required', 'uuid'],
            'date' => ['required', 'date'],
            // 'qris' (Tafsir A -- pencatatan, lihat rancangan fitur QRIS):
            // mobile TIDAK PERNAH mengirim cash_account_code (tidak ada UI
            // pemilih akun di HP sama sekali, untuk cash MAUPUN qris) --
            // SaleService::createSale() meresolve akun Bank tujuannya
            // sendiri dari Pengaturan (CompanySetting::qris_cash_account_code)
            // saat payment_method='qris'.
            'payment_method' => ['nullable', 'string', Rule::in(PaymentMethod::acceptedCodes(activeOnly: false))],
            // Wajib di endpoint mobile ini (checkout selalu mencatat uang
            // tunai diterima) — beda dari Kasir\SaleController (web) yang
            // tidak mengumpulkan ini sama sekali. SaleService::createSale()
            // yang melakukan validasi rekonsiliasi sungguhan (cash_received
            // >= grand_total, change_amount = cash_received − grand_total)
            // karena grand_total baru diketahui setelah baris-baris diproses.
            'cash_received' => ['required', 'numeric', 'min:0'],
            'change_amount' => ['required', 'numeric', 'min:0'],
            // Klaim opsional, TIDAK pernah dipercaya begitu saja — lihat
            // docblock CashierMismatchException & SaleService::createSale().
            // Cuma diperiksa silang terhadap pemilik token yang benar-benar
            // mengautentikasi request ini; null berarti klien lama yang
            // belum mengirimkannya, jatuh ke perilaku hari ini apa adanya.
            'client_user_id' => ['nullable', 'integer'],
            // Keduanya opsional & independen -- lihat docblock
            // SaleService::createSale(). member_name, kalau dikirim, SELALU
            // menang atas nama Member saat ini (kasus offline: nama saat
            // benar-benar dipilih/diketik, yang mungkin berbeda dari nama
            // Member sekarang kalau member itu sempat di-rename sebelum sale
            // ini akhirnya di-push ke server).
            'member_id' => ['nullable', 'exists:members,id'],
            'member_name' => ['nullable', 'string', 'max:255'],
            // Sama pola member_id/member_name di atas -- lihat docblock
            // SaleService::createSale().
            'table_id' => ['nullable', 'exists:tables,id'],
            'table_name' => ['nullable', 'string', 'max:255'],
            // Catatan per-transaksi & per-item -- keduanya teks bebas apa
            // adanya, lihat docblock SaleService::createSale().
            'note' => ['nullable', 'string', 'max:2000'],
            // Langkah 3 fitur Draft -- diisi HANYA kalau sale ini
            // finalisasi sebuah draft (lihat `checkout_sheet.dart`
            // mobile). Opsional & tervalidasi longgar (`uuid` saja, BUKAN
            // `exists:drafts,local_uuid`) -- draft yang belum pernah
            // sync sama sekali (mis. dibuat sebelum fitur ini ada) tetap
            // harus bisa difinalisasi tanpa gagal cuma karena servernya
            // tidak pernah dengar soal draft itu, lihat docblock
            // DraftSyncService::finalizeByLocalUuid().
            'draft_local_uuid' => ['nullable', 'uuid'],
            // Diskon nota (persen/Rupiah, diisi kasir di dialog Bayar) --
            // lihat rancangan fitur Diskon & docblock SaleService::
            // createSale(). Keduanya opsional/independen secara validasi di
            // sini; gerbang discount_enabled DAN batas 100% untuk persen
            // ditegakkan di SaleService (butuh CompanySetting::current(),
            // bukan aturan statis).
            'discount_type' => ['nullable', 'string', 'in:percentage,amount'],
            'discount_value' => [
                'nullable',
                'numeric',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if ($request->input('discount_type') === 'percentage' && $value > 100) {
                        $fail('Diskon persen tidak boleh lebih dari 100.');
                    }
                },
            ],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'exists:products,id'],
            'lines.*.note' => ['nullable', 'string', 'max:2000'],
            // Opsional -- mobile TIDAK mengirimkan field ini hari ini (client
            // belum diperbarui untuk mengirim productNameSnapshot lokalnya),
            // jadi baris ini akan jatuh ke lookup nama produk saat ini di
            // SaleService::createSaleLine(). Diterima sekarang supaya begitu
            // mobile diperbarui untuk mengirim snapshotnya sendiri, server
            // sudah siap menyimpannya apa adanya tanpa perubahan lebih lanjut.
            'lines.*.product_name' => ['nullable', 'string', 'max:255'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.0001'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            // Kanal Penjualan (mis. ShopeeFood) -- opsional; harga toko per
            // baris dasar hitung bagian platform (lihat SaleService).
            'lines.*.store_unit_price' => ['nullable', 'numeric', 'min:0'],
            'sales_channel_id' => ['nullable', 'integer', 'exists:sales_channels,id'],
            'channel_order_ref' => ['nullable', 'required_with:sales_channel_id', 'string', 'max:100'],
            // Variasi Berbayar (Tahap 1, harga-saja) -- lihat docblock
            // SaleService::createSale(). unit_price di atas SUDAH termasuk
            // additional_price tiap variasi terpilih (dihitung klien);
            // array ini murni rincian snapshot untuk nota, tidak memengaruhi
            // perhitungan harga sama sekali.
            'lines.*.variations' => ['array'],
            'lines.*.variations.*.variation_id' => ['required', 'exists:product_variations,id'],
            'lines.*.variations.*.name' => ['nullable', 'string', 'max:255'],
            'lines.*.variations.*.price' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Multi-Cabang Lapisan 3 -- cabang device ini ditentukan dari
        // device.outlet_id (Device Binding), TIDAK PERNAH dari input
        // client -- mobile tidak mengirim/tahu outlet_id sama sekali,
        // server yang meresolve dari device yang mengautentikasi request
        // ini. multi_branch_enabled=false (default) SELALU pusat --
        // lihat BranchService::resolveCurrentOutlet().
        $deviceId = $request->user()->currentAccessToken()->device_id;
        $outlet = $this->branches->resolveCurrentOutlet($request->user(), $deviceId);
        $warehouse = $outlet->warehouses()->firstOrFail();

        try {
            $sale = $this->sales->createSale([
                'outlet_id' => $outlet->id,
                'warehouse_id' => $warehouse->id,
                'created_by_user_id' => $request->user()->id,
                'client_user_id' => $validated['client_user_id'] ?? null,
                'device_label' => $request->user()->currentAccessToken()?->name,
                'date' => $validated['date'],
                'local_uuid' => $validated['local_uuid'],
                'payment_method' => $validated['payment_method'] ?? 'cash',
                'cash_received' => $validated['cash_received'],
                'change_amount' => $validated['change_amount'],
                'member_id' => $validated['member_id'] ?? null,
                'member_name' => $validated['member_name'] ?? null,
                'table_id' => $validated['table_id'] ?? null,
                'table_name' => $validated['table_name'] ?? null,
                'note' => $validated['note'] ?? null,
                'draft_local_uuid' => $validated['draft_local_uuid'] ?? null,
                'discount_type' => $validated['discount_type'] ?? null,
                'discount_value' => $validated['discount_value'] ?? null,
                'sales_channel_id' => $validated['sales_channel_id'] ?? null,
                'channel_order_ref' => $validated['channel_order_ref'] ?? null,
                'lines' => $validated['lines'],
            ]);
        } catch (CashierMismatchException $e) {
            // 409, bukan 422: bukan payload yang cacat, melainkan "kasir yang
            // salah sedang login di perangkat ini sekarang" -- keadaan yang
            // sah dan menyelesaikan diri sendiri begitu kasir yang benar
            // login lagi. Mobile client HARUS menjaga sale ini tetap
            // `pending` (lihat HttpSalePushRepository), tidak pernah `failed`.
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Gagal membuat transaksi: '.$e->getMessage()], 422);
        }

        return (new SaleResource($sale))
            ->additional(['meta' => ['replayed' => $sale->wasReplayed]])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Status check by local_uuid, for a client that's unsure whether a
     * previous POST actually landed (e.g. connection dropped before the
     * response arrived) — a plain read, safe to call before deciding
     * whether to retry the POST at all.
     */
    public function show(string $localUuid): JsonResponse
    {
        $sale = Sale::where('local_uuid', $localUuid)->with('lines.variations')->first();

        if (! $sale) {
            return response()->json(['message' => 'Sale not found.'], 404);
        }

        return (new SaleResource($sale))->response();
    }

    /**
     * Sale STATUS changes (mis. dibatalkan admin lewat web) untuk sale
     * yang device ini SENDIRI pernah kirim -- lihat rancangan fitur Void.
     * Sinkron SATU ARAH (server -> mobile), watermark `?updated_since=`
     * KHUSUS (bukan menumpang endpoint master-data lain), pola persis
     * endpoint pull master-data lain di grup `abilities:sync:pull`
     * (lihat mis. `ProductCategoryController::index()`).
     *
     * HANYA sale yang statusnya SUDAH bukan `completed` -- mobile tidak
     * pernah perlu tahu status sale `completed` (itu keadaan default sejak
     * sale itu dibuat), jadi payload ini murni "apa yang berubah", bukan
     * seluruh riwayat sale device ini.
     */
    public function statusChanges(Request $request): JsonResponse
    {
        $validated = $request->validate(['updated_since' => ['nullable', 'date']]);
        $syncedAt = SyncWatermark::now();

        $sales = SyncWatermark::applyIncrementalFilter(
            Sale::query()->where('status', '!=', 'completed'),
            $validated['updated_since'] ?? null,
        )->orderBy('id')->get(['local_uuid', 'status']);

        return response()->json([
            'data' => $sales->map(fn (Sale $sale) => [
                'local_uuid' => $sale->local_uuid,
                'status' => $sale->status,
            ]),
            'meta' => ['synced_at' => $syncedAt->toIso8601String()],
        ]);
    }
}
