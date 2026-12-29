<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantLimitService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TenantMemberController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $this->authorizeOwner($request, $tenant);

        return view('workspaces.members.index', [
            'tenant' => $tenant,
            'members' => $tenant->users()->orderBy('users.name')->paginate(20)->withQueryString(),
        ]);
    }

    public function store(Request $request, Tenant $tenant, TenantLimitService $limits): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        DB::transaction(function () use ($request, $tenant, $validated, $limits): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($request, $tenant);
            $limits->assertCanCreate($tenant, 'users');

            $user = User::query()->where('email', strtolower(trim($validated['email'])))->firstOrFail();
            abort_if($tenant->users()->whereKey($user->id)->exists(), 422, 'This user is already a member.');

            $tenant->users()->attach($user, ['role' => 'member']);
        });

        return back()->with('status', 'Member added successfully.');
    }

    public function update(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['owner', 'member'])],
        ]);

        DB::transaction(function () use ($request, $tenant, $user, $validated): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($request, $tenant);

            $membership = $tenant->users()->whereKey($user->id)->firstOrFail();
            if ($membership->pivot->role === 'owner' && $validated['role'] === 'member') {
                abort_if($tenant->users()->wherePivot('role', 'owner')->count() <= 1, 422, 'A workspace must have at least one owner.');
            }

            $tenant->users()->updateExistingPivot($user->id, ['role' => $validated['role']]);
        });

        return back()->with('status', 'Member role updated successfully.');
    }

    public function destroy(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $tenant, $user): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($request, $tenant);

            $membership = $tenant->users()->whereKey($user->id)->firstOrFail();
            if ($membership->pivot->role === 'owner') {
                abort_if($tenant->users()->wherePivot('role', 'owner')->count() <= 1, 422, 'A workspace must have at least one owner.');
            }

            $tenant->users()->detach($user->id);
        });

        return back()->with('status', 'Member removed successfully.');
    }

    private function authorizeOwner(Request $request, Tenant $tenant): void
    {
        $isOwner = $request->user()->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        abort_unless($isOwner, 403);
    }
}
