<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Item;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Uom;
use App\Models\UomConversion;
use App\Models\User;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Konversi satuan tampil & bisa dikelola di Master > Ukuran.
 */
class UomConversionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FoundationSeeder::class);
        $role = Role::create(['name' => 'Test Role']);
        $role->permissions()->attach(
            Permission::firstOrCreate(['key' => 'master-data.manage'], ['label' => 'x', 'group' => 'x'])->id
        );
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    private function uom(string $code): Uom
    {
        return Uom::where('code', $code)->firstOrFail();
    }

    public function test_index_lists_seeded_conversions(): void
    {
        $this->get(route('master.uoms.index'))
            ->assertInertia(fn ($page) => $page
                ->has('conversions', 3)
                ->where('conversions.2.from_uom.code', 'LTR')
                ->where('conversions.2.to_uom.code', 'ML'));
    }

    public function test_store_update_and_reject_duplicates(): void
    {
        $dus = Uom::create(['code' => 'DUS', 'name' => 'Dus']);
        $pcs = $this->uom('PCS');

        $this->post(route('master.uom-conversions.store'), [
            'from_uom_id' => $dus->id, 'to_uom_id' => $pcs->id, 'factor' => 24,
        ])->assertRedirect(route('master.uoms.index'));

        $conversion = UomConversion::where('from_uom_id', $dus->id)->firstOrFail();
        $this->assertEquals(24, (float) $conversion->factor);

        // Dobel (juga arah kebalikannya) & ke satuan yang sama ditolak.
        $this->post(route('master.uom-conversions.store'), [
            'from_uom_id' => $pcs->id, 'to_uom_id' => $dus->id, 'factor' => 0.5,
        ])->assertSessionHasErrors('to_uom_id');
        $this->post(route('master.uom-conversions.store'), [
            'from_uom_id' => $pcs->id, 'to_uom_id' => $pcs->id, 'factor' => 1,
        ])->assertSessionHasErrors('to_uom_id');
        $this->post(route('master.uom-conversions.store'), [
            'from_uom_id' => $dus->id, 'to_uom_id' => $this->uom('GR')->id, 'factor' => 0,
        ])->assertSessionHasErrors('factor');

        $this->put(route('master.uom-conversions.update', $conversion), ['factor' => 12])
            ->assertRedirect(route('master.uoms.index'));
        $this->assertEquals(12, (float) $conversion->fresh()->factor);
    }

    public function test_cannot_delete_conversion_used_by_item_but_can_delete_unused(): void
    {
        $ltrToMl = UomConversion::where('from_uom_id', $this->uom('LTR')->id)->firstOrFail();
        Item::create([
            'sku' => 'UHT', 'name' => 'Susu UHT', 'costing_type' => 'stocked',
            'base_uom_id' => $this->uom('ML')->id, 'purchase_uom_id' => $this->uom('LTR')->id,
            'standard_cost' => 20, 'inventory_account_id' => Account::where('code', '1-1200')->value('id'),
        ]);

        $this->delete(route('master.uom-conversions.destroy', $ltrToMl))
            ->assertSessionHas('error');
        $this->assertNotNull($ltrToMl->fresh());

        $sakToGr = UomConversion::where('from_uom_id', $this->uom('SAK')->id)->firstOrFail();
        $this->delete(route('master.uom-conversions.destroy', $sakToGr))
            ->assertSessionHas('success');
        $this->assertNull($sakToGr->fresh());
    }
}
