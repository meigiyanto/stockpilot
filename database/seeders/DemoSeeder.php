<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SubscriptionPlan;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for local evaluation only. Run explicitly:
 * php artisan db:seed --class=DemoSeeder
 *
 * Never add this seeder to DatabaseSeeder: the demo accounts use a
 * documented password and must not exist in production.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(InventoryService $inventory): void
    {
        if (Tenant::query()->where('slug', 'demo-trading')->exists()) {
            $this->command?->warn(
                'Demo workspace already exists; skipping DemoSeeder.'
            );

            return;
        }

        DB::transaction(function () use ($inventory): void {
            $tenant = Tenant::query()->create([
                'name' => 'Demo Trading Co.',
                'slug' => 'demo-trading',
                'status' => 'active',
            ]);

            $plan = SubscriptionPlan::query()->firstOrCreate(
                ['slug' => 'free'],
                [
                    'name' => 'Free',
                    'description' => 'A starter workspace for small teams.',
                    'currency' => 'IDR',
                    'monthly_price' => 0,
                    'yearly_price' => 0,
                    'max_users' => 2,
                    'max_products' => 25,
                    'max_warehouses' => 1,
                    'features' => ['Product catalog', 'Inventory ledger',
                        'Basic reports'],
                    'is_active' => true,
                    'sort_order' => 0,
                ],
            );
            $tenant->subscriptions()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'billing_cycle' => 'monthly',
                'starts_at' => now(),
            ]);

            $owner = $this->demoUser('Demo Owner', 'owner@demo.test');
            $member = $this->demoUser('Demo Member', 'member@demo.test');
            $tenant->users()->attach($owner, ['role' => 'owner']);
            $tenant->users()->attach($member, ['role' => 'member']);

            $branch = Branch::query()->create([
                'tenant_id' => $tenant->id,
                'name' => 'Jakarta Head Office',
                'code' => 'JKT',
                'city' => 'Jakarta',
                'province' => 'DKI Jakarta',
                'country' => 'Indonesia',
                'status' => 'active',
            ]);
            $warehouse = Warehouse::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'name' => 'Central Warehouse',
                'code' => 'WH-JKT',
                'address' => 'Jl. Demo Raya No. 1, Jakarta',
                'status' => 'active',
            ]);
            $location = WarehouseLocation::query()->create([
                'tenant_id' => $tenant->id,
                'warehouse_id' => $warehouse->id,
                'code' => 'A-01',
                'name' => 'Aisle A, Rack 1',
                'zone' => 'A',
                'aisle' => '1',
                'rack' => '1',
                'status' => 'active',
            ]);

            $categories = collect(['Beverages', 'Snacks', 'Household'])
                ->mapWithKeys(fn (string $name): array => [
                    $name => Category::query()->create([
                        'tenant_id' => $tenant->id,
                        'name' => $name,
                        'status' => 'active',
                    ]),
                ]);
            $pcs = Unit::query()->create([
                'tenant_id' => $tenant->id,
                'name' => 'Pieces',
                'code' => 'pcs',
                'symbol' => 'pcs',
                'decimal_places' => 0,
                'status' => 'active',
            ]);

            // sku, name, category, cost, selling, reorder, opening qty
            $catalog = [
                ['BEV-001', 'Mineral Water 600ml', 'Beverages',
                    2500, 4000, 24, 120],
                ['BEV-002', 'Iced Tea Bottle 350ml', 'Beverages',
                    3000, 5000, 24, 80],
                ['BEV-003', 'Orange Juice 1L', 'Beverages',
                    12000, 18000, 12, 60],
                ['SNK-001', 'Potato Chips 68g', 'Snacks',
                    6000, 9500, 20, 90],
                ['SNK-002', 'Chocolate Bar 60g', 'Snacks',
                    7000, 11000, 20, 45],
                ['SNK-003', 'Roasted Peanuts 150g', 'Snacks',
                    9000, 14000, 15, 30],
                ['SNK-004', 'Instant Noodles Pack', 'Snacks',
                    2800, 4000, 20, 18],
                ['HOU-001', 'Dish Soap 500ml', 'Household',
                    8000, 12500, 12, 50],
                ['HOU-002', 'Laundry Detergent 800g', 'Household',
                    16000, 24000, 10, 25],
                ['HOU-003', 'Paper Towels 2 Rolls', 'Household',
                    11000, 17000, 15, 12],
            ];
            $products = [];
            foreach ($catalog as $row) {
                [$sku, $name, $category, $cost, $selling,
                    $reorder, $opening] = $row;
                $products[$sku] = [
                    'product' => Product::query()->create([
                        'tenant_id' => $tenant->id,
                        'category_id' => $categories[$category]->id,
                        'unit_id' => $pcs->id,
                        'sku' => $sku,
                        'name' => $name,
                        'cost_price' => $cost,
                        'selling_price' => $selling,
                        'reorder_level' => $reorder,
                        'track_inventory' => true,
                        'status' => 'active',
                    ]),
                    'opening' => $opening,
                ];
            }

            $supplier = Supplier::query()->create([
                'tenant_id' => $tenant->id,
                'code' => 'SUP-001',
                'name' => 'PT Sumber Demo',
                'contact_person' => 'Demo Contact',
                'email' => 'sales@supplier-demo.test',
                'status' => 'active',
            ]);
            Supplier::query()->create([
                'tenant_id' => $tenant->id,
                'code' => 'SUP-002',
                'name' => 'CV Mitra Contoh',
                'email' => 'hello@mitra-demo.test',
                'status' => 'active',
            ]);
            $customer = Customer::query()->create([
                'tenant_id' => $tenant->id,
                'code' => 'CUS-001',
                'name' => 'Toko Berkah Demo',
                'email' => 'order@toko-demo.test',
                'status' => 'active',
            ]);
            Customer::query()->create([
                'tenant_id' => $tenant->id,
                'code' => 'CUS-002',
                'name' => 'Warung Sejahtera Demo',
                'email' => 'buy@warung-demo.test',
                'status' => 'active',
            ]);

            // Opening stock arrives through a received purchase order,
            // posted to the ledger by InventoryService like the UI does.
            $purchase = $this->purchaseOrder(
                $tenant, $supplier, $warehouse, $location, $owner,
                'PO-DEMO-001', 'received',
            );
            $total = 0;
            foreach ($products as $entry) {
                $product = $entry['product'];
                $quantity = $entry['opening'];
                $lineTotal = $quantity * (float) $product->cost_price;
                $total += $lineTotal;
                $purchase->items()->create([
                    'tenant_id' => $tenant->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'received_quantity' => $quantity,
                    'unit_cost' => $product->cost_price,
                    'line_total' => $lineTotal,
                ]);
                $inventory->receive(
                    $tenant, $product, $warehouse, $quantity, $owner,
                    'receipt', (string) $product->cost_price,
                    $purchase->order_number,
                    'Goods received against purchase order '
                        .$purchase->order_number,
                    $location,
                );
            }
            $purchase->update([
                'subtotal' => $total,
                'total_amount' => $total,
            ]);

            // A pending purchase order for the low-stock products.
            $pendingPurchase = $this->purchaseOrder(
                $tenant, $supplier, $warehouse, $location, $owner,
                'PO-DEMO-002', 'ordered',
            );
            $total = 0;
            foreach (['SNK-004' => 50, 'HOU-003' => 40] as $sku => $qty) {
                $product = $products[$sku]['product'];
                $lineTotal = $qty * (float) $product->cost_price;
                $total += $lineTotal;
                $pendingPurchase->items()->create([
                    'tenant_id' => $tenant->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'received_quantity' => 0,
                    'unit_cost' => $product->cost_price,
                    'line_total' => $lineTotal,
                ]);
            }
            $pendingPurchase->update([
                'subtotal' => $total,
                'total_amount' => $total,
            ]);

            // One fulfilled sale, issued through the ledger.
            $sale = $this->salesOrder(
                $tenant, $customer, $warehouse, $location, $member,
                'SO-DEMO-001', 'fulfilled',
            );
            $total = 0;
            $sold = ['BEV-001' => 20, 'BEV-002' => 10, 'SNK-004' => 5];
            foreach ($sold as $sku => $qty) {
                $product = $products[$sku]['product'];
                $lineTotal = $qty * (float) $product->selling_price;
                $total += $lineTotal;
                $sale->items()->create([
                    'tenant_id' => $tenant->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'unit_price' => $product->selling_price,
                    'line_total' => $lineTotal,
                ]);
                $inventory->issue(
                    $tenant, $product, $warehouse, $qty, $member,
                    'sale', $sale->order_number,
                    'Fulfilled sales order '.$sale->order_number,
                    $location,
                );
            }
            $sale->update(['subtotal' => $total, 'total_amount' => $total]);

            // One confirmed sale waiting to be fulfilled.
            $pendingSale = $this->salesOrder(
                $tenant, $customer, $warehouse, $location, $member,
                'SO-DEMO-002', 'confirmed',
            );
            $product = $products['BEV-001']['product'];
            $pendingSale->items()->create([
                'tenant_id' => $tenant->id,
                'product_id' => $product->id,
                'quantity' => 15,
                'unit_price' => $product->selling_price,
                'line_total' => 15 * (float) $product->selling_price,
            ]);
            $pendingSale->update([
                'subtotal' => 15 * (float) $product->selling_price,
                'total_amount' => 15 * (float) $product->selling_price,
            ]);
        });

        $this->command?->info(
            'Demo workspace seeded: owner@demo.test / member@demo.test, '
            .'password "'.self::PASSWORD.'".'
        );
    }

    private function demoUser(string $name, string $email): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
            ],
        );
    }

    private function purchaseOrder(
        Tenant $tenant,
        Supplier $supplier,
        Warehouse $warehouse,
        WarehouseLocation $location,
        User $actor,
        string $number,
        string $status,
    ): PurchaseOrder {
        return PurchaseOrder::query()->create([
            'tenant_id' => $tenant->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => $number,
            'status' => $status,
            'ordered_at' => now(),
            'subtotal' => 0,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
        ]);
    }

    private function salesOrder(
        Tenant $tenant,
        Customer $customer,
        Warehouse $warehouse,
        WarehouseLocation $location,
        User $actor,
        string $number,
        string $status,
    ): SalesOrder {
        return SalesOrder::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'created_by' => $actor->id,
            'order_number' => $number,
            'status' => $status,
            'confirmed_at' => now(),
            'fulfilled_at' => $status === 'fulfilled' ? now() : null,
            'subtotal' => 0,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
        ]);
    }
}
