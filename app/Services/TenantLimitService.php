<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

class TenantLimitService
{
    public function assertCanCreate(Tenant $tenant, string $resource): void
    {
        abort_unless(in_array($resource, ['users', 'products', 'warehouses'], true), 500);

        $subscription = $tenant->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('starts_at')
            ->first();

        if (! $subscription) {
            throw ValidationException::withMessages([
                'subscription' => 'This workspace has no active subscription. Choose a plan to continue.',
            ]);
        }

        $limit = $subscription->plan->{'max_'.$resource};

        if ($limit === null) {
            return;
        }

        $count = match ($resource) {
            'users' => $tenant->users()->count(),
            'products' => $tenant->products()->count(),
            'warehouses' => $tenant->branches()->withCount('warehouses')->get()->sum('warehouses_count'),
        };

        if ($count >= $limit) {
            throw ValidationException::withMessages([
                $resource => 'Your current subscription has reached its '.$resource.' limit. Upgrade your plan to add more.',
            ]);
        }
    }
}
