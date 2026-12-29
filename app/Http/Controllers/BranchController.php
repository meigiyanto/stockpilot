<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index(Tenant $tenant): View
    {
        return view('workspaces.branches.index', [
            'tenant' => $tenant,
            'branches' => $tenant->branches()->withCount('warehouses')->orderBy('name')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.branches.create', ['tenant' => $tenant]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $tenant->branches()->create($this->validatedData($request, $tenant));

        return redirect()->route('workspaces.branches.index', $tenant->slug)
            ->with('status', 'Branch created successfully.');
    }

    public function edit(Tenant $tenant, Branch $branch): View
    {
        return view('workspaces.branches.edit', compact('tenant', 'branch'));
    }

    public function update(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        $data = $this->validatedData($request, $tenant, $branch);

        DB::transaction(function () use ($tenant, $branch, $data): void {
            $lockedBranch = Branch::query()->where('tenant_id', $tenant->id)->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            abort_if($data['status'] === 'inactive' && $lockedBranch->warehouses()->where('status', 'active')->exists(), 422, 'Deactivate all warehouses before deactivating this branch.');
            $lockedBranch->update($data);
        });

        return redirect()->route('workspaces.branches.index', $tenant->slug)
            ->with('status', 'Branch updated successfully.');
    }

    public function destroy(Tenant $tenant, Branch $branch): RedirectResponse
    {
        abort_if($branch->warehouses()->exists(), 422, 'Move or remove this branch’s warehouses before deleting it.');

        $branch->delete();

        return redirect()->route('workspaces.branches.index', $tenant->slug)
            ->with('status', 'Branch deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Branch $branch = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('branches')->where('tenant_id', $tenant->id)->ignore($branch),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
