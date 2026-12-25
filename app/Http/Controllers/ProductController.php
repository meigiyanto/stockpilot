<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Tenant;
use App\Services\TenantLimitService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $products = $tenant->products()
            ->with(['category', 'unit'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category_id'), fn ($query) => $query->where('category_id', $request->integer('category_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('workspaces.products.index', [
            'tenant' => $tenant,
            'products' => $products,
            'categories' => $tenant->categories()->orderBy('name')->get(),
        ]);
    }

    public function create(Tenant $tenant): View
    {
        return view('workspaces.products.create', [
            'tenant' => $tenant,
            'categories' => $tenant->categories()->where('status', 'active')->orderBy('name')->get(),
            'units' => $tenant->units()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Tenant $tenant, TenantLimitService $limits): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $limits, $request): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $limits->assertCanCreate($tenant, 'products');
            $tenant->products()->create($this->validatedData($request, $tenant));
        });

        return redirect()->route('workspaces.products.index', $tenant->slug)
            ->with('status', 'Product created successfully.');
    }

    public function edit(Tenant $tenant, Product $product): View
    {
        return view('workspaces.products.edit', [
            'tenant' => $tenant,
            'product' => $product,
            'categories' => $tenant->categories()->orderBy('name')->get(),
            'units' => $tenant->units()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Tenant $tenant, Product $product): RedirectResponse
    {
        $data = $this->validatedData($request, $tenant, $product);

        DB::transaction(function () use ($tenant, $product, $data): void {
            $lockedProduct = Product::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasHistory = $lockedProduct->purchaseOrderItems()->exists()
                || $lockedProduct->salesOrderItems()->exists()
                || $lockedProduct->stockTransferItems()->exists()
                || $lockedProduct->stockAdjustmentItems()->exists()
                || $lockedProduct->inventoryStocks()->exists()
                || $lockedProduct->stockMovements()->exists();

            if ($hasHistory) {
                abort_if((int) $data['unit_id'] !== (int) $lockedProduct->unit_id, 422, 'A product unit cannot change after inventory or transaction history exists.');
                abort_if($lockedProduct->track_inventory && ! $data['track_inventory'], 422, 'Inventory tracking cannot be disabled after inventory or transaction history exists.');
            }

            $lockedProduct->update($data);
        });

        return redirect()->route('workspaces.products.index', $tenant->slug)
            ->with('status', 'Product updated successfully.');
    }

    public function destroy(Tenant $tenant, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $product): void {
            $lockedProduct = Product::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $lockedProduct->purchaseOrderItems()->exists()
                || $lockedProduct->salesOrderItems()->exists()
                || $lockedProduct->stockTransferItems()->exists()
                || $lockedProduct->stockAdjustmentItems()->exists()
                || $lockedProduct->inventoryStocks()->exists()
                || $lockedProduct->stockMovements()->exists(),
                422,
                'This product has inventory or purchasing history and cannot be deleted. Set it to inactive instead.',
            );

            $lockedProduct->delete();
        });

        return redirect()->route('workspaces.products.index', $tenant->slug)
            ->with('status', 'Product deleted successfully.');
    }

    private function validatedData(Request $request, Tenant $tenant, ?Product $product = null): array
    {
        return $request->validate([
            'category_id' => [
                'nullable',
                Rule::exists('categories', 'id')->where('tenant_id', $tenant->id),
            ],
            'unit_id' => [
                'required',
                Rule::exists('units', 'id')->where('tenant_id', $tenant->id),
            ],
            'sku' => [
                'required',
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('products')->where('tenant_id', $tenant->id)->ignore($product),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products')->where('tenant_id', $tenant->id)->ignore($product),
            ],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'cost_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'selling_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'reorder_level' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999999.9999'],
            'track_inventory' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
    }
}
