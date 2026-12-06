<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Item;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tombol "Duplicate" di Master > Produk: salinan "<nama> - Copy" dengan
 * harga, BOM (item yang sama), variasi + BOM-nya; tanpa barcode.
 */
class ProductDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicates_product_with_bom_and_variations(): void
    {
        Storage::fake('public');
        $this->seed(FoundationSeeder::class);
        $role = Role::create(['name' => 'Test Role']);
        $role->permissions()->attach(
            Permission::firstOrCreate(['key' => 'master-data.manage'], ['label' => 'x', 'group' => 'x'])->id
        );
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $ml = Uom::where('code', 'ML')->firstOrFail();
        $pcs = Uom::where('code', 'PCS')->firstOrFail();
        $account = Account::where('code', '1-1200')->value('id');
        $sirup = Item::create(['sku' => 'SRP', 'name' => 'Sirup', 'costing_type' => 'stocked', 'base_uom_id' => $ml->id, 'purchase_uom_id' => $ml->id, 'standard_cost' => 40, 'inventory_account_id' => $account]);
        $cup = Item::create(['sku' => 'CUP', 'name' => 'Cup', 'costing_type' => 'stocked', 'base_uom_id' => $pcs->id, 'purchase_uom_id' => $pcs->id, 'standard_cost' => 800, 'inventory_account_id' => $account]);
        $category = ProductCategory::create(['name' => 'Coffee']);

        $original = Product::create([
            'name' => 'Signature Lay', 'barcode' => '899123', 'sell_price' => 9500,
            'product_category_id' => $category->id, 'is_active' => true,
        ]);
        $original->components()->create(['item_id' => $sirup->id, 'qty' => 20, 'uom_id' => $ml->id]);
        $variation = $original->variations()->create(['name' => 'Bawa Pulang', 'additional_price' => 1000, 'is_active' => true]);
        $variation->components()->create(['item_id' => $cup->id, 'qty' => 1, 'uom_id' => $pcs->id]);

        $response = $this->post(route('master.products.duplicate', $original));

        $copy = Product::where('name', 'Signature Lay - Copy')->firstOrFail();
        $response->assertRedirect(route('master.products.edit', $copy));

        $this->assertNotSame($original->id, $copy->id);
        $this->assertEquals(9500, (float) $copy->sell_price);
        $this->assertSame($category->id, $copy->product_category_id);
        $this->assertTrue($copy->is_active);
        $this->assertNull($copy->barcode, 'barcode unik, tidak ikut disalin');

        $this->assertCount(1, $copy->components);
        $this->assertSame($sirup->id, $copy->components->first()->item_id, 'item yang sama, tidak digandakan');
        $this->assertEquals(20, (float) $copy->components->first()->qty);

        $copyVariation = $copy->variations()->with('components')->firstOrFail();
        $this->assertSame('Bawa Pulang', $copyVariation->name);
        $this->assertEquals(1000, (float) $copyVariation->additional_price);
        $this->assertSame($cup->id, $copyVariation->components->first()->item_id);

        // Produk asli tidak berubah.
        $this->assertSame('899123', $original->fresh()->barcode);
        $this->assertCount(1, $original->fresh()->components);
        $this->assertSame(2, Item::count(), 'tidak ada item baru');
    }

    public function test_bulk_duplicate_copies_every_selected_product(): void
    {
        $this->seed(FoundationSeeder::class);
        $role = Role::create(['name' => 'Test Role']);
        $role->permissions()->attach(
            Permission::firstOrCreate(['key' => 'master-data.manage'], ['label' => 'x', 'group' => 'x'])->id
        );
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $pcs = Uom::where('code', 'PCS')->firstOrFail();
        $cup = Item::create(['sku' => 'CUP', 'name' => 'Cup', 'costing_type' => 'stocked', 'base_uom_id' => $pcs->id, 'purchase_uom_id' => $pcs->id, 'standard_cost' => 800, 'inventory_account_id' => Account::where('code', '1-1200')->value('id')]);
        $a = Product::create(['name' => 'Americano', 'sell_price' => 5000]);
        $a->components()->create(['item_id' => $cup->id, 'qty' => 1, 'uom_id' => $pcs->id]);
        $b = Product::create(['name' => 'Latte', 'sell_price' => 12000]);
        $notSelected = Product::create(['name' => 'Teh', 'sell_price' => 4000]);

        $this->from(route('master.products.index'))
            ->post(route('master.products.bulk-duplicate'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect(route('master.products.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('products', ['name' => 'Americano - Copy', 'sell_price' => 5000]);
        $this->assertDatabaseHas('products', ['name' => 'Latte - Copy', 'sell_price' => 12000]);
        $this->assertDatabaseMissing('products', ['name' => 'Teh - Copy']);
        $this->assertCount(1, Product::where('name', 'Americano - Copy')->firstOrFail()->components);
        $this->assertSame(5, Product::count());

        $this->post(route('master.products.bulk-duplicate'), ['ids' => []])
            ->assertSessionHasErrors('ids');
    }
}
