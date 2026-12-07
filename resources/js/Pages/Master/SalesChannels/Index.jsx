import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';

const th = 'px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500';
const td = 'whitespace-nowrap px-6 py-4 text-sm';

export default function Index({ channels, paymentMethodNames, productCount }) {
    const destroy = (channel) => {
        if (confirm(`Hapus kanal "${channel.name}"?`)) {
            router.delete(route('master.sales-channels.destroy', channel.id));
        }
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Kanal Penjualan</h2>}
        >
            <Head title="Kanal Penjualan" />

            <div className="py-12">
                <div className="mx-auto max-w-6xl space-y-4 sm:px-6 lg:px-8">
                    <p className="text-sm text-gray-500">
                        Kanal untuk pesanan online (mis. ShopeeFood). Di kasir, pesanan kanal memakai
                        harga kanal di nota; selisih harga kanal dengan harga toko dicatat sebagai bagian
                        platform, dan yang masuk ke akun metode bayarnya adalah harga toko. Produk tanpa
                        harga kanal tidak bisa dijual di kanal itu.
                    </p>
                    <div className="flex justify-end">
                        <Link href={route('master.sales-channels.create')}>
                            <PrimaryButton>Tambah Kanal</PrimaryButton>
                        </Link>
                    </div>

                    <div className="w-full overflow-x-auto overscroll-x-contain bg-white shadow-sm sm:rounded-lg">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className={th}>Nama</th>
                                    <th className={th}>Metode Bayar</th>
                                    <th className={th}>Cabang</th>
                                    <th className={th}>Harga Terisi</th>
                                    <th className={th}>Status</th>
                                    <th className="px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                                {channels.map((channel) => (
                                    <tr key={channel.id}>
                                        <td className={`${td} font-medium text-gray-900`}>{channel.name}</td>
                                        <td className={`${td} text-gray-600`}>
                                            {paymentMethodNames[channel.payment_method_code] ?? channel.payment_method_code}
                                        </td>
                                        <td className={`${td} text-gray-600`}>
                                            {channel.outlets.length === 0
                                                ? 'Semua cabang'
                                                : channel.outlets.map((outlet) => outlet.name).join(', ')}
                                        </td>
                                        <td className={`${td} text-gray-600`}>
                                            {channel.prices_count} / {productCount} produk
                                        </td>
                                        <td className={td}>
                                            {channel.is_active ? (
                                                <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">
                                                    Aktif
                                                </span>
                                            ) : (
                                                <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">
                                                    Nonaktif
                                                </span>
                                            )}
                                        </td>
                                        <td className={`${td} text-right`}>
                                            <Link
                                                href={route('master.sales-channels.prices', channel.id)}
                                                className="text-primary hover:text-primary-dark"
                                            >
                                                Harga
                                            </Link>
                                            <Link
                                                href={route('master.sales-channels.edit', channel.id)}
                                                className="ms-4 text-primary hover:text-primary-dark"
                                            >
                                                Edit
                                            </Link>
                                            <DangerButton className="ms-4" onClick={() => destroy(channel)}>
                                                Hapus
                                            </DangerButton>
                                        </td>
                                    </tr>
                                ))}
                                {channels.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-6 py-4 text-center text-sm text-gray-500">
                                            Belum ada kanal penjualan.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
