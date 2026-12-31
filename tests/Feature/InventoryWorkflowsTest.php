<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class InventoryWorkflowsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function inventoryContext(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $sourceWarehouse = Warehouse::factory()->forBranch($branch)->create();
        $destinationWarehouse = Warehouse::factory()->forBranch($branch)->create();
        $sourceLocation = $sourceWarehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $destinationLocation = $destinationWarehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $product = Product::factory()->forTenant($tenant)->create(['track_inventory' => true]);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        return compact('tenant', 'sourceWarehouse', 'destinationWarehouse', 'sourceLocation', 'destinationLocation', 'product', 'actor');
    }

    public function test_stock_overview_lists_products_with_and_without_stock(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'product' => $stockedProduct,
            'actor' => $actor] = $this->inventoryContext();
        $stockedProduct->update(['reorder_level' => 2]);
        $outOfStockProduct = Product::factory()->forTenant($tenant)->create([
            'name' => 'Product Without Stock', 'sku' => 'NO-STOCK-001', 'track_inventory' => true,
        ]);
        $lowStockProduct = Product::factory()->forTenant($tenant)->create([
            'name' => 'Low Stock Product', 'sku' => 'LOW-STOCK-001', 'track_inventory' => true, 'reorder_level' => 5,
        ]);
        app(InventoryService::class)->receive($tenant, $stockedProduct, $warehouse, 10, $actor, 'receipt', 100);
        app(InventoryService::class)->receive($tenant, $lowStockProduct, $warehouse, 2, $actor, 'receipt', 100);

        $this->actingAs($actor)->get(route('workspaces.inventory.index', $tenant->slug))
            ->assertOk()
            ->assertSee('Stock overview')
            ->assertSee('Product Without Stock')
            ->assertSee('Low Stock Product')
            ->assertSee('In stock')
            ->assertSee('Low stock')
            ->assertSee('Out of stock');
    }

    public function test_stock_overview_can_filter_products_that_are_out_of_stock(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'product' => $product, 'actor' => $actor] = $this->inventoryContext();
        app(InventoryService::class)->receive($tenant, $product, $warehouse, 5, $actor, 'receipt', 100);
        Product::factory()->forTenant($tenant)->create([
            'name' => 'Another No Stock Product', 'sku' => 'NO-STOCK-002', 'track_inventory' => true,
        ]);

        $response = $this->actingAs($actor)
            ->get(route('workspaces.inventory.index', [$tenant->slug, 'stock_status' => 'out_of_stock']))
            ->assertOk()
            ->assertSee('Another No Stock Product');

        $visibleProductIds = $response->viewData('productStocks')->pluck('id');
        $this->assertNotContains($product->id, $visibleProductIds->all());
    }

    public function test_stock_transfer_and_stock_adjustment_create_pages_load_their_locations(): void
    {
        ['tenant' => $tenant, 'actor' => $actor] = $this->inventoryContext();

        $this->actingAs($actor)
            ->get(route('workspaces.stock-transfers.create', $tenant->slug))
            ->assertOk();

        $this->actingAs($actor)
            ->get(route('workspaces.stock-adjustments.create', $tenant->slug))
            ->assertOk();
    }

    public function test_sales_order_create_page_loads_active_warehouse_locations(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'sourceLocation' => $location,
            'actor' => $actor] = $this->inventoryContext();

        $this->actingAs($actor)
            ->get(route('workspaces.sales-orders.create', $tenant->slug))
            ->assertOk()
            ->assertSee($warehouse->name)
            ->assertSee($location->code)
            ->assertSee($location->name);
    }

    public function test_posting_a_stock_transfer_moves_quantity_between_locations_and_records_both_movements(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $source, 'destinationWarehouse' => $destination,
            'sourceLocation' => $sourceLocation, 'destinationLocation' => $destinationLocation,
            'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        app(InventoryService::class)->receive($tenant, $product, $source, 15, $actor, 'receipt', 100);

        $this->actingAs($actor)->post(route('workspaces.stock-transfers.store', $tenant->slug), [
            'source_warehouse_id' => $source->id,
            'source_location_id' => $sourceLocation->id,
            'destination_warehouse_id' => $destination->id,
            'destination_location_id' => $destinationLocation->id,
            'items' => [['product_id' => $product->id, 'quantity' => 6]],
        ])->assertSessionHasNoErrors();

        $transfer = StockTransfer::query()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->actingAs($actor)
            ->post(route('workspaces.stock-transfers.post', [$tenant->slug, $transfer->id]))
            ->assertRedirect(route('workspaces.stock-transfers.show', [$tenant->slug, $transfer->id]));

        $this->assertSame('posted', $transfer->fresh()->status);
        $this->assertSame('9.0000', InventoryStock::query()
            ->where('product_id', $product->id)->where('warehouse_id', $source->id)->value('quantity'));
        $this->assertSame('6.0000', InventoryStock::query()
            ->where('product_id', $product->id)->where('warehouse_id', $destination->id)->value('quantity'));
        $this->assertSame(3, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_failed_stock_transfer_rolls_back_all_balance_and_ledger_changes(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $source, 'destinationWarehouse' => $destination,
            'sourceLocation' => $sourceLocation, 'destinationLocation' => $destinationLocation,
            'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        app(InventoryService::class)->receive($tenant, $product, $source, 5, $actor, 'receipt', 100);

        $this->actingAs($actor)->post(route('workspaces.stock-transfers.store', $tenant->slug), [
            'source_warehouse_id' => $source->id,
            'source_location_id' => $sourceLocation->id,
            'destination_warehouse_id' => $destination->id,
            'destination_location_id' => $destinationLocation->id,
            'items' => [['product_id' => $product->id, 'quantity' => 8]],
        ])->assertSessionHasNoErrors();

        $transfer = StockTransfer::query()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->actingAs($actor)
            ->post(route('workspaces.stock-transfers.post', [$tenant->slug, $transfer->id]))
            ->assertRedirect()->assertSessionHasErrors('quantity');

        $this->assertSame('draft', $transfer->fresh()->status);
        $this->assertSame('5.0000', InventoryStock::query()
            ->where('product_id', $product->id)->where('warehouse_id', $source->id)->value('quantity'));
        $this->assertDatabaseMissing('inventory_stocks', ['product_id' => $product->id, 'warehouse_id' => $destination->id]);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_posting_a_stock_count_adjustment_reconciles_system_and_counted_quantities(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'sourceLocation' => $location,
            'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        app(InventoryService::class)->receive($tenant, $product, $warehouse, 10, $actor, 'receipt', 100);

        $this->actingAs($actor)->post(route('workspaces.stock-adjustments.store', $tenant->slug), [
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'counted_quantity' => 7]],
        ])->assertSessionHasNoErrors();

        $adjustment = StockAdjustment::query()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->actingAs($actor)
            ->post(route('workspaces.stock-adjustments.post', [$tenant->slug, $adjustment->id]))
            ->assertRedirect(route('workspaces.stock-adjustments.show', [$tenant->slug, $adjustment->id]));

        $item = $adjustment->items()->firstOrFail();
        $this->assertSame('posted', $adjustment->fresh()->status);
        $this->assertSame('10.0000', $item->fresh()->system_quantity);
        $this->assertSame('-3.0000', $item->fresh()->difference);
        $this->assertSame('7.0000', InventoryStock::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame('out', StockMovement::query()->latest('id')->value('direction'));
    }

    public function test_stock_count_adjustment_can_increase_a_balance_from_zero(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'sourceLocation' => $location,
            'product' => $product, 'actor' => $actor] = $this->inventoryContext();

        $this->actingAs($actor)->post(route('workspaces.stock-adjustments.store', $tenant->slug), [
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'counted_quantity' => 4.5]],
        ])->assertSessionHasNoErrors();

        $adjustment = StockAdjustment::query()->where('tenant_id', $tenant->id)->firstOrFail();

        $this->actingAs($actor)
            ->post(route('workspaces.stock-adjustments.post', [$tenant->slug, $adjustment->id]))
            ->assertRedirect(route('workspaces.stock-adjustments.show', [$tenant->slug, $adjustment->id]));

        $this->assertSame('4.5000', InventoryStock::query()->where('product_id', $product->id)->value('quantity'));
        $this->assertSame('4.5000', $adjustment->items()->firstOrFail()->fresh()->difference);
        $this->assertSame('in', StockMovement::query()->latest('id')->value('direction'));
    }

    public function test_stock_movements_are_paginated_independently_from_inventory_tables(): void
    {
        ['tenant' => $tenant, 'sourceWarehouse' => $warehouse, 'product' => $product,
            'actor' => $actor] = $this->inventoryContext();

        for ($index = 0; $index < 21; $index++) {
            app(InventoryService::class)->receive($tenant, $product, $warehouse, 1, $actor, 'receipt', 100);
        }

        $response = $this->actingAs($actor)
            ->get(route('workspaces.inventory.index', [$tenant->slug, 'movements_page' => 2]))
            ->assertOk();

        $movements = $response->viewData('movements');
        $this->assertSame('movements_page', $movements->getPageName());
        $this->assertSame(2, $movements->currentPage());
        $this->assertCount(10, $movements->items());
    }
}
