<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseLocationController extends Controller
{
    public function index(Tenant $tenant, Branch $branch, Warehouse $warehouse): View
    {
        return view('workspaces.warehouse-locations.index', [
            'tenant' => $tenant,
            'branch' => $branch,
            'warehouse' => $warehouse,
            'locations' => $warehouse->locations()->orderBy('zone')->orderBy('aisle')->orderBy('rack')->orderBy('bin')->orderBy('name')->get(),
        ]);
    }

    public function create(Tenant $tenant, Branch $branch, Warehouse $warehouse): View
    {
        return view('workspaces.warehouse-locations.create', compact('tenant', 'branch', 'warehouse'));
    }

    public function store(Request $request, Tenant $tenant, Branch $branch, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->locations()->create([
            ...$this->validatedData($request, $tenant, $warehouse),
            'tenant_id' => $tenant->id,
        ]);

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location created successfully.');
    }

    public function edit(Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): View
    {
        return view('workspaces.warehouse-locations.edit', compact('tenant', 'branch', 'warehouse', 'location'));
    }

    public function update(Request $request, Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): RedirectResponse
    {
        $location->update($this->validatedData($request, $tenant, $warehouse, $location));

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location updated successfully.');
    }

    public function destroy(Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): RedirectResponse
    {
        $location->delete();

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, Warehouse $warehouse, ?WarehouseLocation $location = null): array
    {
        return $request->validate([
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('warehouse_locations')
                    ->where('tenant_id', $tenant->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->ignore($location),
            ],
            'name' => ['required', 'string', 'max:120'],
            'zone' => ['nullable', 'string', 'max:60'],
            'aisle' => ['nullable', 'string', 'max:60'],
            'rack' => ['nullable', 'string', 'max:60'],
            'bin' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
