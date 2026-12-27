<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AuditLogController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $dateFrom = isset($filters['date_from']) ? Carbon::parse($filters['date_from'], config('app.business_timezone'))->startOfDay()->utc() : null;
        $dateTo = isset($filters['date_to']) ? Carbon::parse($filters['date_to'], config('app.business_timezone'))->endOfDay()->utc() : null;

        $logs = $tenant->auditLogs()
            ->with('user')
            ->when($filters['event'] ?? null, fn ($query, $event) => $query->where('event', 'like', '%'.$event.'%'))
            ->when($filters['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($dateFrom, fn ($query, $date) => $query->where('created_at', '>=', $date))
            ->when($dateTo, fn ($query, $date) => $query->where('created_at', '<=', $date))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $users = $tenant->users()->orderBy('name')->get(['users.id', 'users.name']);

        return view('workspaces.audit-logs.index', compact('tenant', 'logs', 'users'));
    }
}
