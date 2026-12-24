<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_an_authenticated_member_can_open_an_active_workspace(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create(['name' => 'Northwind']);
        $user->tenants()->attach($tenant, ['role' => 'owner']);

        $response = $this->actingAs($user)->get(route('workspaces.show', $tenant->slug));

        $response->assertOk();
        $response->assertSee('Northwind');
    }

    public function test_a_user_cannot_open_a_workspace_they_do_not_belong_to(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();

        $response = $this->actingAs($user)->get(route('workspaces.show', $tenant->slug));

        $response->assertNotFound();
    }

    public function test_a_member_cannot_open_an_inactive_workspace(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create(['status' => 'inactive']);
        $user->tenants()->attach($tenant, ['role' => 'owner']);

        $response = $this->actingAs($user)->get(route('workspaces.show', $tenant));

        $response->assertNotFound();
    }

    public function test_workspace_selection_lists_only_active_memberships(): void
    {
        $user = User::factory()->create();
        $activeTenant = Tenant::factory()->create(['name' => 'Active Workspace']);
        $inactiveTenant = Tenant::factory()->create(['name' => 'Inactive Workspace', 'status' => 'inactive']);
        $unrelatedTenant = Tenant::factory()->create(['name' => 'Unrelated Workspace']);

        $user->tenants()->attach($activeTenant, ['role' => 'owner']);
        $user->tenants()->attach($inactiveTenant, ['role' => 'member']);

        $response = $this->actingAs($user)->get(route('workspaces.index'));

        $response->assertOk();
        $response->assertSee('Active Workspace');
        $response->assertDontSee('Inactive Workspace');
        $response->assertDontSee('Unrelated Workspace');

        $this->assertSame(['Active Workspace'], $user->fresh()->tenants()
            ->where('tenants.status', 'active')
            ->orderBy('tenants.name')
            ->pluck('tenants.name')
            ->all());
    }
}
