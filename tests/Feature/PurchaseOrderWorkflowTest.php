<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PurchaseOrderWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_purchase_order_create_page_loads_active_warehouse_locations_and_product_cost_prices(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create([
            'name' => 'Main Warehouse',
        ]);
        $location = $warehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        Product::factory()->forTenant($tenant)->create(['name' => 'Kopi Bubuk', 'cost_price' => '12500.00']);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        $this->actingAs($actor)
            ->get(route('workspaces.purchase-orders.create', $tenant->slug))
            ->assertOk()
            ->assertSee('Main Warehouse')
            ->assertSee('DEFAULT')
            ->assertSee($location->name)
            ->assertSee('data-cost-price="12500.00"', false);
    }

    public function test_purchase_order_calculates_totals_and_displays_quantities_using_product_unit_precision(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $supplier = Supplier::query()->create(['tenant_id' => $tenant->id, 'code' => 'SUP-001', 'name' => 'Supplier Test', 'status' => 'active']);
        $product = Product::factory()->forTenant($tenant)->create(['name' => 'Kopi Bubuk 200 gram', 'sku' => 'MAK-001', 'cost_price' => '12500.00']);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        $this->actingAs($actor)->post(route('workspaces.purchase-orders.store', $tenant->slug), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'tax_amount' => '0.00',
            'discount_amount' => '0.00',
            'items' => [['product_id' => $product->id, 'quantity' => '10', 'unit_cost' => '12500.00']],
        ])->assertSessionHasNoErrors();

        $order = $tenant->purchaseOrders()->firstOrFail();
        $this->assertSame('125000.00', $order->subtotal);
        $this->assertSame('125000.00', $order->total_amount);
        $this->assertSame('125000.00', $order->items()->firstOrFail()->line_total);

        $this->actingAs($actor)->get(route('workspaces.purchase-orders.show', [$tenant->slug, $order->id]))
            ->assertOk()->assertSee('125.000,00')->assertSee('10')->assertDontSee('10,0000');
    }

}
