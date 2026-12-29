<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    public function index(Tenant $tenant): View
    {
        return view('workspaces.units.index', [
            'tenant' => $tenant,
            'units' => $tenant->units()->withCount('products')->orderBy('name')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.units.create', ['tenant' => $tenant]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $tenant->units()->create($this->validatedData($request, $tenant));

        return redirect()->route('workspaces.units.index', $tenant->slug)
            ->with('status', 'Unit created successfully.');
    }

    public function edit(Tenant $tenant, Unit $unit): View
    {
        return view('workspaces.units.edit', compact('tenant', 'unit'));
    }

    public function update(Request $request, Tenant $tenant, Unit $unit): RedirectResponse
    {
        $data = $this->validatedData($request, $tenant, $unit);

        DB::transaction(function () use ($tenant, $unit, $data): void {
            $lockedUnit = Unit::query()->where('tenant_id', $tenant->id)->whereKey($unit->id)->lockForUpdate()->firstOrFail();

            abort_if(
                $lockedUnit->products()->exists() && (int) $data['decimal_places'] !== (int) $lockedUnit->decimal_places,
                422,
                'Unit precision cannot change while products use this unit.',
            );

            $lockedUnit->update($data);
        });

        return redirect()->route('workspaces.units.index', $tenant->slug)
            ->with('status', 'Unit updated successfully.');
    }

    public function destroy(Tenant $tenant, Unit $unit): RedirectResponse
    {
        abort_if($unit->products()->exists(), 422, 'This unit is assigned to products and cannot be deleted.');

        $unit->delete();

        return redirect()->route('workspaces.units.index', $tenant->slug)
            ->with('status', 'Unit deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Unit $unit = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('units')->where('tenant_id', $tenant->id)->ignore($unit),
            ],
            'code' => [
                'required',
                'string',
                'max:20',
                'alpha_dash',
                Rule::unique('units')->where('tenant_id', $tenant->id)->ignore($unit),
            ],
            'symbol' => ['nullable', 'string', 'max:20'],
            'decimal_places' => ['required', 'integer', 'between:0,4'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
