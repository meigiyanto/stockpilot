<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class QuantityNumberFormatTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function orderContext(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $supplier = Supplier::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'SUP-FMT',
            'name' => 'Supplier Format',
            'status' => 'active',
        ]);
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'CUS-FMT',
            'name' => 'Customer Format',
            'status' => 'active',
        ]);
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        return compact('tenant', 'warehouse', 'location', 'supplier', 'customer', 'actor');
    }

    private function product(Tenant $tenant, string $name): Product
    {
        $product = Product::factory()->forTenant($tenant)->create(['name' => $name]);
        $product->unit->update(['decimal_places' => 4]);

        return $product;
    }

    public function test_purchase_order_quantities_are_shown_without_trailing_zeroes(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'supplier' => $supplier, 'actor' => $actor] = $this->orderContext();
        $order = $tenant->purchaseOrders()->create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => 'PO-FMT-001',
            'status' => 'ordered',
            'subtotal' => 0,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
        ]);

        foreach ([['Whole Product', 10], ['Decimal Product', '10.5'], ['Thousand Product', 1000]] as [$name, $quantity]) {
            $order->items()->create([
                'tenant_id' => $tenant->id,
                'product_id' => $this->product($tenant, $name)->id,
                'quantity' => $quantity,
                'received_quantity' => 0,
                'unit_cost' => 100,
                'line_total' => 0,
            ]);
        }

        $this->actingAs($actor)
            ->get(route('workspaces.purchase-orders.show', [$tenant->slug, $order->id]))
            ->assertOk()
            ->assertSee('tabular-nums">10</td>', false)
            ->assertSee('tabular-nums">10,5</td>', false)
            ->assertSee('tabular-nums">1.000</td>', false)
            ->assertSee('remaining 10</span>', false)
            ->assertDontSee('10,000')
            ->assertDontSee('10,0000')
            ->assertDontSee('1.000,0000');
    }

    public function test_sales_order_and_edit_input_quantities_are_trimmed(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'customer' => $customer, 'actor' => $actor] = $this->orderContext();
        $product = $this->product($tenant, 'Sales Product');
        $order = $tenant->salesOrders()->create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => 'SO-FMT-001',
            'status' => 'draft',
            'subtotal' => 0,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
        ]);
        $order->items()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_price' => 100,
            'line_total' => 0,
        ]);

        $this->actingAs($actor)
            ->get(route('workspaces.sales-orders.show', [$tenant->slug, $order->id]))
            ->assertOk()
            ->assertSee('tabular-nums">10</td>', false)
            ->assertDontSee('10,0000');

        $this->actingAs($actor)
            ->get(route('workspaces.sales-orders.edit', [$tenant->slug, $order->id]))
            ->assertOk()
            ->assertSee('value="10"', false)
            ->assertDontSee('value="10.0000"', false);
    }
}
