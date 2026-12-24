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

    public function show(Tenant $tenant): View
    {
        return view('dashboard', ['tenant' => $tenant]);
    }
}
