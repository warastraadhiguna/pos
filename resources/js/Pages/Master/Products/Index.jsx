import Checkbox from '@/Components/Checkbox';
import DangerButton from '@/Components/DangerButton';
import Pagination from '@/Components/Pagination';
import PrimaryButton from '@/Components/PrimaryButton';
import ProductImage from '@/Components/ProductImage';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const formatRupiah = (value) => 'Rp' + Math.round(Number(value)).toLocaleString('id-ID');

export default function Index({ products, search }) {
    const [query, setQuery] = useState(search ?? '');
    // Bulk Duplicate -- id produk yang dicentang (halaman yang sedang tampil).
    const [selectedIds, setSelectedIds] = useState([]);
    const [bulkProcessing, setBulkProcessing] = useState(false);
    const pageIds = products.data.map((product) => product.id);
    const allOnPageSelected =
        pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    const toggleSelected = (id) => {
        setSelectedIds((previous) =>
            previous.includes(id)
                ? previous.filter((selectedId) => selectedId !== id)
                : [...previous, id],
        );
    };

    const toggleAllOnPage = () => {
        setSelectedIds((previous) =>
            allOnPageSelected
                ? previous.filter((id) => !pageIds.includes(id))
                : [...new Set([...previous, ...pageIds])],
        );
    };

    const bulkDuplicate = () => {
        if (
            !confirm(
                `Duplikat ${selectedIds.length} produk terpilih? Setiap produk disalin menjadi "<nama> - Copy" dengan harga, resep (BOM), dan variasi yang sama.`,
            )
        ) {
            return;
        }
        router.post(
            route('master.products.bulk-duplicate'),
            { ids: selectedIds },
            {
                preserveScroll: true,
                onStart: () => setBulkProcessing(true),
                onFinish: () => setBulkProcessing(false),
                onSuccess: () => setSelectedIds([]),
            },
        );
    };
    const debounceRef = useRef(null);
    useEffect(() => {
        return () => clearTimeout(debounceRef.current);
    }, []);

    const handleSearchChange = (value) => {
        setQuery(value);
        clearTimeout(debounceRef.current);
        debounceRef.current = setTimeout(() => {
            router.get(
                route('master.products.index'),
                { q: value },
                { preserveState: true, replace: true },
            );
        }, 300);
    };

    const duplicate = (product) => {
        if (
            confirm(
                `Duplikat produk "${product.name}"? Produk baru "${product.name} - Copy" akan dibuat dengan harga, resep (BOM), dan variasi yang sama.`,
            )
        ) {
            router.post(route('master.products.duplicate', product.id));
        }
    };

    const destroy = (product) => {
        if (confirm(`Hapus produk "${product.name}"?`)) {
            router.delete(route('master.products.destroy', product.id));
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Produk
                </h2>
            }
        >
            <Head title="Produk" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-4 sm:px-6 lg:px-8">
                    <p className="text-sm text-gray-500">
                        Produk adalah yang dijual ke pelanggan di Kasir (mis. "Kopi Susu Panas"). Tiap produk
                        disusun dari satu atau lebih Item lewat kolom "Komponen BOM" — stok yang berkurang saat
                        terjual adalah stok Item, bukan produk itu sendiri.
                    </p>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <TextInput
                            type="search"
                            value={query}
                            onChange={(e) => handleSearchChange(e.target.value)}
                            placeholder="Cari nama atau barcode..."
                            className="w-full max-w-xs"
                        />
                        <Link href={route('master.products.create')}>
                            <PrimaryButton>Tambah Produk</PrimaryButton>
                        </Link>
                    </div>

                    {selectedIds.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3 rounded-lg border border-primary/30 bg-white p-3 text-sm shadow-sm">
                            <span className="font-medium text-gray-800">
                                {selectedIds.length} produk dipilih
                            </span>
                            <PrimaryButton
                                type="button"
                                disabled={bulkProcessing}
                                onClick={bulkDuplicate}
                            >
                                {bulkProcessing ? 'Menduplikat...' : 'Bulk Duplicate'}
                            </PrimaryButton>
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="text-gray-600 hover:text-gray-900"
                            >
                                Batal pilih
                            </button>
                        </div>
                    )}

                    <div className="w-full overflow-x-auto overscroll-x-contain bg-white shadow-sm sm:rounded-lg">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="py-3 pl-6 pr-2">
                                        <Checkbox
                                            aria-label="Pilih semua produk di halaman ini"
                                            checked={allOnPageSelected}
                                            onChange={toggleAllOnPage}
                                        />
                                    </th>
                                    <th className="px-6 py-3" />
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Nama
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Kategori
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Barcode
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Harga Jual
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Pajak
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Komponen BOM
                                    </th>
                                    <th className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        Status
                                    </th>
                                    <th className="px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                                {products.data.map((product) => (
                                    <tr
                                        key={product.id}
                                        className={selectedIds.includes(product.id) ? 'bg-primary/5' : ''}
                                    >
                                        <td className="py-4 pl-6 pr-2">
                                            <Checkbox
                                                aria-label={`Pilih ${product.name}`}
                                                checked={selectedIds.includes(product.id)}
                                                onChange={() => toggleSelected(product.id)}
                                            />
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4">
                                            <ProductImage
                                                src={product.image_url}
                                                name={product.name}
                                                className="h-10 w-10 text-sm"
                                            />
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">
                                            {product.name}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {product.product_category?.name ?? '-'}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 font-mono text-sm text-gray-600">
                                            {product.barcode ?? '-'}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {formatRupiah(product.sell_price)}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {product.tax_rate?.name ?? '-'}
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                            {product.components_count} item
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm">
                                            <span
                                                className={
                                                    product.is_active
                                                        ? 'text-green-700'
                                                        : 'text-gray-400'
                                                }
                                            >
                                                {product.is_active
                                                    ? 'Aktif'
                                                    : 'Nonaktif'}
                                            </span>
                                        </td>
                                        <td className="whitespace-nowrap px-6 py-4 text-right text-sm">
                                            <Link
                                                href={route(
                                                    'master.products.edit',
                                                    product.id,
                                                )}
                                                className="text-primary hover:text-primary-dark"
                                            >
                                                Edit
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => duplicate(product)}
                                                className="ms-4 text-primary hover:text-primary-dark"
                                            >
                                                Duplicate
                                            </button>
                                            <DangerButton
                                                className="ms-4"
                                                onClick={() =>
                                                    destroy(product)
                                                }
                                            >
                                                Hapus
                                            </DangerButton>
                                        </td>
                                    </tr>
                                ))}
                                {products.data.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={10}
                                            className="px-6 py-4 text-center text-sm text-gray-500"
                                        >
                                            {query
                                                ? 'Tidak ada produk yang cocok dengan pencarian.'
                                                : 'Belum ada produk.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {products.total > 0 && (
                        <div className="space-y-2">
                            <p className="text-center text-sm text-gray-500">
                                Menampilkan {products.from}–{products.to} dari {products.total} produk
                            </p>
                            <Pagination links={products.links} />
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
