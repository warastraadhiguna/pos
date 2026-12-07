<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * Kanal Penjualan (mis. ShopeeFood) -- harga produk sendiri
 * (product_channel_prices), metode bayar tetap (payment_method_code), dan
 * "bagian platform" = selisih harga kanal - harga toko, dicatat ke
 * fee_account_code. Tanpa kanal = penjualan Toko biasa.
 */
#[Fillable(['code', 'name', 'payment_method_code', 'fee_account_code', 'is_active', 'sort_order'])]
class SalesChannel extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Migrasi kanal sudah dijalankan? Dipakai halaman riwayat/laporan
     * supaya tidak error kalau kode baru terpasang tapi `migrate` terlewat.
     */
    public static function schemaReady(): bool
    {
        static $ready = null;

        return $ready ??= (bool) rescue(fn () => Schema::hasColumn('sales', 'sales_channel_id'), false, report: false);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Cabang tempat kanal ini aktif; kosong = semua cabang. */
    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class, 'sales_channel_outlet');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductChannelPrice::class);
    }

    public function paymentMethod(): ?PaymentMethod
    {
        return PaymentMethod::where('code', $this->payment_method_code)->first();
    }

    public function isAvailableAt(int $outletId): bool
    {
        $outletIds = $this->relationLoaded('outlets')
            ? $this->outlets->pluck('id')
            : $this->outlets()->pluck('outlets.id');

        return $outletIds->isEmpty() || $outletIds->contains($outletId);
    }

    /**
     * Kanal aktif untuk cabang tertentu, beserta harga produknya -- dipakai
     * Kasir web & sinkron aplikasi. Pengaman: tabel belum ada (lupa
     * `migrate`) -> daftar kosong, bukan error.
     *
     * @return list<array{id: int, code: string, name: string, payment_method_code: string, prices: array<int, string>}>
     */
    public static function availableFor(int $outletId): array
    {
        return rescue(fn () => static::query()
            ->where('is_active', true)
            ->with(['outlets:id', 'prices:id,sales_channel_id,product_id,price'])
            ->ordered()
            ->get()
            ->filter(fn (self $channel) => $channel->isAvailableAt($outletId))
            ->map(fn (self $channel) => [
                'id' => $channel->id,
                'code' => $channel->code,
                'name' => $channel->name,
                'payment_method_code' => $channel->payment_method_code,
                'prices' => $channel->prices->mapWithKeys(
                    fn (ProductChannelPrice $price) => [$price->product_id => (string) $price->price],
                )->all(),
            ])
            ->values()
            ->all(), [], report: false);
    }
}
