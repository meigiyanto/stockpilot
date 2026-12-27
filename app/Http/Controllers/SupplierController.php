<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $suppliers = $tenant->suppliers()
            ->withCount('purchaseOrders')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('workspaces.suppliers.index', compact('tenant', 'suppliers'));
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.suppliers.create', compact('tenant'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $tenant->suppliers()->create($this->validatedData($request, $tenant));

        return redirect()->route('workspaces.suppliers.index', $tenant->slug)
            ->with('status', 'Supplier created successfully.');
    }

    public function edit(Tenant $tenant, Supplier $supplier): View
    {
        return view('workspaces.suppliers.edit', compact('tenant', 'supplier'));
    }

    public function update(Request $request, Tenant $tenant, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validatedData($request, $tenant, $supplier));

        return redirect()->route('workspaces.suppliers.index', $tenant->slug)
            ->with('status', 'Supplier updated successfully.');
    }

    public function destroy(Tenant $tenant, Supplier $supplier): RedirectResponse
    {
        abort_if($supplier->purchaseOrders()->exists(), 422, 'This supplier has purchase order history and cannot be deleted. Set it to inactive instead.');

        $supplier->delete();

        return redirect()->route('workspaces.suppliers.index', $tenant->slug)
            ->with('status', 'Supplier deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Supplier $supplier = null): array
    {
        return $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'alpha_dash',
                Rule::unique('suppliers')->where('tenant_id', $tenant->id)->ignore($supplier),
            ],
            'name' => ['required', 'string', 'max:180'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
