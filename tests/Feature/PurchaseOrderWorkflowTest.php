<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PurchaseOrderWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_purchase_order_create_page_loads_active_warehouse_locations(): void
    {
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create([
            'name' => 'Main Warehouse',
        ]);
        $location = $warehouse->locations()->where('code', 'DEFAULT')->firstOrFail();
        $actor = User::factory()->create();
        $tenant->users()->attach($actor, ['role' => 'owner']);

        $this->actingAs($actor)
            ->get(route('workspaces.purchase-orders.create', $tenant->slug))
            ->assertOk()
            ->assertSee('Main Warehouse')
            ->assertSee('DEFAULT')
            ->assertSee($location->name);
    }
}
