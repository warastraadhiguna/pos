<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashAccountService;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Metode pembayaran tambahan (mis. ShopeePay): master, penjualan (dibayar
 * pas, uang ke akun penampung), API aplikasi kasir, dan kompatibilitas
 * Tunai/QRIS yang tidak berubah.
 */
class PaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    private Account $saldoShopee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FoundationSeeder::class);
        $this->saldoShopee = app(CashAccountService::class)->createBankAccount('1-1150', 'Saldo ShopeePay');
    }

    private function actAsAdmin(): void
    {
        $role = Role::create(['name' => 'Test Role']);
        foreach (['master-data.manage', 'kasir.access', 'penjualan.view'] as $key) {
            $role->permissions()->attach(Permission::firstOrCreate(['key' => $key], ['label' => $key, 'group' => 'x'])->id);
        }
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    private function apiToken(): string
    {
        $user = User::factory()->create(['password' => bcrypt('secret1234')]);

        return $this->postJson('/api/v1/login', [
            'email' => $user->email, 'password' => 'secret1234', 'device_name' => 'HP',
        ])->json('token');
    }

    private function pushSale(string $token, string $method, ?string $uuid = null)
    {
        $product = Product::firstOrCreate(['name' => 'Kopi'], ['sell_price' => 12000]);

        return $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/sales', [
            'local_uuid' => $uuid ?? (string) Str::uuid(),
            'date' => now()->toDateString(),
            'payment_method' => $method,
            'cash_received' => 0,
            'change_amount' => 0,
            'lines' => [['product_id' => $product->id, 'qty' => 1, 'unit_price' => 12000]],
        ]);
    }

    public function test_master_creates_method_with_generated_code_and_rejects_kas_account(): void
    {
        $this->actAsAdmin();

        $this->post(route('master.payment-methods.store'), [
            'name' => 'ShopeePay', 'cash_account_code' => '1-1150', 'is_active' => true,
        ])->assertRedirect(route('master.payment-methods.index'));

        $method = PaymentMethod::firstOrFail();
        $this->assertSame('shopeepay', $method->code);
        $this->assertSame('1-1150', $method->cash_account_code);

        $this->post(route('master.payment-methods.store'), [
            'name' => 'GoPay', 'cash_account_code' => CashAccountService::DEFAULT_CODE,
        ])->assertSessionHasErrors('cash_account_code');

        // Nama yang sama dengan kode bawaan tidak pernah memakai kode bawaan.
        $this->post(route('master.payment-methods.store'), ['name' => 'QRIS', 'cash_account_code' => '1-1150']);
        $this->assertSame('qris_2', PaymentMethod::where('name', 'QRIS')->value('code'));

        $this->get(route('master.payment-methods.index'))
            ->assertInertia(fn ($page) => $page->has('paymentMethods', 2));
    }

    public function test_mobile_sale_with_extra_method_is_paid_exact_into_its_account(): void
    {
        PaymentMethod::create(['code' => 'shopeepay', 'name' => 'ShopeePay', 'cash_account_code' => '1-1150', 'is_active' => true]);
        $token = $this->apiToken();

        $this->pushSale($token, 'shopeepay')->assertCreated()->assertJsonPath('data.payment_method', 'shopeepay');

        $sale = Sale::firstOrFail();
        $this->assertSame('1-1150', $sale->cash_account_code);
        $this->assertEquals(12000, (float) $sale->cash_received, 'dibayar pas');
        $this->assertEquals(0, (float) $sale->change_amount);
        $this->assertEquals(12000, (float) JournalLine::where('account_id', $this->saldoShopee->id)->sum('debit'));
    }

    public function test_inactive_method_still_syncs_from_app_but_unknown_code_is_rejected(): void
    {
        PaymentMethod::create(['code' => 'shopeepay', 'name' => 'ShopeePay', 'cash_account_code' => '1-1150', 'is_active' => false]);
        $token = $this->apiToken();

        // Transaksi offline lama dengan metode yang kini nonaktif tetap diterima.
        $this->pushSale($token, 'shopeepay')->assertCreated();
        $this->pushSale($token, 'ovo')->assertStatus(422)->assertJsonValidationErrors('payment_method');
    }

    public function test_api_sync_meta_lists_active_methods_and_daily_summary_has_names(): void
    {
        PaymentMethod::create(['code' => 'shopeepay', 'name' => 'ShopeePay', 'cash_account_code' => '1-1150', 'is_active' => true]);
        PaymentMethod::create(['code' => 'gopay', 'name' => 'GoPay', 'cash_account_code' => '1-1150', 'is_active' => false]);
        $token = $this->apiToken();

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('meta.payment_methods', [['code' => 'shopeepay', 'name' => 'ShopeePay']])
            ->assertJsonPath('meta.qris_enabled', false);

        $this->pushSale($token, 'shopeepay')->assertCreated();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/dashboard/today')
            ->assertJsonPath('by_payment_method.0.payment_method', 'shopeepay')
            ->assertJsonPath('by_payment_method.0.name', 'ShopeePay');
    }

    public function test_cannot_delete_used_method_and_web_shares_labels(): void
    {
        $method = PaymentMethod::create(['code' => 'shopeepay', 'name' => 'ShopeePay', 'cash_account_code' => '1-1150', 'is_active' => true]);
        $this->pushSale($this->apiToken(), 'shopeepay')->assertCreated();
        $this->actAsAdmin();

        $this->delete(route('master.payment-methods.destroy', $method))->assertSessionHas('error');
        $this->assertNotNull($method->fresh());

        $this->get(route('kasir.index'))
            ->assertInertia(fn ($page) => $page
                ->where('paymentMethods.0.code', 'shopeepay')
                ->where('paymentMethodLabels.shopeepay', 'ShopeePay')
                ->where('paymentMethodLabels.cash', 'Tunai'));
    }
}
