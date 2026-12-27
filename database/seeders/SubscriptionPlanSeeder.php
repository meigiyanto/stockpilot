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
