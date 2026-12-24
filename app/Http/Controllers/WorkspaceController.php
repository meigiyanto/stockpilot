<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $tenants = $request->user()
            ->tenants()
            ->where('tenants.status', 'active')
            ->orderBy('tenants.name')
            ->get();

        return view('workspaces.index', ['tenants' => $tenants]);
    }

    public function show(Request $request, Tenant $tenant): View
    {
        $isTenantOwner = $request->user()->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        return view('dashboard', [
            'tenant' => $tenant,
            'isTenantOwner' => $isTenantOwner,
        ]);
    }
}
