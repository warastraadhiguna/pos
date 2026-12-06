<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BranchService;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Form Pembelian: gudang PUSAT selalu pertama (= pilihan default), walau
 * nama gudang cabang lebih dulu secara abjad -- supaya stok pembelian
 * tidak tak sengaja masuk ke cabang (pembelian terpusat).
 */
class PurchaseOrderWarehouseDefaultTest extends TestCase
{
    use RefreshDatabase;

    public function test_headquarters_warehouse_is_listed_first_with_branch_info(): void
    {
        $this->seed(FoundationSeeder::class);
        CompanySetting::current()->update(['multi_branch_enabled' => true]);
        $cabang = app(BranchService::class)->createOutlet([
            'name' => 'Cabang Hasanudin', 'code' => null, 'address' => null, 'is_active' => true, 'is_headquarters' => false,
        ]);
        // Nama gudang cabang sengaja lebih dulu secara abjad dari "Gudang Utama".
        Warehouse::where('outlet_id', $cabang->id)->update(['name' => 'Gudang Aaa Cabang']);

        $role = Role::create(['name' => 'Test Role']);
        $role->permissions()->attach(
            Permission::firstOrCreate(['key' => 'pembelian.manage'], ['label' => 'x', 'group' => 'x'])->id
        );
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $this->get(route('pembelian.purchase-orders.create'))
            ->assertInertia(fn ($page) => $page
                ->where('multiBranchEnabled', true)
                ->has('warehouses', 2)
                ->where('warehouses.0.name', 'Gudang Utama')
                ->where('warehouses.0.is_headquarters', fn ($v) => (bool) $v === true)
                ->where('warehouses.1.name', 'Gudang Aaa Cabang')
                ->where('warehouses.1.outlet_name', 'Cabang Hasanudin'));
    }
}
