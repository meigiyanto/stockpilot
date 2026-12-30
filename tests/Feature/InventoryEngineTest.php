<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventoryEngineTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function inventoryContext(string $role = 'owner'): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $product = Product::factory()->forTenant($tenant)->create(['track_inventory' => true]);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => $role]);

        return compact('tenant', 'warehouse', 'product', 'actor');
    }

    public function test_a_workspace_owner_can_view_inventory_and_record_a_stock_adjustment(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        $this->actingAs($actor)->get(route('workspaces.inventory.index', $tenant->slug))->assertOk();
        $response = $this->actingAs($actor)->post(route('workspaces.inventory.adjust', $tenant->slug), [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $warehouse->locations()->where('code', 'DEFAULT')->value('id'),
            'direction' => 'in',
            'quantity' => 8,
            'unit_cost' => 12500,
            'reference' => 'OPENING-001',
        ]);

        $response->assertRedirect(route('workspaces.inventory.index', $tenant->slug));
        $this->assertDatabaseHas('inventory_stocks', ['tenant_id' => $tenant->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 8]);
        $adjustment = StockAdjustment::query()->sole();
        $this->assertSame('posted', $adjustment->status);
        $this->assertSame('OPENING-001', $adjustment->external_reference);
        $this->assertDatabaseHas('stock_movements', [
            'reference' => $adjustment->adjustment_number,
            'reason' => 'adjustment',
            'direction' => 'in',
        ]);
    }

    public function test_a_regular_workspace_member_can_access_inventory_adjustments(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext('member');

        $this->actingAs($actor)->get(route('workspaces.inventory.index', $tenant->slug))->assertOk();
        $response = $this->actingAs($actor)->post(route('workspaces.inventory.adjust', $tenant->slug), [
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $warehouse->locations()->where('code', 'DEFAULT')->value('id'),
            'direction' => 'in',
            'quantity' => 8,
            'unit_cost' => 12500,
            'reference' => 'MEMBER-OPENING-001',
        ]);

        $response->assertRedirect(route('workspaces.inventory.index', $tenant->slug));
        $this->assertDatabaseHas('inventory_stocks', ['tenant_id' => $tenant->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 8]);
    }

    public function test_receiving_stock_updates_balance_and_creates_ledger_entry(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        $movement = app(InventoryService::class)->receive($tenant, $product, $warehouse, 12.5, $actor, 'receipt', 15000);

        $this->assertDatabaseHas('inventory_stocks', ['tenant_id' => $tenant->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 12.5]);
        $this->assertSame('0.0000', $movement->quantity_before);
        $this->assertSame('12.5000', $movement->quantity_after);
        $this->assertSame('in', $movement->direction);
    }

    public function test_issuing_stock_reduces_balance_and_records_before_and_after_quantities(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        $service = app(InventoryService::class);
        $service->receive($tenant, $product, $warehouse, 20, $actor);
        $movement = $service->issue($tenant, $product, $warehouse, 7.25, $actor);

        $this->assertDatabaseHas('inventory_stocks', ['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 12.75]);
        $this->assertSame('20.0000', $movement->quantity_before);
        $this->assertSame('12.7500', $movement->quantity_after);
        $this->assertSame('out', $movement->direction);
    }

    public function test_stock_issue_cannot_reduce_balance_below_zero(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        $service = app(InventoryService::class);
        $service->receive($tenant, $product, $warehouse, 3, $actor);

        try {
            $service->issue($tenant, $product, $warehouse, 4, $actor);
            $this->fail('An issue larger than available stock should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('inventory_stocks', ['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 3]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_zero_or_negative_movement_quantity_is_rejected(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        $this->expectException(ValidationException::class);
        app(InventoryService::class)->receive($tenant, $product, $warehouse, 0, $actor);
    }

    public function test_inventory_cannot_be_changed_for_a_product_that_does_not_track_stock(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        $product->update(['track_inventory' => false]);

        $this->expectException(ValidationException::class);
        app(InventoryService::class)->receive($tenant, $product, $warehouse, 1, $actor);
    }

    public function test_inventory_service_rejects_a_product_from_another_tenant(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'actor' => $actor] = $this->inventoryContext();
        $otherTenant = Tenant::factory()->create();
        $product = Product::factory()->forTenant($otherTenant)->create();

        $this->expectException(HttpException::class);
        app(InventoryService::class)->receive($tenant, $product, $warehouse, 1, $actor);
    }

    public function test_stock_movements_preserve_each_sequential_balance_transition(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        $service = app(InventoryService::class);
        $service->receive($tenant, $product, $warehouse, 10, $actor);
        $service->issue($tenant, $product, $warehouse, 2, $actor);
        $service->receive($tenant, $product, $warehouse, 5, $actor, 'sales_return');

        $this->assertSame(3, StockMovement::query()->where('product_id', $product->id)->count());
        $this->assertSame('10.0000', StockMovement::query()->where('product_id', $product->id)->orderBy('id')->first()->quantity_after);
        $this->assertSame('8.0000', StockMovement::query()->where('product_id', $product->id)->orderBy('id')->skip(1)->first()->quantity_after);
        $this->assertSame('13.0000', InventoryStock::query()->where('product_id', $product->id)->first()->quantity);
    }
}
