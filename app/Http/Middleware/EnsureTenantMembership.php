<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');

        abort_unless($tenant instanceof Tenant, 404);
        abort_unless($tenant->status === 'active', 404);
        abort_unless($request->user()->tenants()->whereKey($tenant->getKey())->exists(), 404);

        $request->attributes->set('currentTenant', $tenant);

        return $next($request);
    }
}
