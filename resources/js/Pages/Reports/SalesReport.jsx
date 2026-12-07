import SelectInput from '@/Components/SelectInput';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';

const formatRupiah = (value) => {
    const number = Number(value);
    const sign = number < 0 ? '-' : '';
    return sign + 'Rp' + Math.round(Math.abs(number)).toLocaleString('id-ID');
};

const formatQty = (value) => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });

export default function SalesReport({ start, end, outletId, report, outlets, multiBranchEnabled, byChannel = [] }) {
    const changeRange = (field, value) => {
        router.get(
            route('laporan.penjualan'),
            {
                start: field === 'start' ? value : start,
                end: field === 'end' ? value : end,
                outlet_id: outletId ?? '',
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    // Multi-Cabang Lapisan 4 -- "" (kosong) = GABUNGAN semua cabang,
    // perilaku default identik sebelum Lapisan 4 ada.
    const changeOutlet = (value) => {
        router.get(
            route('laporan.penjualan'),
            { start, end, outlet_id: value },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Laporan Penjualan
                </h2>
            }
        >
            <Head title="Laporan Penjualan" />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-4 sm:px-6 lg:px-8">
                    <div className="rounded-lg bg-white p-4 shadow-sm">
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {multiBranchEnabled && (
                                <>
                                    <label className="text-sm text-gray-600">Cabang</label>
                                    <SelectInput
                                        className="h-9"
                                        value={outletId ?? ''}
                                        onChange={(e) => changeOutlet(e.target.value)}
                                    >
                                        <option value="">Semua Cabang</option>
                                        {outlets.map((outlet) => (
                                            <option key={outlet.id} value={outlet.id}>
                                                {outlet.name}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </>
                            )}
                            <label className="text-sm text-gray-600">Dari</label>
                            <TextInput
                                type="date"
                                value={start}
                                onChange={(e) => changeRange('start', e.target.value)}
                            />
                            <label className="text-sm text-gray-600">s/d</label>
                            <TextInput
                                type="date"
                                value={end}
                                onChange={(e) => changeRange('end', e.target.value)}
                            />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="rounded-lg bg-white p-5 shadow-sm">
                            <p className="text-sm text-gray-500">Jumlah Transaksi</p>
                            <p className="mt-1 text-2xl font-semibold text-gray-900">
                                {report.totals.transaction_count}
                            </p>
                        </div>
                        <div className="rounded-lg bg-white p-5 shadow-sm">
                            <p className="text-sm text-gray-500">Total Dibayar Pelanggan (Bruto)</p>
                            <p className="mt-1 text-2xl font-semibold text-gray-900">
                                {formatRupiah(report.totals.gross)}
                            </p>
                        </div>
                        <div className="rounded-lg bg-white p-5 shadow-sm">
                            <p className="text-sm text-gray-500">Penjualan Bersih / PPN</p>
                            <p className="mt-1 text-lg font-semibold text-gray-900">
                                {formatRupiah(report.totals.net)}{' '}
                                <span className="text-sm font-normal text-gray-500">
                                    + {formatRupiah(report.totals.tax)} PPN
                                </span>
                            </p>
                        </div>
                    </div>

                    {byChannel.some((row) => row.channel !== "Toko") && (
                        <div className="rounded-lg bg-white p-6 shadow-sm">
                            <h3 className="mb-1 font-semibold text-gray-900">Per Kanal Penjualan</h3>
                            <p className="mb-3 text-sm text-gray-500">
                                Omzet sesuai nota; bagian platform = selisih harga kanal dengan harga toko;
                                diterima toko = omzet − bagian platform.
                            </p>
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50 text-xs uppercase tracking-wider text-gray-500">
                                        <tr>
                                            <th className="px-4 py-2 text-left font-medium">Kanal</th>
                                            <th className="px-4 py-2 text-right font-medium">Transaksi</th>
                                            <th className="px-4 py-2 text-right font-medium">Omzet (Nota)</th>
                                            <th className="px-4 py-2 text-right font-medium">Bagian Platform</th>
                                            <th className="px-4 py-2 text-right font-medium">Diterima Toko</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-200">
                                        {byChannel.map((row) => (
                                            <tr key={row.channel}>
                                                <td className="px-4 py-2 font-medium text-gray-900">{row.channel}</td>
                                                <td className="px-4 py-2 text-right text-gray-600">{row.transaction_count}</td>
                                                <td className="px-4 py-2 text-right text-gray-600">{formatRupiah(row.gross)}</td>
                                                <td className="px-4 py-2 text-right text-gray-600">{formatRupiah(row.platform_fee)}</td>
                                                <td className="px-4 py-2 text-right font-semibold text-gray-900">{formatRupiah(row.received)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    <div className="rounded-lg bg-white p-6 shadow-sm">
                        <h3 className="mb-3 font-semibold text-gray-900">
                            Rekap per Hari
                        </h3>
                        {report.by_day.length === 0 ? (
                            <p className="text-sm text-gray-500">
                                Tidak ada transaksi pada periode ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-gray-200 text-left text-xs uppercase tracking-wider text-gray-500">
                                            <th className="py-2 pr-4 font-medium">Tanggal</th>
                                            <th className="py-2 pr-4 text-right font-medium">Transaksi</th>
                                            <th className="py-2 pr-4 text-right font-medium">Bruto</th>
                                            <th className="py-2 pr-4 text-right font-medium">Bersih</th>
                                            <th className="py-2 text-right font-medium">PPN</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.by_day.map((row) => (
                                            <tr key={row.date} className="border-b border-gray-100">
                                                <td className="py-2 pr-4 text-gray-900">{row.date}</td>
                                                <td className="py-2 pr-4 text-right text-gray-600">
                                                    {row.transaction_count}
                                                </td>
                                                <td className="py-2 pr-4 text-right text-gray-900">
                                                    {formatRupiah(row.gross)}
                                                </td>
                                                <td className="py-2 pr-4 text-right text-gray-600">
                                                    {formatRupiah(row.net)}
                                                </td>
                                                <td className="py-2 text-right text-gray-600">
                                                    {formatRupiah(row.tax)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="font-semibold text-gray-900">
                                            <td className="py-2 pr-4">Total</td>
                                            <td className="py-2 pr-4 text-right">
                                                {report.totals.transaction_count}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {formatRupiah(report.totals.gross)}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {formatRupiah(report.totals.net)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {formatRupiah(report.totals.tax)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        )}
                    </div>

                    <div className="rounded-lg bg-white p-6 shadow-sm">
                        <h3 className="mb-1 font-semibold text-gray-900">
                            Rekap per Produk
                        </h3>
                        <p className="mb-3 text-xs text-gray-500">
                            Diurutkan dari kontribusi omzet (bruto) terbesar.
                        </p>
                        {report.by_product.length === 0 ? (
                            <p className="text-sm text-gray-500">
                                Tidak ada produk terjual pada periode ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-gray-200 text-left text-xs uppercase tracking-wider text-gray-500">
                                            <th className="py-2 pr-4 font-medium">Produk</th>
                                            <th className="py-2 pr-4 text-right font-medium">Qty</th>
                                            <th className="py-2 pr-4 text-right font-medium">Bruto</th>
                                            <th className="py-2 pr-4 text-right font-medium">Bersih</th>
                                            <th className="py-2 text-right font-medium">PPN</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {report.by_product.map((row) => (
                                            <tr key={row.product_id} className="border-b border-gray-100">
                                                <td className="py-2 pr-4 text-gray-900">
                                                    {row.product_name}
                                                </td>
                                                <td className="py-2 pr-4 text-right text-gray-600">
                                                    {formatQty(row.qty)}
                                                </td>
                                                <td className="py-2 pr-4 text-right text-gray-900">
                                                    {formatRupiah(row.gross)}
                                                </td>
                                                <td className="py-2 pr-4 text-right text-gray-600">
                                                    {formatRupiah(row.net)}
                                                </td>
                                                <td className="py-2 text-right text-gray-600">
                                                    {formatRupiah(row.tax)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="font-semibold text-gray-900">
                                            <td className="py-2 pr-4">Total</td>
                                            <td className="py-2 pr-4 text-right">
                                                {formatQty(
                                                    report.by_product.reduce(
                                                        (sum, row) => sum + Number(row.qty),
                                                        0,
                                                    ),
                                                )}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {formatRupiah(report.totals.gross)}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {formatRupiah(report.totals.net)}
                                            </td>
                                            <td className="py-2 text-right">
                                                {formatRupiah(report.totals.tax)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
