<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $logs = $tenant->auditLogs()
            ->with('user')
            ->when($request->filled('event'), fn ($query) => $query->where('event', 'like', '%'.$request->string('event')->trim().'%'))
            ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->integer('user_id')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('date_to')))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $users = $tenant->users()->orderBy('name')->get(['users.id', 'users.name']);

        return view('workspaces.audit-logs.index', compact('tenant', 'logs', 'users'));
    }
}
