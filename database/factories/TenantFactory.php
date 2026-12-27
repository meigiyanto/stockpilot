<?php

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function configure(): static
    {
        return $this->afterCreating(function (Tenant $tenant): void {
            $plan = SubscriptionPlan::query()->firstOrCreate(
                ['slug' => 'testing-unlimited'],
                [
                    'name' => 'Testing Unlimited',
                    'description' => 'An unrestricted subscription for automated tests.',
                    'currency' => 'IDR',
                    'monthly_price' => 0,
                    'yearly_price' => 0,
                    'max_users' => null,
                    'max_products' => null,
                    'max_warehouses' => null,
                    'features' => [],
                    'is_active' => true,
                    'sort_order' => 999,
                ],
            );

            $tenant->subscriptions()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'billing_cycle' => 'monthly',
                'starts_at' => now(),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'status' => 'active',
        ];
    }
}
