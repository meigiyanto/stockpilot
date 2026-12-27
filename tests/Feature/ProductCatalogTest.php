<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_workspace_owner_can_create_a_category(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();

        $response = $this->actingAs($owner)->post(route('workspaces.categories.store', $tenant->slug), [
            'name' => 'Beverages',
            'description' => 'Drinks and beverages',
            'status' => 'active',
        ]);

        $response->assertRedirect(route('workspaces.categories.index', $tenant->slug));
        $this->assertDatabaseHas('categories', ['tenant_id' => $tenant->id, 'name' => 'Beverages']);
    }

    public function test_category_names_must_be_unique_within_a_workspace(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        Category::factory()->for($tenant)->create(['name' => 'Beverages']);

        $response = $this->actingAs($owner)->post(route('workspaces.categories.store', $tenant->slug), [
            'name' => 'Beverages',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_a_category_with_products_cannot_be_deleted(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $category = Category::factory()->for($tenant)->create();
        $unit = Unit::factory()->for($tenant)->create();
        Product::factory()->forTenant($tenant)->create(['category_id' => $category->id, 'unit_id' => $unit->id]);

        $response = $this->actingAs($owner)->delete(route('workspaces.categories.destroy', [$tenant->slug, $category->id]));

        $response->assertUnprocessable();
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_a_workspace_owner_can_create_a_unit(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();

        $response = $this->actingAs($owner)->post(route('workspaces.units.store', $tenant->slug), [
            'name' => 'Kilogram',
            'code' => 'KG',
            'symbol' => 'kg',
            'decimal_places' => 3,
            'status' => 'active',
        ]);

        $response->assertRedirect(route('workspaces.units.index', $tenant->slug));
        $this->assertDatabaseHas('units', ['tenant_id' => $tenant->id, 'code' => 'KG', 'decimal_places' => 3]);
    }

    public function test_a_unit_assigned_to_a_product_cannot_be_deleted(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $unit = Unit::factory()->for($tenant)->create();
        Product::factory()->forTenant($tenant)->create(['unit_id' => $unit->id]);

        $response = $this->actingAs($owner)->delete(route('workspaces.units.destroy', [$tenant->slug, $unit->id]));

        $response->assertUnprocessable();
        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    public function test_a_workspace_owner_can_create_a_product(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $category = Category::factory()->for($tenant)->create();
        $unit = Unit::factory()->for($tenant)->create();

        $response = $this->actingAs($owner)->post(route('workspaces.products.store', $tenant->slug), [
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'sku' => 'DRINK-001',
            'barcode' => '1234567890123',
            'name' => 'Mineral Water',
            'description' => 'Bottled drinking water',
            'cost_price' => 2500,
            'selling_price' => 4000,
            'reorder_level' => 0,
            'track_inventory' => 1,
            'status' => 'active',
        ]);

        $response->assertRedirect(route('workspaces.products.index', $tenant->slug));
        $this->assertDatabaseHas('products', [
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'sku' => 'DRINK-001',
            'selling_price' => 4000,
        ]);
    }

    public function test_products_cannot_reference_another_tenants_category_or_unit(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $otherTenant = Tenant::factory()->create();
        $category = Category::factory()->for($otherTenant)->create();
        $unit = Unit::factory()->for($otherTenant)->create();

        $response = $this->actingAs($owner)->post(route('workspaces.products.store', $tenant->slug), [
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'sku' => 'FOREIGN-001',
            'name' => 'Foreign Product',
            'cost_price' => 0,
            'selling_price' => 1000,
            'track_inventory' => 1,
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors(['category_id', 'unit_id']);
        $this->assertDatabaseMissing('products', ['tenant_id' => $tenant->id, 'sku' => 'FOREIGN-001']);
    }

    public function test_product_skus_and_barcodes_must_be_unique_within_a_workspace(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $unit = Unit::factory()->for($tenant)->create();
        Product::factory()->forTenant($tenant)->create([
            'sku' => 'DUPLICATE-01',
            'barcode' => '987654321',
            'unit_id' => $unit->id,
        ]);

        $response = $this->actingAs($owner)->post(route('workspaces.products.store', $tenant->slug), [
            'unit_id' => $unit->id,
            'sku' => 'DUPLICATE-01',
            'barcode' => '987654321',
            'name' => 'Duplicate Product',
            'cost_price' => 0,
            'selling_price' => 1000,
            'track_inventory' => 1,
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors(['sku', 'barcode']);
    }

    public function test_a_regular_member_can_view_but_not_manage_the_product_catalog(): void
    {
        $member = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($member, ['role' => 'member']);

        $this->actingAs($member)
            ->get(route('workspaces.products.index', $tenant->slug))
            ->assertOk();

        $this->actingAs($member)
            ->post(route('workspaces.products.store', $tenant->slug), [])
            ->assertForbidden();
    }

    public function test_a_workspace_owner_cannot_open_a_product_from_another_tenant(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $otherTenant = Tenant::factory()->create();
        $unit = Unit::factory()->for($otherTenant)->create();
        $product = Product::factory()->forTenant($otherTenant)->create(['unit_id' => $unit->id]);

        $response = $this->actingAs($owner)->get(route('workspaces.products.edit', [$tenant->slug, $product->id]));

        $response->assertNotFound();
    }

    public function test_the_database_rejects_a_product_linked_to_another_tenants_unit(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $unit = Unit::factory()->for($otherTenant)->create();

        $this->expectException(QueryException::class);

        Product::create([
            'tenant_id' => $tenant->id,
            'unit_id' => $unit->id,
            'sku' => 'INVALID-001',
            'name' => 'Invalid Product',
            'cost_price' => 0,
            'selling_price' => 0,
        ]);
    }

    private function ownerAndTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        return [$owner, $tenant];
    }
}
