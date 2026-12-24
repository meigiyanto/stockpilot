<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_workspace_owner_can_add_an_existing_user_as_a_member(): void
    {
        $owner = User::factory()->create();
        $newMember = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->post(route('workspaces.members.store', $tenant->slug), [
            'email' => $newMember->email,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->id,
            'user_id' => $newMember->id,
            'role' => 'member',
        ]);
    }

    public function test_a_regular_member_cannot_manage_workspace_members(): void
    {
        $member = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($member, ['role' => 'member']);

        $response = $this->actingAs($member)->get(route('workspaces.members.index', $tenant->slug));

        $response->assertForbidden();
    }

    public function test_a_workspace_owner_cannot_remove_the_last_owner(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        $response = $this->actingAs($owner)->delete(
            route('workspaces.members.destroy', [$tenant->slug, $owner->id]),
        );

        $response->assertUnprocessable();
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);
    }

    public function test_a_workspace_owner_cannot_manage_a_user_from_another_tenant(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $otherTenant->users()->attach($otherUser, ['role' => 'member']);

        $response = $this->actingAs($owner)->delete(
            route('workspaces.members.destroy', [$tenant->slug, $otherUser->id]),
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $otherTenant->id,
            'user_id' => $otherUser->id,
        ]);
    }
}
