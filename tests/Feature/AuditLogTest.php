<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_workspace_write_is_recorded_in_the_audit_log(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->post(
            route('workspaces.categories.store', $tenant->slug),
            ['name' => 'Beverages', 'status' => 'active'],
        )->assertRedirect();

        $log = AuditLog::query()
            ->where('tenant_id', $tenant->id)
            ->where('event', 'workspaces.categories.store')
            ->firstOrFail();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame('POST', $log->properties['method']);
        $this->assertSame(302, $log->properties['status_code']);
    }

    public function test_read_requests_are_not_recorded(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)
            ->get(route('workspaces.categories.index', $tenant->slug))
            ->assertOk();

        $this->assertSame(0, AuditLog::query()
            ->where('tenant_id', $tenant->id)->count());
    }

    public function test_audit_log_page_only_shows_own_tenant_events(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $otherTenant = Tenant::factory()->create();

        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'event' => 'workspaces.products.store',
            'properties' => ['method' => 'POST', 'status_code' => 302],
        ]);
        AuditLog::query()->create([
            'tenant_id' => $otherTenant->id,
            'event' => 'foreign.tenant.event',
            'properties' => ['method' => 'POST', 'status_code' => 302],
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.audit-logs.index', $tenant->slug))
            ->assertOk()
            ->assertSee('workspaces.products.store')
            ->assertDontSee('foreign.tenant.event');
    }
}
