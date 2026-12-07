<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CompanySetting;
use App\Models\Outlet;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\Role;
use App\Models\SalesChannel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BranchService;
use App\Services\CashAccountService;
use App\Services\SaleService;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kanal Penjualan: master, halaman harga, akun penampung per cabang, data
 * untuk kasir (web & aplikasi), filter riwayat, dan laporan per kanal.
 */
class SalesChannelAdminTest extends TestCase
{
    use RefreshDatabase;

    private string $feeCode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FoundationSeeder::class);
        app(CashAccountService::class)->createBankAccount('1-1150', 'Saldo ShopeePay');
        PaymentMethod::create(['code' => 'shopeefood', 'name' => 'ShopeeFood', 'cash_account_code' => '1-1150', 'is_active' => true]);
        $this->feeCode = Account::where('name', 'Biaya Platform Online')->value('code');

        $role = Role::create(['name' => 'Admin Test']);
        foreach (['master-data.manage', 'kasir.access', 'penjualan.view', 'laporan.view'] as $key) {
            $role->permissions()->attach(Permission::firstOrCreate(['key' => $key], ['label' => $key, 'group' => 'x'])->id);
        }
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'password' => bcrypt('secret1234')]));
    }

    private function makeChannel(): SalesChannel
    {
        $this->post(route('master.sales-channels.store'), [
            'name' => 'ShopeeFood', 'payment_method_code' => 'shopeefood', 'fee_account_code' => $this->feeCode, 'is_active' => true,
        ])->assertRedirect(route('master.sales-channels.index'));

        return SalesChannel::firstOrFail();
    }

    public function test_create_channel_and_save_prices_with_empty_meaning_not_sold(): void
    {
        $channel = $this->makeChannel();
        $this->assertSame('shopeefood', $channel->code);

        $kopi = Product::create(['name' => 'Kopi', 'sell_price' => 9500]);
        $teh = Product::create(['name' => 'Teh', 'sell_price' => 3000]);

        $this->put(route('master.sales-channels.prices.update', $channel), [
            'prices' => [$kopi->id => 12350, $teh->id => 4000],
        ])->assertRedirect(route('master.sales-channels.prices', $channel));
        $this->assertSame(2, ProductChannelPrice::count());

        // Dikosongkan = tidak dijual lagi di kanal ini.
        $this->put(route('master.sales-channels.prices.update', $channel), [
            'prices' => [$kopi->id => 12350, $teh->id => null],
        ]);
        $this->assertSame([$kopi->id], ProductChannelPrice::pluck('product_id')->all());

        $this->get(route('master.sales-channels.prices', $channel))
            ->assertInertia(fn ($page) => $page->has('products', 2));

        $this->post(route('master.sales-channels.store'), [
            'name' => 'GoFood', 'payment_method_code' => 'tidak_ada', 'fee_account_code' => $this->feeCode,
        ])->assertSessionHasErrors('payment_method_code');
    }

    public function test_payment_method_outlet_account_override_saved_from_form(): void
    {
        $cabang = app(BranchService::class)->createOutlet(['name' => 'Cabang 2', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false]);
        app(CashAccountService::class)->createBankAccount('1-1151', 'Saldo ShopeePay Cabang 2');
        $method = PaymentMethod::firstOrFail();

        $this->put(route('master.payment-methods.update', $method), [
            'name' => 'ShopeeFood', 'cash_account_code' => '1-1150', 'is_active' => true,
            'outlet_accounts' => [$cabang->id => '1-1151'],
        ])->assertRedirect(route('master.payment-methods.index'));

        $this->assertSame('1-1151', $method->accountCodeForOutlet($cabang->id));
        $this->assertSame('1-1150', $method->accountCodeForOutlet(Outlet::where('is_headquarters', true)->value('id')));

        $this->put(route('master.payment-methods.update', $method), [
            'name' => 'ShopeeFood', 'cash_account_code' => '1-1150',
            'outlet_accounts' => [$cabang->id => CashAccountService::DEFAULT_CODE],
        ])->assertSessionHasErrors("outlet_accounts.{$cabang->id}");
    }

    public function test_channel_restricted_to_other_branch_is_hidden_from_kasir_and_app(): void
    {
        $channel = $this->makeChannel();
        $kopi = Product::create(['name' => 'Kopi', 'sell_price' => 9500]);
        $channel->prices()->create(['product_id' => $kopi->id, 'price' => 12350]);

        $this->get(route('kasir.index'))->assertInertia(fn ($page) => $page
            ->has('salesChannels', 1)
            ->where('salesChannels.0.name', 'ShopeeFood')
            ->where("salesChannels.0.prices.{$kopi->id}", fn ($v) => (float) $v === 12350.0));

        // API aplikasi kasir memakai token Bearer perangkat, bukan sesi web.
        $webUser = auth()->user();
        auth()->guard('web')->logout();
        $token = $this->postJson('/api/v1/login', ['email' => $webUser->email, 'password' => 'secret1234', 'device_name' => 'HP'])->json('token');
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('meta.sales_channels.0.code', 'shopeefood');
        $this->actingAs($webUser);

        CompanySetting::current()->update(['multi_branch_enabled' => true]);
        $cabang = app(BranchService::class)->createOutlet(['name' => 'Cabang 2', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false]);
        $channel->outlets()->sync([$cabang->id]);

        $this->get(route('kasir.index'))->assertInertia(fn ($page) => $page->has('salesChannels', 0));
    }

    public function test_history_filter_and_sales_report_by_channel(): void
    {
        $channel = $this->makeChannel();
        $kopi = Product::create(['name' => 'Kopi', 'sell_price' => 9500]);
        $channel->prices()->create(['product_id' => $kopi->id, 'price' => 12350]);
        $sales = app(SaleService::class);
        $base = ['outlet_id' => Outlet::first()->id, 'warehouse_id' => Warehouse::first()->id, 'date' => now()->toDateString()];

        $sales->createSale($base + ['lines' => [['product_id' => $kopi->id, 'qty' => 1, 'unit_price' => 9500]]]);
        $sales->createSale($base + [
            'sales_channel_id' => $channel->id, 'channel_order_ref' => 'SF-77',
            'lines' => [['product_id' => $kopi->id, 'qty' => 1, 'unit_price' => 12350, 'store_unit_price' => 9500]],
        ]);

        $today = now()->toDateString();
        $this->get(route('penjualan.index', ['date_from' => $today, 'date_to' => $today, 'sales_channel' => $channel->id]))
            ->assertInertia(fn ($page) => $page
                ->has('sales', 1)
                ->where('sales.0.channel_order_ref', 'SF-77')
                ->where('summary.platform_fee', fn ($v) => (float) $v === 2850.0));
        $this->get(route('penjualan.index', ['date_from' => $today, 'date_to' => $today, 'sales_channel' => 'toko']))
            ->assertInertia(fn ($page) => $page->has('sales', 1));
        $this->get(route('penjualan.index', ['date_from' => $today, 'date_to' => $today, 'search' => 'SF-77']))
            ->assertInertia(fn ($page) => $page->has('sales', 1));

        $byChannel = app(\App\Services\SalesReportService::class)->salesByChannel($today, $today);
        $this->assertSame('Toko', $byChannel[0]['channel']);
        $this->assertSame('ShopeeFood', $byChannel[1]['channel']);
        $this->assertEquals(12350, (float) $byChannel[1]['gross']);
        $this->assertEquals(9500, (float) $byChannel[1]['received']);
    }
}
