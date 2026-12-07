import Checkbox from '@/Components/Checkbox';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import SelectInput from '@/Components/SelectInput';
import TextInput from '@/Components/TextInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Form({
    channel,
    selectedOutletIds,
    paymentMethods,
    expenseAccounts,
    defaultFeeAccountCode,
    outlets,
}) {
    const editing = channel !== null;
    const title = editing ? 'Edit Kanal Penjualan' : 'Tambah Kanal Penjualan';

    const { data, setData, post, put, processing, errors } = useForm({
        name: channel?.name ?? '',
        payment_method_code: channel?.payment_method_code ?? '',
        fee_account_code: channel?.fee_account_code ?? defaultFeeAccountCode ?? '',
        outlet_ids: selectedOutletIds,
        is_active: channel?.is_active ?? true,
        sort_order: channel?.sort_order ?? 0,
    });

    const toggleOutlet = (id) => {
        setData(
            'outlet_ids',
            data.outlet_ids.includes(id)
                ? data.outlet_ids.filter((outletId) => outletId !== id)
                : [...data.outlet_ids, id],
        );
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            put(route('master.sales-channels.update', channel.id));
        } else {
            post(route('master.sales-channels.store'));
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
                                <InputLabel htmlFor="name" value="Nama Kanal" />
                                <TextInput
                                    id="name"
                                    className="mt-1 block w-full"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="mis. ShopeeFood"
                                    isFocused
                                    required
                                />
                                <InputError className="mt-2" message={errors.name} />
                            </div>

                            <div>
                                <InputLabel htmlFor="payment_method_code" value="Metode Pembayaran" />
                                <SelectInput
                                    id="payment_method_code"
                                    className="mt-1 block w-full"
                                    value={data.payment_method_code}
                                    onChange={(e) => setData('payment_method_code', e.target.value)}
                                    required
                                >
                                    <option value="">Pilih metode…</option>
                                    {paymentMethods.map((method) => (
                                        <option key={method.code} value={method.code}>
                                            {method.name}
                                            {method.is_active ? '' : ' (nonaktif)'}
                                        </option>
                                    ))}
                                </SelectInput>
                                <p className="mt-1 text-sm text-gray-500">
                                    Pesanan kanal ini otomatis dibayar dengan metode ini (mis. ShopeeFood → Saldo
                                    ShopeePay). Belum ada? Buat dulu di Master → Metode Pembayaran.
                                </p>
                                <InputError className="mt-2" message={errors.payment_method_code} />
                            </div>

                            <div>
                                <InputLabel htmlFor="fee_account_code" value="Akun Bagian Platform" />
                                <SelectInput
                                    id="fee_account_code"
                                    className="mt-1 block w-full"
                                    value={data.fee_account_code}
                                    onChange={(e) => setData('fee_account_code', e.target.value)}
                                    required
                                >
                                    <option value="">Pilih akun beban…</option>
                                    {expenseAccounts.map((account) => (
                                        <option key={account.code} value={account.code}>
                                            {account.code} — {account.name}
                                        </option>
                                    ))}
                                </SelectInput>
                                <p className="mt-1 text-sm text-gray-500">
                                    Selisih harga kanal dengan harga toko dicatat sebagai beban di akun ini.
                                </p>
                                <InputError className="mt-2" message={errors.fee_account_code} />
                            </div>

                            <div>
                                <InputLabel value="Aktif di Cabang" />
                                <p className="mt-1 text-sm text-gray-500">
                                    Kosongkan semua centang = aktif di semua cabang.
                                </p>
                                <div className="mt-2 space-y-2">
                                    {outlets.map((outlet) => (
                                        <label key={outlet.id} className="flex items-center gap-2">
                                            <Checkbox
                                                checked={data.outlet_ids.includes(outlet.id)}
                                                onChange={() => toggleOutlet(outlet.id)}
                                            />
                                            <span className="text-sm text-gray-700">{outlet.name}</span>
                                        </label>
                                    ))}
                                </div>
                                <InputError className="mt-2" message={errors.outlet_ids} />
                            </div>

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
                            </div>

                            <label className="flex items-center gap-2">
                                <Checkbox
                                    checked={data.is_active}
                                    onChange={(e) => setData('is_active', e.target.checked)}
                                />
                                <span className="text-sm text-gray-700">Aktif (tampil di kasir)</span>
                            </label>

                            <div className="flex items-center gap-4">
                                <PrimaryButton disabled={processing}>Simpan</PrimaryButton>
                                <Link href={route('master.sales-channels.index')}>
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
