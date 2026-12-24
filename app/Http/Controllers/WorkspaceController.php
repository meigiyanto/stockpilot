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
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        return view('workspaces.index', ['tenants' => $tenants]);
    }

    public function show(Request $request): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('currentTenant');

        return view('dashboard', ['tenant' => $tenant]);
    }
}
