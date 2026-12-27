<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ResponsiveSidebarTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function workspaceUser(string $role, bool $platformAdmin = false): array
    {
        $tenant = Tenant::factory()->create(['name' => 'Sidebar Workspace']);
        $user = User::factory()->create([
            'is_platform_admin' => $platformAdmin,
        ]);
        $user->tenants()->attach($tenant, ['role' => $role]);

        return [$tenant, $user];
    }

    public function test_owner_sees_mobile_drawer_controls_and_owner_menu(): void
    {
        [$tenant, $owner] = $this->workspaceUser('owner');

        $response = $this->actingAs($owner)
            ->get(route('workspaces.show', $tenant->slug));

        $response->assertOk()
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('aria-label="Open navigation menu"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-controls="workspace-sidebar"', false)
            ->assertSee('id="workspace-sidebar"', false)
            ->assertSee('data-sidebar-overlay', false)
            ->assertSee('data-sidebar-close', false)
            ->assertSee('aria-label="Close navigation menu"', false)
            ->assertSee('Sidebar Workspace')
            ->assertSee('Workspace Members')
            ->assertSee('Billing & Subscription')
            ->assertSee('Audit Logs')
            ->assertSee('Sign out');
    }

    public function test_member_drawer_keeps_owner_menu_hidden(): void
    {
        [$tenant, $member] = $this->workspaceUser('member');

        $response = $this->actingAs($member)
            ->get(route('workspaces.inventory.index', $tenant->slug));

        $response->assertOk()
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('id="workspace-sidebar"', false)
            ->assertSee('Inventory')
            ->assertSee('Purchase Orders')
            ->assertSee('Reports')
            ->assertDontSee('Workspace Members')
            ->assertDontSee('Billing & Subscription')
            ->assertDontSee('Audit Logs')
            ->assertDontSee('Platform Plans');
    }

    public function test_platform_admin_sees_platform_plans_in_drawer(): void
    {
        [$tenant, $admin] = $this->workspaceUser('member', true);

        $this->actingAs($admin)
            ->get(route('workspaces.show', $tenant->slug))
            ->assertOk()
            ->assertSee('Platform Plans');
    }

    public function test_pages_without_workspace_have_no_sidebar_drawer(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('data-sidebar-toggle', false)
            ->assertDontSee('id="workspace-sidebar"', false);
    }
}
