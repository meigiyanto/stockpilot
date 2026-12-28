<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $freePlan = SubscriptionPlan::query()->firstOrCreate(
            ['slug' => 'free'],
            [
                'name' => 'Free',
                'description' => 'A starter workspace for small teams.',
                'currency' => 'IDR',
                'monthly_price' => 0,
                'yearly_price' => 0,
                'max_users' => 2,
                'max_products' => 25,
                'max_warehouses' => 1,
                'features' => ['Product catalog', 'Inventory ledger', 'Basic reports'],
                'is_active' => true,
                'sort_order' => 0,
            ],
        );

        // Proposed launch pricing; a platform admin can change these
        // values later. firstOrCreate keeps admin edits on re-seed.
        SubscriptionPlan::query()->firstOrCreate(
            ['slug' => 'pro'],
            [
                'name' => 'Pro',
                'description' => 'For growing teams with multiple warehouses.',
                'currency' => 'IDR',
                'monthly_price' => 49000,
                'yearly_price' => 490000,
                'max_users' => 10,
                'max_products' => 500,
                'max_warehouses' => 5,
                'features' => [
                    'Everything in Free',
                    'Purchase and sales orders',
                    'Stock transfers and adjustments',
                ],
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        SubscriptionPlan::query()->firstOrCreate(
            ['slug' => 'business'],
            [
                'name' => 'Business',
                'description' => 'For larger operations across many branches.',
                'currency' => 'IDR',
                'monthly_price' => 149000,
                'yearly_price' => 1490000,
                'max_users' => 50,
                'max_products' => 5000,
                'max_warehouses' => 25,
                'features' => [
                    'Everything in Pro',
                    'Audit trail',
                    'Operational reports',
                ],
                'is_active' => true,
                'sort_order' => 2,
            ],
        );

        Tenant::query()
            ->whereDoesntHave('subscriptions')
            ->chunkById(100, function ($tenants) use ($freePlan): void {
                foreach ($tenants as $tenant) {
                    DB::transaction(function () use ($tenant, $freePlan): void {
                        Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

                        if (! $tenant->subscriptions()->exists()) {
                            $tenant->subscriptions()->create([
                                'subscription_plan_id' => $freePlan->id,
                                'status' => 'active',
                                'billing_cycle' => 'monthly',
                                'starts_at' => now(),
                            ]);
                        }
                    });
                }
            });
    }
}
