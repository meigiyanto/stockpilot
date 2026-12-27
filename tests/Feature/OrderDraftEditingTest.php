<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderDraftEditingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function orderContext(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $product = Product::factory()->forTenant($tenant)->create();
        $supplier = Supplier::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'SUP-EDIT',
            'name' => 'Supplier Edit',
            'status' => 'active',
        ]);
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'CUS-EDIT',
            'name' => 'Customer Edit',
            'status' => 'active',
        ]);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        return compact('tenant', 'warehouse', 'location', 'product', 'supplier', 'customer', 'actor');
    }

    public function test_purchase_order_draft_can_be_edited_and_totals_are_recalculated(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'supplier' => $supplier, 'actor' => $actor] = $this->orderContext();
        $order = $tenant->purchaseOrders()->create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => 'PO-EDIT-001',
            'status' => 'draft',
            'subtotal' => 100,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 100,
        ]);
        $order->items()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'received_quantity' => 0,
            'unit_cost' => 100,
            'line_total' => 100,
        ]);

        $this->actingAs($actor)
            ->get(route('workspaces.purchase-orders.edit', [$tenant->slug, $order->id]))
            ->assertOk()
            ->assertSee('Edit draft purchase order');

        $this->actingAs($actor)->put(route('workspaces.purchase-orders.update', [$tenant->slug, $order->id]), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'expected_at' => '2027-01-15',
            'tax_amount' => '500',
            'discount_amount' => '100',
            'notes' => 'Updated purchase draft',
            'items' => [['product_id' => $product->id, 'quantity' => '3', 'unit_cost' => '200']],
        ])->assertRedirect(route('workspaces.purchase-orders.show', [$tenant->slug, $order->id]));

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id,
            'status' => 'draft',
            'subtotal' => '600.00',
            'tax_amount' => '500.00',
            'discount_amount' => '100.00',
            'total_amount' => '1000.00',
            'notes' => 'Updated purchase draft',
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => '3.0000',
            'unit_cost' => '200.00',
            'line_total' => '600.00',
        ]);
        $this->assertSame(1, PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->count());
    }

    public function test_sales_order_draft_can_be_edited_and_totals_are_recalculated(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'customer' => $customer, 'actor' => $actor] = $this->orderContext();
        $order = $tenant->salesOrders()->create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => 'SO-EDIT-001',
            'status' => 'draft',
            'subtotal' => 100,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 100,
        ]);
        $order->items()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
            'line_total' => 100,
        ]);

        $this->actingAs($actor)
            ->get(route('workspaces.sales-orders.edit', [$tenant->slug, $order->id]))
            ->assertOk()
            ->assertSee('Edit draft sales order');

        $this->actingAs($actor)->put(route('workspaces.sales-orders.update', [$tenant->slug, $order->id]), [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'tax_amount' => '250',
            'discount_amount' => '50',
            'notes' => 'Updated sales draft',
            'items' => [['product_id' => $product->id, 'quantity' => '4', 'unit_price' => '300']],
        ])->assertRedirect(route('workspaces.sales-orders.show', [$tenant->slug, $order->id]));

        $this->assertDatabaseHas('sales_orders', [
            'id' => $order->id,
            'status' => 'draft',
            'subtotal' => '1200.00',
            'tax_amount' => '250.00',
            'discount_amount' => '50.00',
            'total_amount' => '1400.00',
            'notes' => 'Updated sales draft',
        ]);
        $this->assertDatabaseHas('sales_order_items', [
            'sales_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => '4.0000',
            'unit_price' => '300.00',
            'line_total' => '1200.00',
        ]);
        $this->assertSame(1, SalesOrderItem::query()->where('sales_order_id', $order->id)->count());
    }

    public function test_non_draft_purchase_and_sales_orders_cannot_be_edited(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'supplier' => $supplier, 'customer' => $customer, 'actor' => $actor] = $this->orderContext();
        $purchase = $tenant->purchaseOrders()->create([
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'location_id' => $location->id, 'created_by' => $actor->id,
            'order_number' => 'PO-LOCK-001', 'status' => 'ordered',
        ]);
        $purchase->items()->create([
            'tenant_id' => $tenant->id, 'product_id' => $product->id,
            'quantity' => 1, 'received_quantity' => 0, 'unit_cost' => 100, 'line_total' => 100,
        ]);
        $sales = $tenant->salesOrders()->create([
            'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'location_id' => $location->id, 'created_by' => $actor->id,
            'order_number' => 'SO-LOCK-001', 'status' => 'confirmed',
        ]);
        $sales->items()->create([
            'tenant_id' => $tenant->id, 'product_id' => $product->id,
            'quantity' => 1, 'unit_price' => 100, 'line_total' => 100,
        ]);

        $this->actingAs($actor)
            ->get(route('workspaces.purchase-orders.edit', [$tenant->slug, $purchase->id]))
            ->assertNotFound();
        $this->actingAs($actor)
            ->get(route('workspaces.sales-orders.edit', [$tenant->slug, $sales->id]))
            ->assertNotFound();
        $purchasePayload = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2', 'unit_cost' => '150']],
        ];
        $salesPayload = [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => '2', 'unit_price' => '150']],
        ];
        $this->actingAs($actor)
            ->put(route('workspaces.purchase-orders.update', [$tenant->slug, $purchase->id]), $purchasePayload)
            ->assertUnprocessable();
        $this->actingAs($actor)
            ->put(route('workspaces.sales-orders.update', [$tenant->slug, $sales->id]), $salesPayload)
            ->assertUnprocessable();
    }
}
