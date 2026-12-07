<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Services\CashAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Master > Metode Pembayaran -- metode TAMBAHAN non-tunai (ShopeePay,
 * GoPay, Transfer, dsb). Tunai & QRIS bawaan, hanya ditampilkan (QRIS
 * tetap diatur di Pengaturan).
 */
class PaymentMethodController extends Controller
{
    public function __construct(private readonly CashAccountService $cashAccounts) {}

    public function index(): Response
    {
        $setting = CompanySetting::current();

        return Inertia::render('Master/PaymentMethods/Index', [
            'paymentMethods' => PaymentMethod::query()->ordered()->get(),
            'qris' => [
                'enabled' => (bool) $setting->qris_enabled,
                'cash_account_code' => $setting->qris_cash_account_code,
            ],
            'accountNames' => collect($this->cashAccounts->selectableCashAccounts())->pluck('name', 'code'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Master/PaymentMethods/Form', [
            'paymentMethod' => null,
            'bankAccounts' => $this->bankAccountOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['code'] = $this->uniqueCode($data['name']);

        PaymentMethod::create($data);

        return Redirect::route('master.payment-methods.index')->with('success', 'Metode pembayaran berhasil ditambahkan.');
    }

    public function edit(PaymentMethod $paymentMethod): Response
    {
        return Inertia::render('Master/PaymentMethods/Form', [
            'paymentMethod' => $paymentMethod,
            'bankAccounts' => $this->bankAccountOptions(),
        ]);
    }

    public function update(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        // `code` TIDAK pernah berubah -- sudah tersimpan di transaksi lama.
        $paymentMethod->update($this->validated($request));

        return Redirect::route('master.payment-methods.index')->with('success', 'Metode pembayaran berhasil diperbarui.');
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        if (Sale::where('payment_method', $paymentMethod->code)->exists()) {
            return Redirect::route('master.payment-methods.index')->with(
                'error',
                "Metode \"{$paymentMethod->name}\" sudah dipakai di transaksi -- nonaktifkan saja, jangan dihapus.",
            );
        }

        $paymentMethod->delete();

        return Redirect::route('master.payment-methods.index')->with('success', 'Metode pembayaran berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'cash_account_code' => [
                'required',
                'string',
                'max:20',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === CashAccountService::DEFAULT_CODE) {
                        $fail('Akun penampung tidak boleh akun Kas (laci) -- pilih akun Bank/saldo.');

                        return;
                    }
                    try {
                        $this->cashAccounts->assertValidCashAccount((string) $value);
                    } catch (InvalidArgumentException $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.required' => 'Nama metode wajib diisi.',
            'cash_account_code.required' => 'Pilih akun penampung.',
        ]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    /**
     * Kode stabil dari nama (mis. "ShopeePay" -> "shopeepay"), tidak pernah
     * bentrok dengan kode bawaan atau metode lain.
     */
    private function uniqueCode(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'metode';
        $code = $base;
        $i = 2;
        while (in_array($code, PaymentMethod::BUILT_IN_CODES, true) || PaymentMethod::where('code', $code)->exists()) {
            $code = "{$base}_{$i}";
            $i++;
        }

        return Str::limit($code, 50, '');
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    private function bankAccountOptions(): array
    {
        return collect($this->cashAccounts->selectableBankAccounts())
            ->map(fn ($account) => ['code' => $account->code, 'name' => $account->name])
            ->values()
            ->all();
    }
}
