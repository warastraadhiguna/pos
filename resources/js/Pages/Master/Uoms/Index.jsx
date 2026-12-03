import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const formatFactor = (value) =>
    Number(value).toLocaleString('id-ID', { maximumFractionDigits: 4 });

// Konversi satuan (mis. 1 LTR = 1.000 ML). Berlaku untuk semua item, dua
// arah: dipakai saat Pembelian (satuan beli -> satuan dasar) dan resep
// produk (satuan komponen -> satuan dasar item).
function ConversionsSection({ uoms, conversions }) {
    const form = useForm({ from_uom_id: '', factor: '', to_uom_id: '' });
    const [editingId, setEditingId] = useState(null);
    const editForm = useForm({ factor: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('master.uom-conversions.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const startEdit = (conversion) => {
        setEditingId(conversion.id);
        editForm.setData('factor', String(Number(conversion.factor)));
        editForm.clearErrors();
    };

    const saveEdit = (conversion) => {
        editForm.put(route('master.uom-conversions.update', conversion.id), {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    };

    const destroy = (conversion) => {
        if (
            confirm(
                `Hapus konversi 1 ${conversion.from_uom.code} = ${formatFactor(conversion.factor)} ${conversion.to_uom.code}?`,
            )
        ) {
            router.delete(route('master.uom-conversions.destroy', conversion.id), {
                preserveScroll: true,
            });
        }
    };

    const selectClass =
        'rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';

    return (
        <div className="space-y-3 bg-white p-4 shadow-sm sm:rounded-lg">
            <div>
                <h3 className="text-base font-semibold text-gray-800">Konversi Satuan</h3>
                <p className="mt-1 text-sm text-gray-500">
                    Dipakai saat item dibeli dengan satuan berbeda dari satuan dasarnya
                    (mis. beli dalam LTR, stok & resep dalam ML), dan saat komponen resep
                    memakai satuan lain. Berlaku dua arah dan untuk semua item. Mengubah
                    faktor hanya berpengaruh ke transaksi berikutnya.
                </p>
            </div>

            <form onSubmit={submit} className="flex flex-wrap items-start gap-2 text-sm">
                <span className="pt-2 text-gray-700">1</span>
                <div>
                    <select
                        aria-label="Satuan asal"
                        value={form.data.from_uom_id}
                        onChange={(e) => form.setData('from_uom_id', e.target.value)}
                        className={selectClass}
                    >
                        <option value="">Satuan asal</option>
                        {uoms.map((uom) => (
                            <option key={uom.id} value={uom.id}>
                                {uom.code} — {uom.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.from_uom_id} className="mt-1" />
                </div>
                <span className="pt-2 text-gray-700">=</span>
                <div>
                    <input
                        type="number"
                        step="any"
                        min="0"
                        aria-label="Faktor"
                        placeholder="mis. 1000"
                        value={form.data.factor}
                        onChange={(e) => form.setData('factor', e.target.value)}
                        className={`${selectClass} w-32`}
                    />
                    <InputError message={form.errors.factor} className="mt-1" />
                </div>
                <div>
                    <select
                        aria-label="Satuan tujuan"
                        value={form.data.to_uom_id}
                        onChange={(e) => form.setData('to_uom_id', e.target.value)}
                        className={selectClass}
                    >
                        <option value="">Satuan tujuan</option>
                        {uoms.map((uom) => (
                            <option key={uom.id} value={uom.id}>
                                {uom.code} — {uom.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.to_uom_id} className="mt-1" />
                </div>
                <PrimaryButton disabled={form.processing}>Tambah Konversi</PrimaryButton>
            </form>

            <div className="w-full overflow-x-auto overscroll-x-contain">
                <table className="min-w-full divide-y divide-gray-200">
                    <thead className="bg-gray-50">
                        <tr>
                            <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                Konversi
                            </th>
                            <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                Kebalikannya
                            </th>
                            <th className="px-6 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200 bg-white">
                        {conversions.map((conversion) => (
                            <tr key={conversion.id}>
                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                    {editingId === conversion.id ? (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span>1 {conversion.from_uom.code} =</span>
                                            <input
                                                type="number"
                                                step="any"
                                                min="0"
                                                aria-label="Faktor baru"
                                                value={editForm.data.factor}
                                                onChange={(e) =>
                                                    editForm.setData('factor', e.target.value)
                                                }
                                                className={`${selectClass} w-32`}
                                            />
                                            <span>{conversion.to_uom.code}</span>
                                            <InputError message={editForm.errors.factor} />
                                        </div>
                                    ) : (
                                        <span className="font-medium">
                                            1 {conversion.from_uom.code} ={' '}
                                            {formatFactor(conversion.factor)}{' '}
                                            {conversion.to_uom.code}
                                        </span>
                                    )}
                                </td>
                                <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                    1 {conversion.to_uom.code} ={' '}
                                    {formatFactor(1 / Number(conversion.factor))}{' '}
                                    {conversion.from_uom.code}
                                </td>
                                <td className="whitespace-nowrap px-6 py-4 text-right text-sm">
                                    {editingId === conversion.id ? (
                                        <>
                                            <PrimaryButton
                                                type="button"
                                                disabled={editForm.processing}
                                                onClick={() => saveEdit(conversion)}
                                            >
                                                Simpan
                                            </PrimaryButton>
                                            <SecondaryButton
                                                type="button"
                                                className="ms-2"
                                                onClick={() => setEditingId(null)}
                                            >
                                                Batal
                                            </SecondaryButton>
                                        </>
                                    ) : (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() => startEdit(conversion)}
                                                className="text-primary hover:text-primary-dark"
                                            >
                                                Edit
                                            </button>
                                            <DangerButton
                                                className="ms-4"
                                                onClick={() => destroy(conversion)}
                                            >
                                                Hapus
                                            </DangerButton>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                        {conversions.length === 0 && (
                            <tr>
                                <td colSpan={3} className="px-6 py-4 text-center text-sm text-gray-500">
                                    Belum ada konversi satuan.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function Index({ uoms, conversions = [] }) {
    const destroy = (uom) => {
        if (confirm(`Hapus ukuran "${uom.name}"?`)) {
            router.delete(route('master.uoms.destroy', uom.id));
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Ukuran
                </h2>
            }
        >
            <Head title="Ukuran" />

            <div className="py-12">
                <div className="mx-auto max-w-6xl space-y-4 sm:px-6 lg:px-8">
                    <div className="flex justify-end">
                        <Link href={route('master.uoms.create')}>
                            <PrimaryButton>Tambah Ukuran</PrimaryButton>
                        </Link>
                    </div>

                    <div className="w-full overflow-x-auto overscroll-x-contain bg-white shadow-sm sm:rounded-lg">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Kode
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Nama
                                    </th>
                                    <th className="px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                                {uoms.map((uom) => (
                                    <tr key={uom.id}>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">
                                            {uom.code}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {uom.name}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-right text-sm">
                                            <Link
                                                href={route(
                                                    'master.uoms.edit',
                                                    uom.id,
                                                )}
                                                className="text-primary hover:text-primary-dark"
                                            >
                                                Edit
                                            </Link>
                                            <DangerButton
                                                className="ms-4"
                                                onClick={() => destroy(uom)}
                                            >
                                                Hapus
                                            </DangerButton>
                                        </td>
                                    </tr>
                                ))}
                                {uoms.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-6 py-4 text-center text-sm text-gray-500"
                                        >
                                            Belum ada ukuran.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <ConversionsSection uoms={uoms} conversions={conversions} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
