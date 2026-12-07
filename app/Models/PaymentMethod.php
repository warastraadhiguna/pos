<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Metode pembayaran tambahan non-tunai (lihat migrasi create_payment_methods).
 * 'cash' & 'qris' bawaan, tidak ada di tabel ini.
 */
#[Fillable(['code', 'name', 'cash_account_code', 'is_active', 'sort_order'])]
class PaymentMethod extends Model
{
    public const BUILT_IN_CODES = ['cash', 'qris'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Kode yang boleh dikirim sebagai sales.payment_method: bawaan + metode
     * tambahan. $activeOnly=false untuk sinkron dari aplikasi (transaksi
     * offline lama dengan metode yang kemudian dinonaktifkan tetap diterima).
     *
     * @return list<string>
     */
    public static function acceptedCodes(bool $activeOnly = true): array
    {
        return array_values(array_merge(
            self::BUILT_IN_CODES,
            static::safely(fn () => static::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->pluck('code')->all()),
        ));
    }

    /**
     * Label tampilan untuk SETIAP kode metode bayar yang pernah dipakai:
     * bawaan + semua metode tambahan (termasuk nonaktif, supaya transaksi
     * lama tetap berlabel benar).
     *
     * @return Collection<string, string>
     */
    public static function labels(): Collection
    {
        return collect(['cash' => 'Tunai', 'qris' => 'QRIS'])
            ->merge(static::safely(fn () => static::query()->ordered()->pluck('name', 'code')->all()));
    }

    /**
     * Metode tambahan yang AKTIF, untuk tombol bayar (kasir web & aplikasi).
     *
     * @return list<array{code: string, name: string}>
     */
    public static function activeOptions(): array
    {
        return static::safely(fn () => static::query()
            ->where('is_active', true)
            ->ordered()
            ->get(['code', 'name'])
            ->map(fn (self $method) => ['code' => $method->code, 'name' => $method->name])
            ->all());
    }

    /**
     * Pengaman: kode baru sudah terpasang tapi `migrate` belum dijalankan
     * (tabel belum ada) -> anggap belum ada metode tambahan, jangan bikin
     * seluruh halaman/API error.
     */
    private static function safely(\Closure $query): array
    {
        return rescue($query, [], report: false);
    }
}
