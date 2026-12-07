<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Outlet;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\Sale;
use App\Models\SalesChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master > Kanal Penjualan (mis. ShopeeFood): kanal, metode bayarnya, akun
 * "bagian platform", cabang tempat aktif, dan harga produk per kanal.
 */
class SalesChannelController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Master/SalesChannels/Index', [
            'channels' => SalesChannel::query()
                ->with('outlets:id,name')
                ->withCount('prices')
                ->ordered()
                ->get(),
            'paymentMethodNames' => PaymentMethod::labels(),
            'productCount' => Product::where('is_active', true)->count(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Master/SalesChannels/Form', $this->formProps(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['code'] = $this->uniqueCode($data['name']);

        DB::transaction(function () use ($data) {
            $channel = SalesChannel::create($data);
            $channel->outlets()->sync($data['outlet_ids'] ?? []);
        });

        return Redirect::route('master.sales-channels.index')->with('success', 'Kanal penjualan berhasil ditambahkan. Atur harganya lewat tombol "Harga".');
    }

    public function edit(SalesChannel $salesChannel): Response
    {
        return Inertia::render('Master/SalesChannels/Form', $this->formProps($salesChannel->load('outlets:id')));
    }

    public function update(Request $request, SalesChannel $salesChannel): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($salesChannel, $data) {
            $salesChannel->update($data);
            $salesChannel->outlets()->sync($data['outlet_ids'] ?? []);
        });

        return Redirect::route('master.sales-channels.index')->with('success', 'Kanal penjualan berhasil diperbarui.');
    }

    public function destroy(SalesChannel $salesChannel): RedirectResponse
    {
        if (Sale::where('sales_channel_id', $salesChannel->id)->exists()) {
            return Redirect::route('master.sales-channels.index')->with(
                'error',
                "Kanal \"{$salesChannel->name}\" sudah dipakai di transaksi -- nonaktifkan saja, jangan dihapus.",
            );
        }

        $salesChannel->delete();

        return Redirect::route('master.sales-channels.index')->with('success', 'Kanal penjualan berhasil dihapus.');
    }

    /** Halaman harga: semua produk aktif, harga toko vs harga kanal. */
    public function prices(SalesChannel $salesChannel): Response
    {
        $prices = $salesChannel->prices()->pluck('price', 'product_id');

        return Inertia::render('Master/SalesChannels/Prices', [
            'channel' => $salesChannel->only(['id', 'name']),
            'products' => Product::with('productCategory:id,name')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'sell_price', 'product_category_id'])
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'category' => $product->productCategory?->name,
                    'sell_price' => (string) $product->sell_price,
                    'channel_price' => isset($prices[$product->id]) ? (string) $prices[$product->id] : null,
                ]),
        ]);
    }

    /**
     * Simpan harga kanal sekaligus. Harga kosong = produk tidak dijual di
     * kanal ini (baris harganya dihapus). Produk yang harganya berubah ikut
     * di-touch supaya sinkron aplikasi (incremental per updated_at) ikut
     * menarik harga barunya.
     */
    public function updatePrices(Request $request, SalesChannel $salesChannel): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $incoming = collect($data['prices'] ?? [])
            ->mapWithKeys(fn ($price, $productId) => [(int) $productId => $price === null || $price === '' ? null : (string) $price]);
        $existing = $salesChannel->prices()->pluck('price', 'product_id')->map(fn ($price) => (string) $price);
        $validIds = Product::whereIn('id', $incoming->keys())->pluck('id');

        $changed = DB::transaction(function () use ($salesChannel, $incoming, $existing, $validIds) {
            $changed = [];
            foreach ($incoming as $productId => $price) {
                if (! $validIds->contains($productId)) {
                    continue;
                }
                $old = $existing->get($productId);
                if ($price === null) {
                    if ($old !== null) {
                        $salesChannel->prices()->where('product_id', $productId)->delete();
                        $changed[] = $productId;
                    }

                    continue;
                }
                if ($old === null || bccomp($old, $price, 4) !== 0) {
                    ProductChannelPrice::updateOrCreate(
                        ['product_id' => $productId, 'sales_channel_id' => $salesChannel->id],
                        ['price' => $price],
                    );
                    $changed[] = $productId;
                }
            }
            if ($changed !== []) {
                Product::whereIn('id', $changed)->update(['updated_at' => now()]);
            }

            return $changed;
        });

        return Redirect::route('master.sales-channels.prices', $salesChannel)
            ->with('success', count($changed).' harga '.$salesChannel->name.' disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'payment_method_code' => ['required', 'string', Rule::exists('payment_methods', 'code')],
            'fee_account_code' => ['required', 'string', Rule::exists('accounts', 'code')->where('type', 'expense')],
            'outlet_ids' => ['array'],
            'outlet_ids.*' => ['integer', 'exists:outlets,id'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.required' => 'Nama kanal wajib diisi.',
            'payment_method_code.required' => 'Pilih metode pembayaran (buat dulu di Master > Metode Pembayaran).',
            'fee_account_code.required' => 'Pilih akun beban untuk bagian platform.',
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(?SalesChannel $channel): array
    {
        return [
            'channel' => $channel,
            'selectedOutletIds' => $channel?->outlets->pluck('id')->all() ?? [],
            'paymentMethods' => PaymentMethod::query()->ordered()->get(['code', 'name', 'is_active']),
            'expenseAccounts' => Account::where('type', 'expense')->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'defaultFeeAccountCode' => Account::where('name', 'Biaya Platform Online')->value('code'),
            'outlets' => Outlet::where('is_active', true)->orderByDesc('is_headquarters')->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'kanal';
        $code = $base;
        $i = 2;
        while (SalesChannel::where('code', $code)->exists()) {
            $code = "{$base}_{$i}";
            $i++;
        }

        return Str::limit($code, 50, '');
    }
}
