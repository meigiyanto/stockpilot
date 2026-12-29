<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ResponsiveTablesTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function workspaceOwner(): array
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();
        $owner->tenants()->attach($tenant, ['role' => 'owner']);

        return [$tenant, $owner];
    }

    public function test_workspace_table_pages_wrap_tables_in_responsive_containers(): void
    {
        [$tenant, $owner] = $this->workspaceOwner();

        foreach ([
            'workspaces.inventory.index' => 3,
            'workspaces.reports.index' => 4,
            'workspaces.products.index' => 1,
            'workspaces.purchase-orders.index' => 1,
            'workspaces.sales-orders.index' => 1,
            'workspaces.stock-transfers.index' => 1,
            'workspaces.stock-adjustments.index' => 1,
            'workspaces.billing.index' => 1,
        ] as $route => $tables) {
            $response = $this->actingAs($owner)
                ->get(route($route, $tenant->slug))
                ->assertOk();

            $this->assertSame(
                $tables,
                substr_count($response->getContent(), 'data-responsive-table'),
                "Route {$route} should wrap {$tables} table(s).",
            );
        }
    }

    public function test_platform_plans_table_is_responsive(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)
            ->get(route('platform.plans.index'))
            ->assertOk()
            ->assertSee('data-responsive-table', false)
            ->assertSee('table-responsive', false);
    }

    public function test_desktop_sidebar_collapse_controls_render_in_both_sidebars(): void
    {
        [$tenant, $owner] = $this->workspaceOwner();
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($owner)
            ->get(route('workspaces.inventory.index', $tenant->slug))
            ->assertOk()
            ->assertSee('data-sidebar-collapse', false)
            ->assertSee('aria-label="Collapse sidebar"', false)
            ->assertSee('aria-controls="workspace-sidebar"', false)
            ->assertSee('data-sidebar-label', false)
            ->assertSee('title="Inventory"', false)
            ->assertSee('stockpilot.sidebar.collapsed', false);

        $this->actingAs($admin)
            ->get(route('platform.plans.index'))
            ->assertOk()
            ->assertSee('data-sidebar-collapse', false)
            ->assertSee('aria-controls="platform-sidebar"', false)
            ->assertSee('title="Subscription Plans"', false)
            ->assertSee('stockpilot.sidebar.collapsed', false);
    }
}
