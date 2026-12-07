import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';

const th = 'px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500';
const td = 'whitespace-nowrap px-6 py-4 text-sm';

function StatusBadge({ active }) {
    return active ? (
        <span className="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">
            Aktif
        </span>
    ) : (
        <span className="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">
            Nonaktif
        </span>
    );
}

export default function Index({ paymentMethods, qris, accountNames }) {
    const accountLabel = (code) =>
        code ? `${code} — ${accountNames[code] ?? 'akun tidak ditemukan'}` : '-';

    const destroy = (method) => {
        if (confirm(`Hapus metode pembayaran "${method.name}"?`)) {
            router.delete(route('master.payment-methods.destroy', method.id));
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Metode Pembayaran
                </h2>
            }
        >
            <Head title="Metode Pembayaran" />

            <div className="py-12">
                <div className="mx-auto max-w-6xl space-y-4 sm:px-6 lg:px-8">
                    <p className="text-sm text-gray-500">
                        Metode non-tunai (mis. ShopeePay, GoPay, Transfer) dibayar pas tanpa
                        kembalian, dan uangnya tercatat masuk ke akun penampungnya. Metode yang
                        sudah dipakai transaksi tidak bisa dihapus — nonaktifkan saja.
                    </p>
                    <div className="flex justify-end">
                        <Link href={route('master.payment-methods.create')}>
                            <PrimaryButton>Tambah Metode</PrimaryButton>
                        </Link>
                    </div>

                    <div className="w-full overflow-x-auto overscroll-x-contain bg-white shadow-sm sm:rounded-lg">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className={th}>Nama</th>
                                    <th className={th}>Akun Penampung</th>
                                    <th className={th}>Status</th>
                                    <th className="px-6 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                                <tr>
                                    <td className={`${td} font-medium text-gray-900`}>Tunai</td>
                                    <td className={`${td} text-gray-600`}>Kas (laci kasir)</td>
                                    <td className={td}>
                                        <StatusBadge active />
                                    </td>
                                    <td className={`${td} text-right text-gray-400`}>Bawaan</td>
                                </tr>
                                <tr>
                                    <td className={`${td} font-medium text-gray-900`}>QRIS</td>
                                    <td className={`${td} text-gray-600`}>
                                        {accountLabel(qris.cash_account_code)}
                                    </td>
                                    <td className={td}>
                                        <StatusBadge active={qris.enabled} />
                                    </td>
                                    <td className={`${td} text-right`}>
                                        <Link
                                            href={route('pengaturan.index')}
                                            className="text-primary hover:text-primary-dark"
                                        >
                                            Atur di Pengaturan
                                        </Link>
                                    </td>
                                </tr>
                                {paymentMethods.map((method) => (
                                    <tr key={method.id}>
                                        <td className={`${td} font-medium text-gray-900`}>
                                            {method.name}
                                        </td>
                                        <td className={`${td} text-gray-600`}>
                                            {accountLabel(method.cash_account_code)}
                                        </td>
                                        <td className={td}>
                                            <StatusBadge active={method.is_active} />
                                        </td>
                                        <td className={`${td} text-right`}>
                                            <Link
                                                href={route('master.payment-methods.edit', method.id)}
                                                className="text-primary hover:text-primary-dark"
                                            >
                                                Edit
                                            </Link>
                                            <DangerButton
                                                className="ms-4"
                                                onClick={() => destroy(method)}
                                            >
                                                Hapus
                                            </DangerButton>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
