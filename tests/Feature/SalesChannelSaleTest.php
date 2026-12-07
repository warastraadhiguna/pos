<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CompanySetting;
use App\Models\JournalLine;
use App\Models\Outlet;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BranchService;
use App\Services\CashAccountService;
use App\Services\SaleService;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kanal Penjualan (ShopeeFood): nota memakai harga kanal, bagian platform
 * = selisih harga kanal - harga toko -> beban "Biaya Platform Online", yang
 * masuk ke Saldo ShopeePay = harga toko.
 */
class SalesChannelSaleTest extends TestCase
{
    use RefreshDatabase;

    private SalesChannel $shopee;

    private Product $signature;

    private Product $teh;

    private Account $saldo;

    private Account $fee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FoundationSeeder::class);
        $this->saldo = app(CashAccountService::class)->createBankAccount('1-1150', 'Saldo ShopeePay');
        $this->fee = Account::where('name', 'Biaya Platform Online')->firstOrFail();
        PaymentMethod::create(['code' => 'shopeefood', 'name' => 'ShopeeFood', 'cash_account_code' => '1-1150', 'is_active' => true]);
        $this->shopee = SalesChannel::create([
            'code' => 'shopeefood', 'name' => 'ShopeeFood', 'payment_method_code' => 'shopeefood',
            'fee_account_code' => $this->fee->code, 'is_active' => true,
        ]);
        $this->signature = Product::create(['name' => 'Signature Lay', 'sell_price' => 9500]);
        $this->teh = Product::create(['name' => 'Original Tea', 'sell_price' => 3000]);
        $this->shopee->prices()->create(['product_id' => $this->signature->id, 'price' => 12350]);
        $this->shopee->prices()->create(['product_id' => $this->teh->id, 'price' => 4000]);
    }

    private function token(): string
    {
        $user = User::factory()->create(['password' => bcrypt('secret1234')]);

        return $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'secret1234', 'device_name' => 'HP'])->json('token');
    }

    private function push(array $overrides = [], ?array $lines = null)
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token())->postJson('/api/v1/sales', array_merge([
            'local_uuid' => (string) Str::uuid(),
            'date' => now()->toDateString(),
            'payment_method' => 'cash',
            'cash_received' => 0,
            'change_amount' => 0,
            'sales_channel_id' => $this->shopee->id,
            'channel_order_ref' => 'SF-123',
            'lines' => $lines ?? [
                ['product_id' => $this->signature->id, 'qty' => 1, 'unit_price' => 12350, 'store_unit_price' => 9500],
                ['product_id' => $this->teh->id, 'qty' => 1, 'unit_price' => 4000, 'store_unit_price' => 3000],
            ],
        ], $overrides));
    }

    private function debit(Account $account): float
    {
        return (float) JournalLine::where('account_id', $account->id)->sum('debit')
            - (float) JournalLine::where('account_id', $account->id)->sum('credit');
    }

    public function test_channel_sale_records_gross_price_and_platform_share(): void
    {
        $this->push()->assertCreated();

        $sale = Sale::firstOrFail();
        $this->assertSame('shopeefood', $sale->payment_method, 'metode bayar dipaksa milik kanal');
        $this->assertSame($this->shopee->id, $sale->sales_channel_id);
        $this->assertSame('SF-123', $sale->channel_order_ref);
        $this->assertEquals(16350, (float) $sale->grand_total, 'nota = harga kanal');
        $this->assertEquals(3850, (float) $sale->platform_fee_total);
        $this->assertSame('1-1150', $sale->cash_account_code);

        $this->assertEquals(12500, $this->debit($this->saldo), 'yang cair = harga toko');
        $this->assertEquals(3850, $this->debit($this->fee), 'bagian Shopee');
        $penjualan = Account::where('code', '4-1000')->firstOrFail();
        $this->assertEquals(-16350, $this->debit($penjualan));
        $this->assertEquals(9500, (float) $sale->lines()->where('product_id', $this->signature->id)->value('store_unit_price'));
    }

    public function test_store_price_falls_back_to_current_prices_when_not_sent(): void
    {
        $this->push([], [
            ['product_id' => $this->teh->id, 'qty' => 2, 'unit_price' => 4000],
        ])->assertCreated();

        $this->assertEquals(2000, (float) Sale::firstOrFail()->platform_fee_total);
        $this->assertEquals(6000, $this->debit($this->saldo));
    }

    public function test_order_ref_is_required_and_discount_rejected(): void
    {
        $this->push(['channel_order_ref' => ''])->assertStatus(422);
        $this->assertSame(0, Sale::count());

        CompanySetting::current()->update(['discount_enabled' => true]);
        $this->push(['discount_type' => 'amount', 'discount_value' => 1000])->assertStatus(422);
        $this->assertSame(0, Sale::count());
    }

    public function test_payment_method_account_can_be_overridden_per_branch(): void
    {
        CompanySetting::current()->update(['multi_branch_enabled' => true]);
        $cabang = app(BranchService::class)->createOutlet([
            'name' => 'Cabang 2', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false,
        ]);
        app(CashAccountService::class)->createBankAccount('1-1151', 'Saldo ShopeePay Cabang 2');
        PaymentMethod::where('code', 'shopeefood')->firstOrFail()
            ->outletAccounts()->create(['outlet_id' => $cabang->id, 'cash_account_code' => '1-1151']);

        $sale = app(SaleService::class)->createSale([
            'outlet_id' => $cabang->id,
            'warehouse_id' => Warehouse::where('outlet_id', $cabang->id)->value('id'),
            'date' => now()->toDateString(),
            'sales_channel_id' => $this->shopee->id,
            'channel_order_ref' => 'SF-9',
            'lines' => [['product_id' => $this->teh->id, 'qty' => 1, 'unit_price' => 4000, 'store_unit_price' => 3000]],
        ]);

        $this->assertSame('1-1151', $sale->cash_account_code);
    }

    public function test_web_kasir_rejects_unpriced_product_and_channel_not_at_this_branch(): void
    {
        $role = Role::create(['name' => 'Kasir Test']);
        $role->permissions()->attach(Permission::firstOrCreate(['key' => 'kasir.access'], ['label' => 'x', 'group' => 'x'])->id);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $kopi = Product::create(['name' => 'Kopi Tanpa Harga Shopee', 'sell_price' => 5000]);

        $payload = fn (Product $product, int $price) => [
            'payment_method' => 'cash', 'cash_received' => $price, 'change_amount' => 0,
            'sales_channel_id' => $this->shopee->id, 'channel_order_ref' => 'SF-1',
            'lines' => [['product_id' => $product->id, 'qty' => 1, 'unit_price' => $price]],
        ];

        $this->post(route('kasir.store'), $payload($kopi, 5000))->assertSessionHas('error');
        $this->assertSame(0, Sale::count());

        $this->shopee->outlets()->attach(
            app(BranchService::class)->createOutlet(['name' => 'Cabang Lain', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false])->id
        );
        $this->post(route('kasir.store'), $payload($this->teh, 4000))->assertSessionHas('error');
        $this->assertSame(0, Sale::count());

        $this->shopee->outlets()->attach(Outlet::where('is_headquarters', true)->value('id'));
        $this->post(route('kasir.store'), $payload($this->teh, 4000))->assertSessionHas('success');
        $this->assertEquals(1000, (float) Sale::firstOrFail()->platform_fee_total);
    }

    public function test_void_reverses_platform_share_too(): void
    {
        $this->push()->assertCreated();
        app(SaleService::class)->voidSale(Sale::firstOrFail(), 'Salah input', null);

        $this->assertEquals(0, $this->debit($this->saldo));
        $this->assertEquals(0, $this->debit($this->fee));
    }
}
