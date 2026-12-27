<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || str_starts_with((string) $request->route()?->getName(), 'workspaces.billing.')) {
            return $next($request);
        }

        $tenant = $request->route('tenant');

        abort_unless($tenant instanceof Tenant, 404);

        $hasActiveSubscription = $tenant->subscriptions()
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->exists();

        if (! $hasActiveSubscription) {
            $errors = ['subscription' => 'This workspace is in read-only mode. Activate a subscription to make changes.'];

            if (! $request->user()->isTenantOwner($tenant)) {
                return redirect()
                    ->back(fallback: route('workspaces.show', $tenant->slug))
                    ->withErrors($errors);
            }

            return redirect()
                ->route('workspaces.billing.index', $tenant->slug)
                ->withErrors($errors);
        }

        return $next($request);
    }
}
