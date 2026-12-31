<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PlatformAdminPlanTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function planPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Growth',
            'slug' => 'growth',
            'description' => 'For growing teams.',
            'currency' => 'IDR',
            'monthly_price' => 99000,
            'yearly_price' => 990000,
            'max_users' => 10,
            'max_products' => 500,
            'max_warehouses' => 5,
            'features_text' => "Inventory ledger\nBasic reports",
            'is_active' => 1,
            'sort_order' => 1,
        ], $overrides);
    }

    public function test_platform_admin_can_create_update_and_delete_a_plan(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)
            ->get(route('platform.plans.index'))
            ->assertOk();
        $this->actingAs($admin)
            ->post(route('platform.plans.store'), $this->planPayload())
            ->assertRedirect(route('platform.plans.index'));

        $plan = SubscriptionPlan::query()->where('slug', 'growth')->firstOrFail();
        $this->assertSame(99000, $plan->monthly_price);
        $this->assertSame(['Inventory ledger', 'Basic reports'], $plan->features);

        $this->actingAs($admin)->put(
            route('platform.plans.update', $plan->id),
            $this->planPayload(['monthly_price' => 129000, 'max_users' => 20]),
        )->assertRedirect(route('platform.plans.index'));
        $plan->refresh();
        $this->assertSame(129000, $plan->monthly_price);
        $this->assertSame(20, $plan->max_users);

        $this->actingAs($admin)
            ->delete(route('platform.plans.destroy', $plan->id))
            ->assertRedirect(route('platform.plans.index'));
        $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);
    }

    public function test_plan_pages_render_platform_admin_sidebar(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $plan = SubscriptionPlan::query()->create([
            'name' => 'Growth', 'slug' => 'growth', 'currency' => 'IDR',
            'monthly_price' => 99000, 'is_active' => true, 'sort_order' => 1,
        ]);

        foreach ([
            route('platform.plans.index'),
            route('platform.plans.create'),
            route('platform.plans.edit', $plan->id),
        ] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('id="platform-sidebar"', false)
                ->assertSee('data-sidebar-toggle', false)
                ->assertSee('Subscription Plans')
                ->assertSee('Back to Dashboard')
                ->assertSee($admin->email);
        }
    }

    public function test_non_admin_cannot_access_platform_plans(): void
    {
        $user = User::factory()->create(['is_platform_admin' => false]);
        $plan = SubscriptionPlan::query()->create([
            'name' => 'Growth', 'slug' => 'growth', 'currency' => 'IDR',
            'monthly_price' => 99000, 'is_active' => true, 'sort_order' => 1,
        ]);

        $this->actingAs($user)->get(route('platform.plans.index'))
            ->assertForbidden();
        $this->actingAs($user)->get(route('platform.plans.create'))
            ->assertForbidden();
        $this->actingAs($user)
            ->get(route('platform.plans.edit', $plan->id))
            ->assertForbidden();
        $this->actingAs($user)
            ->post(route('platform.plans.store'), $this->planPayload([
                'slug' => 'sneaky',
            ]))->assertForbidden();
        $this->actingAs($user)->put(
            route('platform.plans.update', $plan->id),
            $this->planPayload(['monthly_price' => 1]),
        )->assertForbidden();
        $this->actingAs($user)
            ->delete(route('platform.plans.destroy', $plan->id))
            ->assertForbidden();

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $plan->id, 'monthly_price' => 99000,
        ]);
        $this->assertDatabaseMissing('subscription_plans', ['slug' => 'sneaky']);
    }

    public function test_guest_is_redirected_from_platform_plans(): void
    {
        $this->get(route('platform.plans.index'))
            ->assertRedirect(route('login'));
    }
}
