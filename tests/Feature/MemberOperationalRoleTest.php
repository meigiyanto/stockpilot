<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MemberOperationalRoleTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function memberContext(): array
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $destination = Warehouse::factory()->forBranch($branch)->create();
        $location = $warehouse->locations()
            ->where('code', 'DEFAULT')->firstOrFail();
        $destinationLocation = $destination->locations()
            ->where('code', 'DEFAULT')->firstOrFail();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->forTenant($tenant)->create([
            'category_id' => $category->id,
            'name' => 'Member Widget',
            'track_inventory' => true,
            'cost_price' => 100,
            'reorder_level' => 5,
        ]);
        $supplier = Supplier::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'SUP-MEMBER',
            'name' => 'Member Supplier',
            'status' => 'active',
        ]);
        $customer = Customer::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'CUS-MEMBER',
            'name' => 'Member Customer',
            'status' => 'active',
        ]);
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $tenant->users()->attach($member, ['role' => 'member']);

        return compact(
            'tenant', 'branch', 'warehouse', 'destination', 'location',
            'destinationLocation', 'category', 'product', 'supplier',
            'customer', 'owner', 'member',
        );
    }

    public function test_member_dashboard_shows_real_statistics(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse,
            'product' => $product, 'member' => $member] = $this->memberContext();
        app(InventoryService::class)
            ->receive($tenant, $product, $warehouse, 3, $member, 'receipt', 100);

        $this->actingAs($member)
            ->get(route('workspaces.show', $tenant->slug))
            ->assertOk()
            ->assertSee('Total Products')
            ->assertSee('Low Stock Items')
            ->assertSee('Member Widget')
            ->assertDontSee('available to the workspace owner')
            ->assertDontSee('Open audit logs');
    }

    public function test_member_can_read_master_data_without_write_controls(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'warehouse' => $warehouse,
            'product' => $product, 'member' => $member] = $this->memberContext();

        $pages = [
            route('workspaces.inventory.index', $tenant->slug),
            route('workspaces.branches.index', $tenant->slug),
            route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]),
            route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id]),
            route('workspaces.categories.index', $tenant->slug),
            route('workspaces.units.index', $tenant->slug),
            route('workspaces.suppliers.index', $tenant->slug),
            route('workspaces.customers.index', $tenant->slug),
            route('workspaces.reports.index', $tenant->slug),
        ];

        foreach ($pages as $page) {
            $this->actingAs($member)->get($page)->assertOk();
        }

        $this->actingAs($member)
            ->get(route('workspaces.products.index', $tenant->slug))
            ->assertOk()
            ->assertSee($product->name)
            ->assertDontSee('Add product')
            ->assertDontSee('>Edit</a>', false)
            ->assertDontSee('>Delete</button>', false);
    }

    public function test_member_sidebar_has_no_owner_only_links(): void
    {
        ['tenant' => $tenant, 'member' => $member, 'owner' => $owner] = $this->memberContext();

        $this->actingAs($member)
            ->get(route('workspaces.show', $tenant->slug))
            ->assertOk()
            ->assertSee('Purchase Orders')
            ->assertSee('Reports')
            ->assertDontSee('Workspace Members')
            ->assertDontSee('Billing &amp; Subscription', false)
            ->assertDontSee('Audit Logs');

        $this->actingAs($owner)
            ->get(route('workspaces.show', $tenant->slug))
            ->assertOk()
            ->assertSee('Workspace Members')
            ->assertSee('Billing &amp; Subscription', false)
            ->assertSee('Audit Logs');
    }

    public function test_member_can_run_purchase_order_to_receipt(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'supplier' => $supplier,
            'member' => $member] = $this->memberContext();

        $this->actingAs($member)
            ->post(route('workspaces.purchase-orders.store', $tenant->slug), [
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '10',
                    'unit_cost' => '100',
                ]],
            ])->assertSessionHasNoErrors();

        $order = $tenant->purchaseOrders()->firstOrFail();
        $this->assertSame('draft', $order->status);

        $this->actingAs($member)->put(
            route('workspaces.purchase-orders.update', [$tenant->slug, $order->id]),
            [
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '12',
                    'unit_cost' => '100',
                ]],
            ],
        )->assertSessionHasNoErrors();

        $this->actingAs($member)->post(
            route('workspaces.purchase-orders.order', [$tenant->slug, $order->id]),
        )->assertSessionHasNoErrors();

        $item = $order->items()->firstOrFail();
        $this->actingAs($member)->post(
            route('workspaces.purchase-orders.receive', [$tenant->slug, $order->id]),
            ['received_quantities' => [$item->id => '12']],
        )->assertSessionHasNoErrors();

        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame('12.0000', InventoryStock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity'));
    }

    public function test_member_can_run_sales_order_to_fulfilment(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'customer' => $customer,
            'member' => $member] = $this->memberContext();
        app(InventoryService::class)
            ->receive($tenant, $product, $warehouse, 10, $member, 'receipt', 100);

        $this->actingAs($member)
            ->post(route('workspaces.sales-orders.store', $tenant->slug), [
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '4',
                    'unit_price' => '150',
                ]],
            ])->assertSessionHasNoErrors();

        $order = $tenant->salesOrders()->firstOrFail();
        $this->assertSame('draft', $order->status);

        $this->actingAs($member)->put(
            route('workspaces.sales-orders.update', [$tenant->slug, $order->id]),
            [
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '5',
                    'unit_price' => '150',
                ]],
            ],
        )->assertSessionHasNoErrors();

        $this->actingAs($member)->post(
            route('workspaces.sales-orders.confirm', [$tenant->slug, $order->id]),
        )->assertSessionHasNoErrors();

        $this->actingAs($member)->post(
            route('workspaces.sales-orders.fulfill', [$tenant->slug, $order->id]),
        )->assertSessionHasNoErrors();

        $this->assertSame('fulfilled', $order->fresh()->status);
        $this->assertSame('5.0000', InventoryStock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity'));
    }

    public function test_member_can_post_transfer_and_adjustment(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse,
            'destination' => $destination, 'location' => $location,
            'destinationLocation' => $destinationLocation,
            'product' => $product, 'member' => $member] = $this->memberContext();
        app(InventoryService::class)
            ->receive($tenant, $product, $warehouse, 10, $member, 'receipt', 100);

        $this->actingAs($member)
            ->post(route('workspaces.stock-transfers.store', $tenant->slug), [
                'source_warehouse_id' => $warehouse->id,
                'source_location_id' => $location->id,
                'destination_warehouse_id' => $destination->id,
                'destination_location_id' => $destinationLocation->id,
                'items' => [['product_id' => $product->id, 'quantity' => 4]],
            ])->assertSessionHasNoErrors();

        $transfer = StockTransfer::query()
            ->where('tenant_id', $tenant->id)->firstOrFail();
        $this->actingAs($member)->post(
            route('workspaces.stock-transfers.post', [$tenant->slug, $transfer->id]),
        )->assertSessionHasNoErrors();
        $this->assertSame('posted', $transfer->fresh()->status);
        $this->assertSame('4.0000', InventoryStock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $destination->id)
            ->value('quantity'));

        $this->actingAs($member)
            ->post(route('workspaces.stock-adjustments.store', $tenant->slug), [
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'counted_quantity' => 5,
                ]],
            ])->assertSessionHasNoErrors();

        $adjustment = StockAdjustment::query()
            ->where('tenant_id', $tenant->id)->firstOrFail();
        $this->actingAs($member)->post(
            route('workspaces.stock-adjustments.post', [$tenant->slug, $adjustment->id]),
        )->assertSessionHasNoErrors();
        $this->assertSame('posted', $adjustment->fresh()->status);
        $this->assertSame('5.0000', InventoryStock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity'));
    }

    public function test_member_cannot_write_master_data_or_owner_areas(): void
    {
        ['tenant' => $tenant, 'branch' => $branch, 'warehouse' => $warehouse,
            'category' => $category, 'product' => $product,
            'supplier' => $supplier, 'customer' => $customer,
            'owner' => $owner, 'member' => $member] = $this->memberContext();
        $unit = Unit::query()->findOrFail($product->unit_id);
        $location = $warehouse->locations()
            ->where('code', 'DEFAULT')->firstOrFail();

        $forbidden = [
            ['get', route('workspaces.products.create', $tenant->slug)],
            ['post', route('workspaces.products.store', $tenant->slug)],
            ['get', route('workspaces.products.edit', [$tenant->slug, $product->id])],
            ['put', route('workspaces.products.update', [$tenant->slug, $product->id])],
            ['delete', route('workspaces.products.destroy', [$tenant->slug, $product->id])],
            ['post', route('workspaces.categories.store', $tenant->slug)],
            ['delete', route('workspaces.categories.destroy', [$tenant->slug, $category->id])],
            ['post', route('workspaces.units.store', $tenant->slug)],
            ['delete', route('workspaces.units.destroy', [$tenant->slug, $unit->id])],
            ['post', route('workspaces.branches.store', $tenant->slug)],
            ['delete', route('workspaces.branches.destroy', [$tenant->slug, $branch->id])],
            ['post', route('workspaces.branches.warehouses.store', [$tenant->slug, $branch->id])],
            ['delete', route('workspaces.branches.warehouses.destroy', [$tenant->slug, $branch->id, $warehouse->id])],
            ['post', route('workspaces.branches.warehouses.locations.store', [$tenant->slug, $branch->id, $warehouse->id])],
            ['delete', route('workspaces.branches.warehouses.locations.destroy', [$tenant->slug, $branch->id, $warehouse->id, $location->id])],
            ['post', route('workspaces.suppliers.store', $tenant->slug)],
            ['delete', route('workspaces.suppliers.destroy', [$tenant->slug, $supplier->id])],
            ['post', route('workspaces.customers.store', $tenant->slug)],
            ['delete', route('workspaces.customers.destroy', [$tenant->slug, $customer->id])],
            ['get', route('workspaces.members.index', $tenant->slug)],
            ['post', route('workspaces.members.store', $tenant->slug)],
            ['patch', route('workspaces.members.update', [$tenant->slug, $owner->id])],
            ['delete', route('workspaces.members.destroy', [$tenant->slug, $owner->id])],
            ['get', route('workspaces.billing.index', $tenant->slug)],
            ['post', route('workspaces.billing.subscribe', $tenant->slug)],
            ['get', route('workspaces.audit-logs.index', $tenant->slug)],
        ];

        foreach ($forbidden as [$method, $url]) {
            $this->actingAs($member)->{$method}($url)->assertForbidden();
        }

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    }

    public function test_member_of_another_tenant_stays_isolated(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'supplier' => $supplier,
            'member' => $member] = $this->memberContext();
        $otherTenant = Tenant::factory()->create();
        $otherBranch = Branch::factory()->for($otherTenant)->create();
        $otherWarehouse = Warehouse::factory()->forBranch($otherBranch)->create();
        $otherLocation = $otherWarehouse->locations()
            ->where('code', 'DEFAULT')->firstOrFail();
        $otherProduct = Product::factory()->forTenant($otherTenant)->create();
        $otherSupplier = Supplier::query()->create([
            'tenant_id' => $otherTenant->id,
            'code' => 'SUP-OTHER',
            'name' => 'Other Supplier',
            'status' => 'active',
        ]);

        // Member of tenant A cannot open tenant B at all.
        $this->actingAs($member)
            ->get(route('workspaces.show', $otherTenant->slug))
            ->assertNotFound();
        $this->actingAs($member)
            ->get(route('workspaces.inventory.index', $otherTenant->slug))
            ->assertNotFound();

        // Foreign IDs inside tenant A forms are rejected by validation.
        $this->actingAs($member)
            ->post(route('workspaces.purchase-orders.store', $tenant->slug), [
                'supplier_id' => $otherSupplier->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '1',
                    'unit_cost' => '100',
                ]],
            ])->assertSessionHasErrors('supplier_id');

        $this->actingAs($member)
            ->post(route('workspaces.purchase-orders.store', $tenant->slug), [
                'supplier_id' => $supplier->id,
                'warehouse_id' => $otherWarehouse->id,
                'location_id' => $otherLocation->id,
                'items' => [[
                    'product_id' => $otherProduct->id,
                    'quantity' => '1',
                    'unit_cost' => '100',
                ]],
            ])->assertSessionHasErrors(['warehouse_id', 'location_id']);

        $this->assertSame(0, $tenant->purchaseOrders()->count());
    }

    public function test_expired_subscription_keeps_member_read_only(): void
    {
        ['tenant' => $tenant, 'warehouse' => $warehouse, 'location' => $location,
            'product' => $product, 'supplier' => $supplier,
            'member' => $member] = $this->memberContext();
        $tenant->subscriptions()->update([
            'status' => 'expired',
            'ends_at' => now()->subDay(),
        ]);

        $this->actingAs($member)
            ->get(route('workspaces.inventory.index', $tenant->slug))
            ->assertOk();

        $this->actingAs($member)
            ->from(route('workspaces.purchase-orders.create', $tenant->slug))
            ->post(route('workspaces.purchase-orders.store', $tenant->slug), [
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '1',
                    'unit_cost' => '100',
                ]],
            ])
            ->assertRedirect(route('workspaces.purchase-orders.create', $tenant->slug))
            ->assertSessionHasErrors('subscription');

        $this->assertSame(0, $tenant->purchaseOrders()->count());
    }

    public function test_owner_keeps_full_access(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->memberContext();

        foreach ([
            route('workspaces.show', $tenant->slug),
            route('workspaces.products.index', $tenant->slug),
            route('workspaces.products.create', $tenant->slug),
            route('workspaces.members.index', $tenant->slug),
            route('workspaces.billing.index', $tenant->slug),
            route('workspaces.audit-logs.index', $tenant->slug),
            route('workspaces.reports.index', $tenant->slug),
            route('workspaces.inventory.index', $tenant->slug),
        ] as $page) {
            $this->actingAs($owner)->get($page)->assertOk();
        }

        $this->actingAs($owner)
            ->get(route('workspaces.products.index', $tenant->slug))
            ->assertSee('Add product');
    }
}
