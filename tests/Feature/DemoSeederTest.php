<?php

namespace Tests\Feature;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_demo_seeder_creates_a_working_demo_workspace(): void
    {
        $this->seed(DemoSeeder::class);

        $tenant = Tenant::query()->where('slug', 'demo-trading')
            ->firstOrFail();
        $owner = User::query()->where('email', 'owner@demo.test')
            ->firstOrFail();
        $member = User::query()->where('email', 'member@demo.test')
            ->firstOrFail();

        $this->assertTrue(Auth::attempt([
            'email' => 'owner@demo.test',
            'password' => DemoSeeder::PASSWORD,
        ]));
        $this->assertTrue($owner->isTenantOwner($tenant));
        $this->assertFalse($member->isTenantOwner($tenant));
        $this->assertSame(2, $tenant->users()->count());
        $this->assertSame(10, $tenant->products()->count());
        $this->assertSame(1, Warehouse::query()
            ->where('tenant_id', $tenant->id)->count());
        $this->assertSame(2, $tenant->suppliers()->count());
        $this->assertSame(2, $tenant->customers()->count());

        // Opening stock came through the ledger: 10 receipts for the
        // received purchase order and 3 issues for the fulfilled sale.
        $this->assertSame(13, StockMovement::query()
            ->where('tenant_id', $tenant->id)->count());
        $this->assertSame('received', $tenant->purchaseOrders()
            ->where('order_number', 'PO-DEMO-001')->value('status'));
        $this->assertSame('fulfilled', $tenant->salesOrders()
            ->where('order_number', 'SO-DEMO-001')->value('status'));

        $water = Product::query()->where('tenant_id', $tenant->id)
            ->where('sku', 'BEV-001')->firstOrFail();
        $this->assertSame(100.0, (float) InventoryStock::query()
            ->where('tenant_id', $tenant->id)
            ->where('product_id', $water->id)->sum('quantity'));

        // Dashboard shows real, non-zero demo figures.
        $this->actingAs($owner)
            ->get(route('workspaces.show', $tenant->slug))
            ->assertOk()
            ->assertSee('Demo Trading Co.')
            ->assertSee('Mineral Water 600ml');
    }

    public function test_demo_seeder_is_safe_to_run_twice(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(1, Tenant::query()
            ->where('slug', 'demo-trading')->count());
        $this->assertSame(2, User::query()
            ->whereIn('email', ['owner@demo.test', 'member@demo.test'])
            ->count());
        $this->assertSame(13, StockMovement::query()->count());
    }

    public function test_database_seeder_does_not_create_demo_accounts(): void
    {
        $this->seed();

        $this->assertSame(0, User::query()
            ->whereIn('email', ['owner@demo.test', 'member@demo.test'])
            ->count());
        $this->assertSame(0, Tenant::query()
            ->where('slug', 'demo-trading')->count());
    }
}
