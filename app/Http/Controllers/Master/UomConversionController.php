<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\UomConversion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;

/**
 * Konversi satuan (mis. 1 LTR = 1.000 ML) -- dikelola dari halaman
 * Master > Ukuran. Berlaku untuk SEMUA item; dipakai dua arah oleh
 * InventoryService/PurchaseService (A->B lewat faktor, B->A lewat 1/faktor).
 */
class UomConversionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_uom_id' => ['required', 'exists:uoms,id'],
            'to_uom_id' => ['required', 'exists:uoms,id', 'different:from_uom_id'],
            'factor' => ['required', 'numeric', 'gt:0'],
        ], [
            'to_uom_id.different' => 'Satuan asal dan tujuan tidak boleh sama.',
            'factor.gt' => 'Faktor harus lebih dari 0.',
        ]);

        $exists = UomConversion::query()
            ->where(fn ($q) => $q->where('from_uom_id', $data['from_uom_id'])->where('to_uom_id', $data['to_uom_id']))
            ->orWhere(fn ($q) => $q->where('from_uom_id', $data['to_uom_id'])->where('to_uom_id', $data['from_uom_id']))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'to_uom_id' => 'Konversi antara dua satuan ini sudah ada -- ubah faktornya saja.',
            ]);
        }

        UomConversion::create($data);

        return Redirect::route('master.uoms.index')->with('success', 'Konversi satuan berhasil ditambahkan.');
    }

    public function update(Request $request, UomConversion $uomConversion): RedirectResponse
    {
        $data = $request->validate([
            'factor' => ['required', 'numeric', 'gt:0'],
        ], [
            'factor.gt' => 'Faktor harus lebih dari 0.',
        ]);

        $uomConversion->update($data);

        return Redirect::route('master.uoms.index')->with('success', 'Konversi satuan berhasil diperbarui.');
    }

    public function destroy(UomConversion $uomConversion): RedirectResponse
    {
        $usage = $this->usage($uomConversion);

        if ($usage !== []) {
            return Redirect::route('master.uoms.index')->with(
                'error',
                'Konversi tidak bisa dihapus karena masih dipakai: '.implode(', ', $usage).'.',
            );
        }

        $uomConversion->delete();

        return Redirect::route('master.uoms.index')->with('success', 'Konversi satuan berhasil dihapus.');
    }

    /**
     * Data yang butuh konversi ini (satuan beli item, atau satuan komponen
     * resep) -- menghapusnya akan membuat pembelian/penjualan item itu gagal.
     *
     * @return list<string>
     */
    private function usage(UomConversion $conversion): array
    {
        $pair = fn ($query, string $a, string $b) => $query->where(function ($q) use ($conversion, $a, $b) {
            $q->where(fn ($q) => $q->where($a, $conversion->from_uom_id)->where($b, $conversion->to_uom_id))
                ->orWhere(fn ($q) => $q->where($a, $conversion->to_uom_id)->where($b, $conversion->from_uom_id));
        });

        $usage = [];

        $items = $pair(DB::table('items'), 'base_uom_id', 'purchase_uom_id')->count();
        if ($items > 0) {
            $usage[] = "{$items} item (satuan beli)";
        }

        $components = $pair(DB::table('product_components as c')->join('items as i', 'i.id', '=', 'c.item_id'), 'c.uom_id', 'i.base_uom_id')->count()
            + $pair(DB::table('product_variation_components as c')->join('items as i', 'i.id', '=', 'c.item_id'), 'c.uom_id', 'i.base_uom_id')->count();
        if ($components > 0) {
            $usage[] = "{$components} komponen resep produk";
        }

        return $usage;
    }
}
