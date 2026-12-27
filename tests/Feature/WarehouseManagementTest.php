<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class WarehouseManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_workspace_owner_can_create_a_warehouse_for_a_branch(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->post(
            route('workspaces.branches.warehouses.store', [$tenant->slug, $branch->id]),
            [
                'name' => 'Main Warehouse',
                'code' => 'WH-MAIN',
                'address' => 'Jakarta',
                'status' => 'active',
            ],
        );

        $response->assertRedirect(route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]));
        $this->assertDatabaseHas('warehouses', [
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
        ]);
    }

    public function test_a_regular_member_can_view_but_not_manage_warehouses(): void
    {
        $member = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $tenant->users()->attach($member, ['role' => 'member']);

        $this->actingAs($member)->get(
            route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]),
        )->assertOk();

        $this->actingAs($member)->post(
            route('workspaces.branches.warehouses.store', [$tenant->slug, $branch->id]),
            [],
        )->assertForbidden();
    }

    public function test_a_workspace_owner_cannot_open_a_branch_from_another_tenant(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $otherBranch = Branch::factory()->for($otherTenant)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->get(
            route('workspaces.branches.warehouses.index', [$tenant->slug, $otherBranch->id]),
        );

        $response->assertNotFound();
    }

    public function test_a_warehouse_cannot_be_accessed_through_another_branch(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $otherBranch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->get(
            route('workspaces.branches.warehouses.edit', [$tenant->slug, $otherBranch->id, $warehouse->id]),
        );

        $response->assertNotFound();
    }

    public function test_a_workspace_owner_can_update_a_warehouse(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        $warehouse = Warehouse::factory()->forBranch($branch)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->put(
            route('workspaces.branches.warehouses.update', [$tenant->slug, $branch->id, $warehouse->id]),
            [
                'name' => 'Updated Warehouse',
                'code' => 'WH-UPDATED',
                'address' => 'Bandung',
                'status' => 'inactive',
            ],
        );

        $response->assertRedirect(route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]));
        $this->assertDatabaseHas('warehouses', [
            'id' => $warehouse->id,
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Updated Warehouse',
            'status' => 'inactive',
        ]);
    }

    public function test_the_database_rejects_a_warehouse_linked_to_another_tenants_branch(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $otherBranch = Branch::factory()->for($otherTenant)->create();

        $this->expectException(QueryException::class);

        Warehouse::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $otherBranch->id,
            'name' => 'Invalid Warehouse',
            'code' => 'WH-INVALID',
            'status' => 'active',
        ]);
    }
}
