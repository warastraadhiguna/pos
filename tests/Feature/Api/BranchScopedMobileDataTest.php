<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\CompanySetting;
use App\Models\Device;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BranchService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Aplikasi kasir cabang: stok di tombol produk, Dashboard/Ringkasan
 * Harian, dan Laporan memakai cabang PERANGKAT saat Multi-Cabang aktif;
 * semua cabang (perilaku lama) saat mati.
 */
class BranchScopedMobileDataTest extends TestCase
{
    use RefreshDatabase;

    private Outlet $pusat;

    private Warehouse $pusatWarehouse;

    private Outlet $cabang;

    private Warehouse $cabangWarehouse;

    private Product $product;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed(FoundationSeeder::class);
        CompanySetting::current()->update(['multi_branch_enabled' => true]);

        $this->pusat = Outlet::first();
        $this->pusatWarehouse = Warehouse::first();
        $this->cabang = app(BranchService::class)->createOutlet([
            'name' => 'Cabang 2', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false,
        ]);
        $this->cabangWarehouse = Warehouse::where('outlet_id', $this->cabang->id)->firstOrFail();

        $pcs = Uom::where('code', 'PCS')->firstOrFail();
        $item = Item::create([
            'sku' => 'CUP', 'name' => 'Cup', 'costing_type' => 'stocked',
            'base_uom_id' => $pcs->id, 'purchase_uom_id' => $pcs->id, 'standard_cost' => 800,
            'inventory_account_id' => Account::where('code', '1-1200')->value('id'),
        ]);
        $this->product = Product::create(['name' => 'Kopi', 'sell_price' => 10000]);
        ProductComponent::create(['product_id' => $this->product->id, 'item_id' => $item->id, 'qty' => 1, 'uom_id' => $pcs->id]);

        $inventory = app(InventoryService::class);
        $inventory->recordInbound($item, $this->pusatWarehouse, '50', '800', $this->pusat, '2026-12-01');
        $inventory->recordInbound($item, $this->cabangWarehouse, '8', '800', $this->cabang, '2026-12-01');

        // Penjualan hari ini: 2 di pusat, 1 di cabang.
        $this->sale($this->pusat, $this->pusatWarehouse, 10000);
        $this->sale($this->pusat, $this->pusatWarehouse, 10000);
        $this->sale($this->cabang, $this->cabangWarehouse, 10000);

        $this->token = $this->loginWithDeviceAt($this->cabang);
    }

    private function sale(Outlet $outlet, Warehouse $warehouse, int $price): void
    {
        app(SaleService::class)->createSale([
            'outlet_id' => $outlet->id,
            'warehouse_id' => $warehouse->id,
            'date' => '2026-12-03',
            'lines' => [['product_id' => $this->product->id, 'qty' => 1, 'unit_price' => $price]],
        ]);
    }

    private function loginWithDeviceAt(Outlet $outlet): string
    {
        $user = User::factory()->create(['password' => bcrypt('secret1234')]);
        Device::create(['device_id' => 'hp-cabang', 'status' => Device::STATUS_APPROVED, 'outlet_id' => $outlet->id]);

        return $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'secret1234',
            'device_id' => 'hp-cabang',
        ])->assertOk()->json('token');
    }

    private function api(string $uri)
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}")->getJson($uri);
    }

    public function test_product_stock_uses_the_device_branch_warehouse(): void
    {
        // Cabang: 8 masuk - 1 terjual = 7 (bukan stok pusat 48).
        $this->api('/api/v1/products/stock')
            ->assertOk()
            ->assertJsonPath('data.0.product_id', $this->product->id)
            ->assertJsonPath('data.0.producible_qty', 7);
    }

    public function test_dashboard_and_report_only_count_the_device_branch(): void
    {
        $dashboard = $this->api('/api/v1/dashboard/today')->assertOk();
        $dashboard->assertJsonPath('transaction_count_today', 1);
        $this->assertEquals(10000, (float) $dashboard->json('omzet_today'));
        $dashboard->assertJsonPath('by_payment_method.0.count', 1);

        $report = $this->api('/api/v1/reports/sales?start=2026-12-01&end=2026-12-31')->assertOk();
        $report->assertJsonPath('totals.transaction_count', 1);
    }

    public function test_multi_branch_disabled_keeps_old_behaviour_all_branches_and_headquarters_stock(): void
    {
        CompanySetting::current()->update(['multi_branch_enabled' => false]);

        $this->api('/api/v1/dashboard/today')->assertJsonPath('transaction_count_today', 3);
        $this->api('/api/v1/products/stock')->assertJsonPath('data.0.producible_qty', 48);
    }
}
