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
            $lockedBranch = Branch::query()->where('tenant_id', $tenant->id)->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedBranch->status === 'active', 422, 'A warehouse can only be created under an active branch.');
            $warehouse = $lockedBranch->warehouses()->create([
                ...$this->validatedData($request, $tenant),
                'tenant_id' => $tenant->id,
            ]);

            $warehouse->locations()->create([
                'tenant_id' => $tenant->id,
                'code' => 'DEFAULT',
                'name' => 'Default storage location',
                'status' => 'active',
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
        $data = $this->validatedData($request, $tenant, $warehouse);

        DB::transaction(function () use ($tenant, $warehouse, $data): void {
            $lockedWarehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();

            if ($data['status'] === 'inactive') {
                abort_if($lockedWarehouse->locations()->whereHas('stocks', fn ($query) => $query->where('quantity', '>', 0))->exists(), 422, 'Move all stock out of this warehouse before deactivating it.');
                abort_if(
                    $lockedWarehouse->purchaseOrders()->whereIn('status', ['draft', 'ordered', 'partially_received'])->exists()
                    || $lockedWarehouse->salesOrders()->whereIn('status', ['draft', 'confirmed'])->exists()
                    || $lockedWarehouse->outgoingTransfers()->where('status', 'draft')->exists()
                    || $lockedWarehouse->incomingTransfers()->where('status', 'draft')->exists()
                    || $lockedWarehouse->stockAdjustments()->where('status', 'draft')->exists(),
                    422,
                    'Complete or cancel open warehouse orders and stock operations before deactivating it.',
                );
            }

            $lockedWarehouse->update($data);
        });

        return redirect()->route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id])
            ->with('status', 'Warehouse updated successfully.');
    }

    public function destroy(Tenant $tenant, Branch $branch, Warehouse $warehouse): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $warehouse): void {
            $lockedWarehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($warehouse->id)->lockForUpdate()->firstOrFail();

            abort_if(
                $lockedWarehouse->purchaseOrders()->exists() || $lockedWarehouse->salesOrders()->exists() || $lockedWarehouse->outgoingTransfers()->exists() || $lockedWarehouse->incomingTransfers()->exists() || $lockedWarehouse->stockAdjustments()->exists() || $lockedWarehouse->locations()->where(fn ($query) => $query->whereHas('stocks')->orWhereHas('movements'))->exists(),
                422,
                'This warehouse contains inventory records and cannot be deleted.',
            );

            $lockedWarehouse->locations()->delete();
            $lockedWarehouse->delete();
        });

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
