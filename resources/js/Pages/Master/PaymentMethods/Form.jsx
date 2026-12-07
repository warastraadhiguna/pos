import Checkbox from '@/Components/Checkbox';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import SelectInput from '@/Components/SelectInput';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Form({ paymentMethod, bankAccounts, outlets = [], outletAccounts = {} }) {
    const editing = paymentMethod !== null;
    const title = editing ? 'Edit Metode Pembayaran' : 'Tambah Metode Pembayaran';

    const { data, setData, post, put, processing, errors } = useForm({
        name: paymentMethod?.name ?? '',
        cash_account_code: paymentMethod?.cash_account_code ?? '',
        is_active: paymentMethod?.is_active ?? true,
        sort_order: paymentMethod?.sort_order ?? 0,
        // {outlet_id: kode akun} -- kosong = cabang itu pakai akun default.
        outlet_accounts: Object.fromEntries(
            outlets.map((outlet) => [outlet.id, outletAccounts[outlet.id] ?? '']),
        ),
    });

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            put(route('master.payment-methods.update', paymentMethod.id));
        } else {
            post(route('master.payment-methods.store'));
        }
    };

    return (
        <AuthenticatedLayout
            header={<h2 className="text-xl font-semibold leading-tight text-gray-800">{title}</h2>}
        >
            <Head title={title} />

            <div className="py-12">
                <div className="mx-auto max-w-2xl sm:px-6 lg:px-8">
                    <div className="bg-white p-4 shadow-sm sm:rounded-lg sm:p-8">
                        <form onSubmit={submit} className="space-y-6">
                            <div>
                                <InputLabel htmlFor="name" value="Nama" />
                                <TextInput
                                    id="name"
                                    className="mt-1 block w-full"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="mis. ShopeePay"
                                    isFocused
                                    required
                                />
                                <p className="mt-1 text-sm text-gray-500">
                                    Tampil sebagai tombol bayar di kasir, di struk, dan di laporan.
                                </p>
                                <InputError className="mt-2" message={errors.name} />
                            </div>

                            <div>
                                <InputLabel htmlFor="cash_account_code" value="Akun Penampung" />
                                <SelectInput
                                    id="cash_account_code"
                                    className="mt-1 block w-full"
                                    value={data.cash_account_code}
                                    onChange={(e) => setData('cash_account_code', e.target.value)}
                                    required
                                >
                                    <option value="">Pilih akun…</option>
                                    {bankAccounts.map((account) => (
                                        <option key={account.code} value={account.code}>
                                            {account.code} — {account.name}
                                        </option>
                                    ))}
                                </SelectInput>
                                <p className="mt-1 text-sm text-gray-500">
                                    Uang dari metode ini tercatat masuk ke akun ini. Saran: buat akun
                                    khusus (mis. &quot;Saldo ShopeePay&quot;) di Kas &amp; Bank, lalu saat
                                    dana ditarik ke rekening catat lewat Transfer Kas.
                                </p>
                                <InputError className="mt-2" message={errors.cash_account_code} />
                            </div>

                            {outlets.length > 1 && (
                                <div>
                                    <InputLabel value="Akun Penampung per Cabang (opsional)" />
                                    <p className="mt-1 text-sm text-gray-500">
                                        Kalau tiap cabang punya akun merchant/saldo sendiri (mis. Saldo
                                        ShopeePay tiap cabang), pilih di sini. Kosong = pakai akun di atas.
                                    </p>
                                    <div className="mt-2 space-y-2">
                                        {outlets.map((outlet) => (
                                            <div key={outlet.id} className="flex flex-wrap items-center gap-2">
                                                <span className="w-40 text-sm text-gray-700">{outlet.name}</span>
                                                <SelectInput
                                                    aria-label={`Akun ${outlet.name}`}
                                                    className="flex-1"
                                                    value={data.outlet_accounts[outlet.id] ?? ''}
                                                    onChange={(e) =>
                                                        setData('outlet_accounts', {
                                                            ...data.outlet_accounts,
                                                            [outlet.id]: e.target.value,
                                                        })
                                                    }
                                                >
                                                    <option value="">Pakai akun default</option>
                                                    {bankAccounts.map((account) => (
                                                        <option key={account.code} value={account.code}>
                                                            {account.code} — {account.name}
                                                        </option>
                                                    ))}
                                                </SelectInput>
                                                <InputError
                                                    className="w-full"
                                                    message={errors[`outlet_accounts.${outlet.id}`]}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div>
                                <InputLabel htmlFor="sort_order" value="Urutan Tampil" />
                                <TextInput
                                    id="sort_order"
                                    type="number"
                                    min="0"
                                    className="mt-1 block w-32"
                                    value={data.sort_order}
                                    onChange={(e) => setData('sort_order', e.target.value)}
                                />
                                <p className="mt-1 text-sm text-gray-500">
                                    Angka kecil tampil lebih dulu (setelah Tunai &amp; QRIS).
                                </p>
                                <InputError className="mt-2" message={errors.sort_order} />
                            </div>

                            <label className="flex items-center gap-2">
                                <Checkbox
                                    checked={data.is_active}
                                    onChange={(e) => setData('is_active', e.target.checked)}
                                />
                                <span className="text-sm text-gray-700">
                                    Aktif (tampil di kasir)
                                </span>
                            </label>

                            <div className="flex items-center gap-4">
                                <PrimaryButton disabled={processing}>Simpan</PrimaryButton>
                                <Link href={route('master.payment-methods.index')}>
                                    <SecondaryButton type="button">Batal</SecondaryButton>
                                </Link>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
