import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const formatRupiah = (value) => 'Rp' + Math.round(Number(value)).toLocaleString('id-ID');
const th = 'px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500';

/**
 * Harga produk di satu kanal. Kosong = tidak dijual di kanal ini. Tombol
 * "+30%" hanya mengisi yang masih KOSONG -- angka yang sudah diisi manual
 * (mis. teh Rp4.000) tidak ditimpa.
 */
export default function Prices({ channel, products }) {
    const initial = useMemo(
        () =>
            Object.fromEntries(
                products.map((product) => [
                    product.id,
                    product.channel_price === null ? '' : String(Math.round(Number(product.channel_price))),
                ]),
            ),
        [products],
    );
    const [prices, setPrices] = useState(initial);
    const [markup, setMarkup] = useState('30');
    const [search, setSearch] = useState('');
    const [saving, setSaving] = useState(false);

    const keyword = search.trim().toLowerCase();
    const visible = products.filter(
        (product) =>
            !keyword ||
            product.name.toLowerCase().includes(keyword) ||
            (product.category ?? '').toLowerCase().includes(keyword),
    );
    const dirty = products.some((product) => (prices[product.id] ?? '') !== (initial[product.id] ?? ''));
    const filledCount = Object.values(prices).filter((price) => price !== '').length;

    const fillEmpty = () => {
        const factor = 1 + Number(markup || 0) / 100;
        setPrices((previous) => {
            const next = { ...previous };
            for (const product of products) {
                if ((next[product.id] ?? '') === '') {
                    next[product.id] = String(Math.round(Number(product.sell_price) * factor));
                }
            }
            return next;
        });
    };

    const save = () => {
        router.put(
            route('master.sales-channels.prices.update', channel.id),
            { prices: Object.fromEntries(products.map((product) => [product.id, prices[product.id] || null])) },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">Harga {channel.name}</h2>
            }
        >
            <Head title={`Harga ${channel.name}`} />

            <div className="py-12">
                <div className="mx-auto max-w-5xl space-y-4 sm:px-6 lg:px-8">
                    <div className="space-y-3 rounded-lg bg-white p-4 text-sm shadow-sm">
                        <p className="text-gray-600">
                            Isi harga jual di {channel.name}. Kosongkan untuk produk yang tidak dijual di{' '}
                            {channel.name}. Bagian platform per item = harga {channel.name} − harga toko.
                        </p>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-gray-700">Isi yang masih kosong dengan harga toko +</span>
                            <input
                                type="number"
                                min="0"
                                aria-label="Persen kenaikan"
                                value={markup}
                                onChange={(e) => setMarkup(e.target.value)}
                                className="w-20 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary"
                            />
                            <span className="text-gray-700">%</span>
                            <SecondaryButton type="button" onClick={fillEmpty}>
                                Isi Otomatis
                            </SecondaryButton>
                            <input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari produk / kategori"
                                className="ms-auto w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary sm:w-60"
                            />
                        </div>
                    </div>

                    <div className="w-full overflow-x-auto overscroll-x-contain bg-white shadow-sm sm:rounded-lg">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className={th}>Produk</th>
                                    <th className={th}>Kategori</th>
                                    <th className={`${th} text-right`}>Harga Toko</th>
                                    <th className={`${th} text-right`}>Harga {channel.name}</th>
                                    <th className={`${th} text-right`}>Bagian Platform</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                                {visible.map((product) => {
                                    const value = prices[product.id] ?? '';
                                    const share = value === '' ? null : Number(value) - Number(product.sell_price);
                                    return (
                                        <tr key={product.id}>
                                            <td className="px-4 py-2 text-sm font-medium text-gray-900">{product.name}</td>
                                            <td className="px-4 py-2 text-sm text-gray-600">{product.category ?? '-'}</td>
                                            <td className="whitespace-nowrap px-4 py-2 text-right text-sm text-gray-600">
                                                {formatRupiah(product.sell_price)}
                                            </td>
                                            <td className="px-4 py-2 text-right">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    aria-label={`Harga ${channel.name} ${product.name}`}
                                                    value={value}
                                                    placeholder="tidak dijual"
                                                    onChange={(e) =>
                                                        setPrices((previous) => ({
                                                            ...previous,
                                                            [product.id]: e.target.value,
                                                        }))
                                                    }
                                                    className="w-32 rounded-md border-gray-300 text-right text-sm shadow-sm focus:border-primary focus:ring-primary"
                                                />
                                            </td>
                                            <td
                                                className={
                                                    'whitespace-nowrap px-4 py-2 text-right text-sm ' +
                                                    (share !== null && share < 0 ? 'text-red-600' : 'text-gray-600')
                                                }
                                            >
                                                {share === null ? '-' : formatRupiah(share)}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <div className="sticky bottom-0 flex flex-wrap items-center gap-3 rounded-lg bg-white p-4 shadow">
                        <span className="text-sm text-gray-600">
                            {filledCount} dari {products.length} produk dijual di {channel.name}
                            {dirty && ' · ada perubahan belum disimpan'}
                        </span>
                        <div className="ms-auto flex gap-2">
                            <Link href={route('master.sales-channels.index')}>
                                <SecondaryButton type="button">Kembali</SecondaryButton>
                            </Link>
                            <PrimaryButton type="button" disabled={saving || !dirty} onClick={save}>
                                {saving ? 'Menyimpan…' : 'Simpan Harga'}
                            </PrimaryButton>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
