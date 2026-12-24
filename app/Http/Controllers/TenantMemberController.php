<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TenantMemberController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $this->authorizeOwner($request, $tenant);

        return view('workspaces.members.index', [
            'tenant' => $tenant,
            'members' => $tenant->users()->orderBy('users.name')->get(),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorizeOwner($request, $tenant);
        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
        ]);

        $user = User::where('email', $validated['email'])->firstOrFail();
        abort_if($tenant->users()->whereKey($user->id)->exists(), 422, 'This user is already a member.');

        $tenant->users()->attach($user, ['role' => 'member']);

        return back()->with('status', 'Member added successfully.');
    }

    public function update(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->authorizeOwner($request, $tenant);
        abort_unless($tenant->users()->whereKey($user->id)->exists(), 404);

        $validated = $request->validate([
            'role' => ['required', Rule::in(['owner', 'member'])],
        ]);

        $currentRole = $tenant->users()->whereKey($user->id)->firstOrFail()->pivot->role;
        if ($currentRole === 'owner' && $validated['role'] === 'member') {
            abort_if($tenant->users()->wherePivot('role', 'owner')->count() <= 1, 422, 'A workspace must have at least one owner.');
        }

        $tenant->users()->updateExistingPivot($user->id, ['role' => $validated['role']]);

        return back()->with('status', 'Member role updated successfully.');
    }

    public function destroy(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->authorizeOwner($request, $tenant);
        abort_unless($tenant->users()->whereKey($user->id)->exists(), 404);

        $membership = $tenant->users()->whereKey($user->id)->firstOrFail();
        if ($membership->pivot->role === 'owner') {
            abort_if($tenant->users()->wherePivot('role', 'owner')->count() <= 1, 422, 'A workspace must have at least one owner.');
        }

        $tenant->users()->detach($user->id);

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
