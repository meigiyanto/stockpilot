<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $customers = $tenant->customers()
            ->withCount('salesOrders')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('workspaces.customers.index', compact('tenant', 'customers'));
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.customers.create', compact('tenant'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $tenant->customers()->create($this->validatedData($request, $tenant));

        return redirect()->route('workspaces.customers.index', $tenant->slug)
            ->with('status', 'Customer created successfully.');
    }

    public function edit(Tenant $tenant, Customer $customer): View
    {
        return view('workspaces.customers.edit', compact('tenant', 'customer'));
    }

    public function update(Request $request, Tenant $tenant, Customer $customer): RedirectResponse
    {
        $customer->update($this->validatedData($request, $tenant, $customer));

        return redirect()->route('workspaces.customers.index', $tenant->slug)
            ->with('status', 'Customer updated successfully.');
    }

    public function destroy(Tenant $tenant, Customer $customer): RedirectResponse
    {
        abort_if($customer->salesOrders()->exists(), 422, 'This customer has sales order history and cannot be deleted. Set it to inactive instead.');

        $customer->delete();

        return redirect()->route('workspaces.customers.index', $tenant->slug)
            ->with('status', 'Customer deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Customer $customer = null): array
    {
        return $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'alpha_dash',
                Rule::unique('customers')->where('tenant_id', $tenant->id)->ignore($customer),
            ],
            'name' => ['required', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
