<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class BranchManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_workspace_owner_can_create_a_branch(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->post(route('workspaces.branches.store', $tenant->slug), [
            'name' => 'Jakarta Branch',
            'code' => 'JKT-01',
            'country' => 'Indonesia',
            'status' => 'active',
        ]);

        $response->assertRedirect(route('workspaces.branches.index', $tenant->slug));
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->id,
            'name' => 'Jakarta Branch',
            'code' => 'JKT-01',
        ]);
    }

    public function test_a_workspace_owner_can_update_a_branch(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create(['code' => 'OLD-01']);
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->put(route('workspaces.branches.update', [$tenant->slug, $branch->id]), [
            'name' => 'Updated Branch',
            'code' => 'NEW-01',
            'country' => 'Indonesia',
            'status' => 'inactive',
        ]);

        $response->assertRedirect(route('workspaces.branches.index', $tenant->slug));
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'name' => 'Updated Branch',
            'code' => 'NEW-01',
            'status' => 'inactive',
        ]);
    }

    public function test_a_regular_member_can_view_but_not_manage_branches(): void
    {
        $member = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($member, ['role' => 'member']);

        $this->actingAs($member)
            ->get(route('workspaces.branches.index', $tenant->slug))
            ->assertOk();

        $this->actingAs($member)
            ->post(route('workspaces.branches.store', $tenant->slug), [])
            ->assertForbidden();
    }

    public function test_a_workspace_owner_cannot_open_a_branch_from_another_tenant(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $otherBranch = Branch::factory()->for($otherTenant)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->get(route('workspaces.branches.edit', [$tenant->slug, $otherBranch->id]));

        $response->assertNotFound();
    }

    public function test_a_branch_with_warehouses_cannot_be_deleted(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $branch = Branch::factory()->for($tenant)->create();
        Warehouse::factory()->forBranch($branch)->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->delete(route('workspaces.branches.destroy', [$tenant->slug, $branch->id]));

        $response->assertUnprocessable();
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    }

    public function test_branch_codes_must_be_unique_within_a_workspace(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        Branch::factory()->for($tenant)->create(['code' => 'DUP-01']);
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->post(route('workspaces.branches.store', $tenant->slug), [
            'name' => 'Duplicate Branch',
            'code' => 'DUP-01',
            'country' => 'Indonesia',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('branches', [
            'tenant_id' => $tenant->id,
            'name' => 'Duplicate Branch',
        ]);
    }

    public function test_branch_list_is_paginated_and_keeps_query_parameters(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        Branch::factory()->for($tenant)->count(21)->create();

        $response = $this->actingAs($owner)
            ->get(route('workspaces.branches.index', $tenant->slug).'?page=2&status=active')
            ->assertOk()
            ->assertSee('status=active', false);

        $branches = $response->viewData('branches');
        $this->assertSame(2, $branches->currentPage());
        $this->assertSame(10, $branches->perPage());
        $this->assertCount(10, $branches->items());
    }
}
