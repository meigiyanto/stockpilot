<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ReportsDashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function stockedTenant(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()
            ->where('code', 'DEFAULT')->firstOrFail();
        $owner = User::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $low = Product::factory()->forTenant($tenant)->create([
            'name' => 'Low Stock Product',
            'cost_price' => 10000,
            'reorder_level' => 5,
        ]);
        $plenty = Product::factory()->forTenant($tenant)->create([
            'name' => 'Plenty Product',
            'cost_price' => 2000,
            'reorder_level' => 0,
        ]);

        $inventory = app(InventoryService::class);
        $inventory->receive(
            $tenant, $low, $warehouse, 3, $owner,
            'receipt', 10000, 'OPENING-LOW', null, $location,
        );
        $inventory->receive(
            $tenant, $plenty, $warehouse, 10, $owner,
            'receipt', 2000, 'OPENING-PLENTY', null, $location,
        );

        return compact('tenant', 'warehouse', 'location', 'owner', 'low', 'plenty');
    }

    private function foreignStock(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $owner = User::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $product = Product::factory()->forTenant($tenant)->create([
            'name' => 'Foreign Product',
            'cost_price' => 999999,
            'reorder_level' => 100,
        ]);
        app(InventoryService::class)->receive(
            $tenant, $product, $warehouse, 50, $owner,
        );
    }

    public function test_owner_dashboard_shows_real_tenant_scoped_statistics(): void
    {
        $ctx = $this->stockedTenant();
        $this->foreignStock();

        $response = $this->actingAs($ctx['owner'])
            ->get(route('workspaces.show', $ctx['tenant']->slug))
            ->assertOk()
            ->assertSee('Low Stock Product')
            ->assertDontSee('Foreign Product');

        $dashboard = $response->viewData('dashboard');
        $this->assertSame(2, $dashboard['totalProducts']);
        $this->assertSame(1, $dashboard['totalWarehouses']);
        $this->assertSame(1, $dashboard['lowStockCount']);
        // 3 x 10000 + 10 x 2000, foreign stock excluded.
        $this->assertEquals(50000, $dashboard['inventoryValue']);
        $this->assertSame(
            'Low Stock Product',
            $dashboard['lowStockProducts']->first()->name,
        );
        $this->assertCount(2, $dashboard['recentMovements']);
        $this->assertTrue($dashboard['recentMovements']
            ->every(fn ($movement) => $movement->tenant_id === $ctx['tenant']->id));
    }

    public function test_reports_show_correct_tenant_scoped_totals(): void
    {
        $ctx = $this->stockedTenant();
        $this->foreignStock();
        $tenant = $ctx['tenant'];

        $supplier = Supplier::query()->create([
            'tenant_id' => $tenant->id, 'code' => 'SUP-1',
            'name' => 'Report Supplier', 'status' => 'active',
        ]);
        $purchase = $tenant->purchaseOrders()->create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'location_id' => $ctx['location']->id,
            'created_by' => $ctx['owner']->id,
            'order_number' => 'PO-REPORT-1',
            'status' => 'partially_received',
            'subtotal' => 40000, 'tax_amount' => 0,
            'discount_amount' => 0, 'total_amount' => 40000,
        ]);
        $purchase->items()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $ctx['low']->id,
            'quantity' => 4, 'received_quantity' => 3,
            'unit_cost' => 10000, 'line_total' => 40000,
        ]);

        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id, 'code' => 'CUS-1',
            'name' => 'Report Customer', 'status' => 'active',
        ]);
        $tenant->salesOrders()->create([
            'customer_id' => $customer->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'location_id' => $ctx['location']->id,
            'created_by' => $ctx['owner']->id,
            'order_number' => 'SO-REPORT-1',
            'status' => 'fulfilled',
            'fulfilled_at' => now(),
            'subtotal' => 54000, 'tax_amount' => 0,
            'discount_amount' => 0, 'total_amount' => 54000,
        ]);

        $response = $this->actingAs($ctx['owner'])
            ->get(route('workspaces.reports.index', $tenant->slug))
            ->assertOk()
            ->assertSee('Low Stock Product')
            ->assertDontSee('Foreign Product');

        // 3 x 10000 + 10 x 2000; foreign stock excluded.
        $this->assertEquals(50000, $response->viewData('inventoryValue'));
        $this->assertEquals(54000, $response->viewData('salesRevenue'));
        // Only the received part counts: 3 x 10000.
        $this->assertEquals(30000, $response->viewData('receivedPurchaseValue'));
        $this->assertTrue($response->viewData('movements')
            ->every(fn ($movement) => $movement->tenant_id === $tenant->id));
        $this->assertTrue($response->viewData('inventoryRows')
            ->every(fn ($row) => $row->product_name !== 'Foreign Product'));
    }
}
