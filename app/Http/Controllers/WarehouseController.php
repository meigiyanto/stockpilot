<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\TenantLimitService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index(Tenant $tenant, Branch $branch): View
    {
        return view('workspaces.warehouses.index', [
            'tenant' => $tenant,
            'branch' => $branch,
            'warehouses' => $branch->warehouses()->withCount('locations')->orderBy('name')->get(),
        ]);
    }

    public function create(Tenant $tenant, Branch $branch): View
    {
        return view('workspaces.warehouses.create', compact('tenant', 'branch'));
    }

    public function store(Request $request, Tenant $tenant, Branch $branch, TenantLimitService $limits): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $branch, $limits, $request): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $limits->assertCanCreate($tenant, 'warehouses');
            $branch->warehouses()->create([
                ...$this->validatedData($request, $tenant),
                'tenant_id' => $tenant->id,
            ]);
        });

        return redirect()->route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id])
            ->with('status', 'Warehouse created successfully.');
    }

    public function edit(Tenant $tenant, Branch $branch, Warehouse $warehouse): View
    {
        return view('workspaces.warehouses.edit', compact('tenant', 'branch', 'warehouse'));
    }

    public function update(Request $request, Tenant $tenant, Branch $branch, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->validatedData($request, $tenant, $warehouse));

        return redirect()->route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id])
            ->with('status', 'Warehouse updated successfully.');
    }

    public function destroy(Tenant $tenant, Branch $branch, Warehouse $warehouse): RedirectResponse
    {
        abort_if(
            $warehouse->purchaseOrders()->exists() || $warehouse->salesOrders()->exists() || $warehouse->outgoingTransfers()->exists() || $warehouse->incomingTransfers()->exists() || $warehouse->stockAdjustments()->exists() || $warehouse->locations()->where(fn ($query) => $query->whereHas('stocks')->orWhereHas('movements'))->exists(),
            422,
            'This warehouse contains inventory records and cannot be deleted.',
        );

        $warehouse->locations()->delete();
        $warehouse->delete();

        return redirect()->route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id])
            ->with('status', 'Warehouse deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('warehouses')->where('tenant_id', $tenant->id)->ignore($warehouse),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
