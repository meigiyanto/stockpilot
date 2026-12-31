<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WarehouseLocationController extends Controller
{
    public function index(Tenant $tenant, Branch $branch, Warehouse $warehouse): View
    {
        return view('workspaces.warehouse-locations.index', [
            'tenant' => $tenant,
            'branch' => $branch,
            'warehouse' => $warehouse,
            'locations' => $warehouse->locations()->orderBy('zone')->orderBy('aisle')->orderBy('rack')->orderBy('bin')->orderBy('name')->paginate(10)->withQueryString(),
        ]);
    }

    public function create(Tenant $tenant, Branch $branch, Warehouse $warehouse): View
    {
        return view('workspaces.warehouse-locations.create', compact('tenant', 'branch', 'warehouse'));
    }

    public function store(Request $request, Tenant $tenant, Branch $branch, Warehouse $warehouse): RedirectResponse
    {
        $data = $this->validatedData($request, $tenant, $warehouse);

        DB::transaction(function () use ($tenant, $warehouse, $data): void {
            $lockedWarehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedWarehouse->status === 'active', 422, 'Storage locations can only be added to an active warehouse.');
            $lockedWarehouse->locations()->create([
                ...$data,
                'tenant_id' => $tenant->id,
            ]);
        });

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location created successfully.');
    }

    public function edit(Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): View
    {
        return view('workspaces.warehouse-locations.edit', compact('tenant', 'branch', 'warehouse', 'location'));
    }

    public function update(Request $request, Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): RedirectResponse
    {
        $data = $this->validatedData($request, $tenant, $warehouse, $location);

        DB::transaction(function () use ($tenant, $warehouse, $location, $data): void {
            Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            $lockedLocation = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($location->id)->lockForUpdate()->firstOrFail();

            if ($lockedLocation->code === 'DEFAULT') {
                $data['code'] = 'DEFAULT';
                $data['status'] = 'active';
            }

            if ($data['status'] === 'inactive') {
                abort_if(
                    $lockedLocation->stocks()->where('quantity', '>', 0)->exists()
                    || $lockedLocation->purchaseOrders()->whereIn('status', ['draft', 'ordered', 'partially_received'])->exists()
                    || $lockedLocation->salesOrders()->whereIn('status', ['draft', 'confirmed'])->exists()
                    || $lockedLocation->sourceTransfers()->where('status', 'draft')->exists()
                    || $lockedLocation->destinationTransfers()->where('status', 'draft')->exists()
                    || $lockedLocation->stockAdjustments()->where('status', 'draft')->exists(),
                    422,
                    'Move all stock and complete or cancel open operations before deactivating this location.',
                );
            }

            $lockedLocation->update($data);
        });

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location updated successfully.');
    }

    public function destroy(Tenant $tenant, Branch $branch, Warehouse $warehouse, WarehouseLocation $location): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $warehouse, $location): void {
            Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            $lockedLocation = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($location->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedLocation->code === 'DEFAULT', 422, 'The default storage location cannot be deleted.');
            abort_if($lockedLocation->stocks()->exists() || $lockedLocation->movements()->exists() || $lockedLocation->purchaseOrders()->exists() || $lockedLocation->salesOrders()->exists() || $lockedLocation->sourceTransfers()->exists() || $lockedLocation->destinationTransfers()->exists() || $lockedLocation->stockAdjustments()->exists(), 422, 'This location has inventory history and cannot be deleted. Set it to inactive instead.');
            $lockedLocation->delete();
        });

        return redirect()->route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id])
            ->with('status', 'Warehouse location deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, Warehouse $warehouse, ?WarehouseLocation $location = null): array
    {
        $isDefault = $location?->code === 'DEFAULT';

        return $request->validate([
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                $isDefault ? Rule::in(['DEFAULT']) : 'not_in:DEFAULT',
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
            'status' => [$isDefault ? Rule::in(['active']) : Rule::in(['active', 'inactive'])],
        ]);
    }
}
