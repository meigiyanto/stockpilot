<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_belong_to_multiple_tenants(): void
    {
        $user = User::factory()->create();
        $firstTenant = Tenant::factory()->create();
        $secondTenant = Tenant::factory()->create();

        $user->tenants()->attach($firstTenant, ['role' => 'owner']);
        $user->tenants()->attach($secondTenant, ['role' => 'member']);

        $this->assertCount(2, $user->fresh()->tenants);
        $this->assertSame('owner', $user->fresh()->tenants->find($firstTenant->id)->pivot->role);
        $this->assertSame('member', $user->fresh()->tenants->find($secondTenant->id)->pivot->role);
    }

    public function test_a_tenant_can_list_its_members(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $tenant->users()->attach($owner, ['role' => 'owner']);
        $tenant->users()->attach($member, ['role' => 'member']);

        $this->assertCount(2, $tenant->fresh()->users);
        $this->assertSame('owner', $tenant->fresh()->users->find($owner->id)->pivot->role);
    }

    public function test_a_user_cannot_be_added_to_the_same_tenant_twice(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();

        $user->tenants()->attach($tenant);

        $this->expectException(UniqueConstraintViolationException::class);

        $user->tenants()->attach($tenant);
    }
}
