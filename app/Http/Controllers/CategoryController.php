<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Tenant $tenant): View
    {
        return view('workspaces.categories.index', [
            'tenant' => $tenant,
            'categories' => $tenant->categories()->withCount('products')->orderBy('name')->paginate(10)->withQueryString(),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.categories.create', ['tenant' => $tenant]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $tenant->categories()->create($this->validatedData($request, $tenant));

        return redirect()->route('workspaces.categories.index', $tenant->slug)
            ->with('status', 'Category created successfully.');
    }

    public function edit(Tenant $tenant, Category $category): View
    {
        return view('workspaces.categories.edit', compact('tenant', 'category'));
    }

    public function update(Request $request, Tenant $tenant, Category $category): RedirectResponse
    {
        $category->update($this->validatedData($request, $tenant, $category));

        return redirect()->route('workspaces.categories.index', $tenant->slug)
            ->with('status', 'Category updated successfully.');
    }

    public function destroy(Tenant $tenant, Category $category): RedirectResponse
    {
        abort_if($category->products()->exists(), 422, 'Move or remove this category’s products before deleting it.');

        $category->delete();

        return redirect()->route('workspaces.categories.index', $tenant->slug)
            ->with('status', 'Category deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Category $category = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('categories')->where('tenant_id', $tenant->id)->ignore($category),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
