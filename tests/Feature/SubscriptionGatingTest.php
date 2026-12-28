<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionGatingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function ownerAndTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);

        return [$owner, $tenant];
    }

    private function setPlanLimits(Tenant $tenant, array $limits): void
    {
        $tenant->subscriptions()->firstOrFail()->plan->update($limits);
    }

    public function test_expired_workspace_is_read_only_but_billing_stays_open(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $tenant->subscriptions()->update([
            'status' => 'expired',
            'ends_at' => now()->subDay(),
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.products.index', $tenant->slug))
            ->assertOk();
        $this->actingAs($owner)
            ->get(route('workspaces.billing.index', $tenant->slug))
            ->assertOk();

        $this->actingAs($owner)
            ->post(route('workspaces.categories.store', $tenant->slug), [
                'name' => 'Beverages',
                'status' => 'active',
            ])
            ->assertRedirect(route('workspaces.billing.index', $tenant->slug))
            ->assertSessionHasErrors('subscription');
        $this->assertDatabaseMissing('categories', [
            'tenant_id' => $tenant->id,
            'name' => 'Beverages',
        ]);
    }

    public function test_user_limit_is_enforced_when_adding_a_member(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $this->setPlanLimits($tenant, ['max_users' => 1]);
        $candidate = User::factory()->create();

        $this->actingAs($owner)
            ->post(route('workspaces.members.store', $tenant->slug), [
                'email' => $candidate->email,
            ])
            ->assertSessionHasErrors('users');

        $this->assertDatabaseMissing('tenant_user', [
            'tenant_id' => $tenant->id,
            'user_id' => $candidate->id,
        ]);
    }

    public function test_product_limit_is_enforced_when_creating_a_product(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        Product::factory()->forTenant($tenant)->create();
        $this->setPlanLimits($tenant, ['max_products' => 1]);
        $unit = Unit::factory()->for($tenant)->create();

        $this->actingAs($owner)
            ->post(route('workspaces.products.store', $tenant->slug), [
                'unit_id' => $unit->id,
                'sku' => 'OVER-LIMIT-1',
                'name' => 'Over Limit Product',
                'cost_price' => 1000,
                'selling_price' => 2000,
                'reorder_level' => 0,
                'track_inventory' => 1,
                'status' => 'active',
            ])
            ->assertSessionHasErrors('products');

        $this->assertSame(1, $tenant->products()->count());
    }

    public function test_warehouse_limit_is_enforced_when_creating_a_warehouse(): void
    {
        [$owner, $tenant] = $this->ownerAndTenant();
        $branch = Branch::factory()->for($tenant)->create();
        Warehouse::factory()->forBranch($branch)->create();
        $this->setPlanLimits($tenant, ['max_warehouses' => 1]);

        $this->actingAs($owner)->post(
            route('workspaces.branches.warehouses.store', [$tenant->slug, $branch->id]),
            [
                'name' => 'Second Warehouse',
                'code' => 'WH-SECOND',
                'address' => 'Jakarta',
                'status' => 'active',
            ],
        )->assertSessionHasErrors('warehouses');

        $this->assertSame(1, Warehouse::query()
            ->where('tenant_id', $tenant->id)->count());
    }

    public function test_expire_command_expires_ended_subscriptions_and_pending_payments(): void
    {
        [, $tenant] = $this->ownerAndTenant();
        $ended = $tenant->subscriptions()->firstOrFail();
        $ended->update(['ends_at' => now()->subHour()]);

        $pending = $tenant->subscriptions()->create([
            'subscription_plan_id' => $ended->subscription_plan_id,
            'status' => 'pending',
            'billing_cycle' => 'monthly',
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $pending->id,
            'order_id' => 'TEST-ORDER-EXPIRE',
            'provider' => 'midtrans',
            'amount' => 99000,
            'currency' => 'IDR',
            'status' => 'pending',
            'expired_at' => now()->subHour(),
        ]);
        $future = $tenant->subscriptions()->create([
            'subscription_plan_id' => $ended->subscription_plan_id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->artisan('subscriptions:expire')->assertExitCode(0);

        $this->assertSame('expired', $ended->refresh()->status);
        $this->assertSame('expired', $pending->refresh()->status);
        $this->assertSame('expired', $payment->refresh()->status);
        $this->assertSame('active', $future->refresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'billing.subscription.expired',
        ]);
    }
}
