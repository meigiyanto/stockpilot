<?php

namespace App\Http\Controllers;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $stocks = InventoryStock::query()
            ->with(['product.unit', 'warehouse.branch'])
            ->where('tenant_id', $tenant->id)
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->whereHas('product', fn ($productQuery) => $productQuery->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            })
            ->when($request->filled('warehouse_id'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse_id')))
            ->orderBy('product_id')
            ->paginate(20)
            ->withQueryString();

        $warehouses = $tenant->branches()->with(['warehouses' => fn ($query) => $query->where('status', 'active')])->get()->flatMap->warehouses;
        $movements = StockMovement::query()->with(['product', 'warehouse', 'creator'])
            ->where('tenant_id', $tenant->id)->latest()->limit(10)->get();

        return view('workspaces.inventory.index', compact('tenant', 'stocks', 'warehouses', 'movements'));
    }

    public function adjust(Request $request, Tenant $tenant, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.9999'],
            'unit_cost' => ['nullable', 'numeric', 'gte:0', 'required_if:direction,in'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $product = Product::query()->where('tenant_id', $tenant->id)->findOrFail($data['product_id']);
        $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->findOrFail($data['warehouse_id']);

        if ($data['direction'] === 'in') {
            $inventory->receive($tenant, $product, $warehouse, (float) $data['quantity'], $request->user(), 'adjustment', isset($data['unit_cost']) ? (float) $data['unit_cost'] : null, $data['reference'] ?? null, $data['notes'] ?? null);
        } else {
            $inventory->issue($tenant, $product, $warehouse, (float) $data['quantity'], $request->user(), 'adjustment', $data['reference'] ?? null, $data['notes'] ?? null);
        }

        return redirect()->route('workspaces.inventory.index', $tenant->slug)->with('status', 'Stock adjustment recorded successfully.');
    }
}
