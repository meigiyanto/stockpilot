<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderHttpFlowTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function context(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()
            ->where('code', 'DEFAULT')->firstOrFail();
        $owner = User::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $supplier = Supplier::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'SUP-1',
            'name' => 'Test Supplier',
            'status' => 'active',
        ]);
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'CUS-1',
            'name' => 'Test Customer',
            'status' => 'active',
        ]);

        return compact(
            'tenant', 'warehouse', 'location', 'owner', 'supplier', 'customer',
        );
    }

    private function stockQuantity(Tenant $tenant, Product $product): ?string
    {
        return InventoryStock::query()
            ->where('tenant_id', $tenant->id)
            ->where('product_id', $product->id)
            ->value('quantity');
    }

    public function test_purchase_order_partial_then_full_receipt_over_http(): void
    {
        $ctx = $this->context();
        $product = Product::factory()->forTenant($ctx['tenant'])->create();

        $this->actingAs($ctx['owner'])->post(
            route('workspaces.purchase-orders.store', $ctx['tenant']->slug),
            [
                'supplier_id' => $ctx['supplier']->id,
                'warehouse_id' => $ctx['warehouse']->id,
                'location_id' => $ctx['location']->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 10,
                    'unit_cost' => 5000,
                ]],
            ],
        )->assertRedirect();

        $order = PurchaseOrder::query()->firstOrFail();
        $this->assertSame('draft', $order->status);
        $item = $order->items()->firstOrFail();

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.purchase-orders.order',
            [$ctx['tenant']->slug, $order->id],
        ))->assertRedirect();
        $this->assertSame('ordered', $order->refresh()->status);

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.purchase-orders.receive',
            [$ctx['tenant']->slug, $order->id],
        ), ['received_quantities' => [$item->id => 4]])->assertRedirect();

        $this->assertSame('partially_received', $order->refresh()->status);
        $this->assertSame('4.0000', $item->refresh()->received_quantity);
        $this->assertSame('4.0000', $this->stockQuantity($ctx['tenant'], $product));
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $ctx['tenant']->id,
            'reason' => 'receipt',
            'direction' => 'in',
            'reference' => $order->order_number,
        ]);

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.purchase-orders.receive',
            [$ctx['tenant']->slug, $order->id],
        ), ['received_quantities' => [$item->id => 6]])->assertRedirect();

        $this->assertSame('received', $order->refresh()->status);
        $this->assertSame('10.0000', $item->refresh()->received_quantity);
        $this->assertSame('10.0000', $this->stockQuantity($ctx['tenant'], $product));
    }

    public function test_receiving_more_than_outstanding_is_rejected_atomically(): void
    {
        $ctx = $this->context();
        $first = Product::factory()->forTenant($ctx['tenant'])->create();
        $second = Product::factory()->forTenant($ctx['tenant'])->create();

        $this->actingAs($ctx['owner'])->post(
            route('workspaces.purchase-orders.store', $ctx['tenant']->slug),
            [
                'supplier_id' => $ctx['supplier']->id,
                'warehouse_id' => $ctx['warehouse']->id,
                'location_id' => $ctx['location']->id,
                'items' => [
                    ['product_id' => $first->id, 'quantity' => 5, 'unit_cost' => 1000],
                    ['product_id' => $second->id, 'quantity' => 5, 'unit_cost' => 1000],
                ],
            ],
        )->assertRedirect();
        $order = PurchaseOrder::query()->firstOrFail();
        [$firstItem, $secondItem] = $order->items()->orderBy('id')->get();

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.purchase-orders.order',
            [$ctx['tenant']->slug, $order->id],
        ))->assertRedirect();

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.purchase-orders.receive',
            [$ctx['tenant']->slug, $order->id],
        ), ['received_quantities' => [
            $firstItem->id => 5,
            $secondItem->id => 6,
        ]])->assertUnprocessable();

        $this->assertSame('ordered', $order->refresh()->status);
        $this->assertSame('0.0000', $firstItem->refresh()->received_quantity);
        $this->assertSame('0.0000', $secondItem->refresh()->received_quantity);
        $this->assertNull($this->stockQuantity($ctx['tenant'], $first));
        $this->assertSame(0, StockMovement::query()
            ->where('tenant_id', $ctx['tenant']->id)->count());
    }

    public function test_sales_order_fulfilment_over_http_issues_stock(): void
    {
        $ctx = $this->context();
        $product = Product::factory()->forTenant($ctx['tenant'])->create();
        app(InventoryService::class)->receive(
            $ctx['tenant'], $product, $ctx['warehouse'],
            10, $ctx['owner'], 'receipt', 5000, null, null, $ctx['location'],
        );

        $this->actingAs($ctx['owner'])->post(
            route('workspaces.sales-orders.store', $ctx['tenant']->slug),
            [
                'customer_id' => $ctx['customer']->id,
                'warehouse_id' => $ctx['warehouse']->id,
                'location_id' => $ctx['location']->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 6,
                    'unit_price' => 9000,
                ]],
            ],
        )->assertRedirect();
        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame('draft', $order->status);

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.sales-orders.confirm',
            [$ctx['tenant']->slug, $order->id],
        ))->assertRedirect();
        $this->assertSame('confirmed', $order->refresh()->status);

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.sales-orders.fulfill',
            [$ctx['tenant']->slug, $order->id],
        ))->assertRedirect();

        $order->refresh();
        $this->assertSame('fulfilled', $order->status);
        $this->assertNotNull($order->fulfilled_at);
        $this->assertSame('4.0000', $this->stockQuantity($ctx['tenant'], $product));
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $ctx['tenant']->id,
            'reason' => 'sale',
            'direction' => 'out',
            'quantity' => '6.0000',
            'reference' => $order->order_number,
        ]);
    }

    public function test_fulfilment_with_insufficient_stock_is_rejected_atomically(): void
    {
        $ctx = $this->context();
        $plenty = Product::factory()->forTenant($ctx['tenant'])->create();
        $scarce = Product::factory()->forTenant($ctx['tenant'])->create();
        $inventory = app(InventoryService::class);
        $inventory->receive(
            $ctx['tenant'], $plenty, $ctx['warehouse'],
            10, $ctx['owner'], 'receipt', 1000, null, null, $ctx['location'],
        );
        $inventory->receive(
            $ctx['tenant'], $scarce, $ctx['warehouse'],
            1, $ctx['owner'], 'receipt', 1000, null, null, $ctx['location'],
        );

        $this->actingAs($ctx['owner'])->post(
            route('workspaces.sales-orders.store', $ctx['tenant']->slug),
            [
                'customer_id' => $ctx['customer']->id,
                'warehouse_id' => $ctx['warehouse']->id,
                'location_id' => $ctx['location']->id,
                'items' => [
                    ['product_id' => $plenty->id, 'quantity' => 4, 'unit_price' => 2000],
                    ['product_id' => $scarce->id, 'quantity' => 3, 'unit_price' => 2000],
                ],
            ],
        )->assertRedirect();
        $order = SalesOrder::query()->firstOrFail();

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.sales-orders.confirm',
            [$ctx['tenant']->slug, $order->id],
        ))->assertRedirect();

        $this->actingAs($ctx['owner'])->post(route(
            'workspaces.sales-orders.fulfill',
            [$ctx['tenant']->slug, $order->id],
        ))->assertSessionHasErrors('quantity');

        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertNull($order->fulfilled_at);
        $this->assertSame('10.0000', $this->stockQuantity($ctx['tenant'], $plenty));
        $this->assertSame('1.0000', $this->stockQuantity($ctx['tenant'], $scarce));
        $this->assertSame(0, StockMovement::query()
            ->where('tenant_id', $ctx['tenant']->id)
            ->where('reason', 'sale')->count());
    }
}
