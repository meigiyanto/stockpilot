<?php

namespace App\Http\Controllers;

use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $stockTotalSql = '(SELECT COALESCE(SUM(inventory_stocks.quantity), 0) FROM inventory_stocks WHERE inventory_stocks.product_id = products.id AND inventory_stocks.tenant_id = ?)';

        $productStocks = Product::query()
            ->with('unit')
            ->withSum(['inventoryStocks as total_stock' => fn ($query) => $query->where('tenant_id', $tenant->id)], 'quantity')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->where('track_inventory', true)
            ->when($request->filled('product_search'), function ($query) use ($request): void {
                $search = $request->string('product_search')->toString();
                $query->where(fn ($products) => $products->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            })
            ->when($request->input('stock_status') === 'in_stock', fn ($query) => $query->whereRaw($stockTotalSql.' > products.reorder_level', [$tenant->id]))
            ->when($request->input('stock_status') === 'low_stock', fn ($query) => $query->whereRaw($stockTotalSql.' > 0 AND '.$stockTotalSql.' <= products.reorder_level', [$tenant->id, $tenant->id]))
            ->when($request->input('stock_status') === 'out_of_stock', fn ($query) => $query->whereRaw($stockTotalSql.' <= 0', [$tenant->id]))
            ->orderBy('name')
            ->paginate(20, ['*'], 'products_page')
            ->withQueryString();

        $stocks = InventoryStock::query()
            ->with(['product.unit', 'warehouse.branch', 'location'])
            ->where('tenant_id', $tenant->id)
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->whereHas('product', fn ($productQuery) => $productQuery->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            })
            ->when($request->filled('warehouse_id'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('location_id'), fn ($query) => $query->where('location_id', $request->integer('location_id')))
            ->orderBy('product_id')
            ->paginate(20)
            ->withQueryString();

        $warehouses = $tenant->branches()
            ->with(['warehouses' => fn ($query) => $query->where('status', 'active')->with(['branch', 'locations' => fn ($locations) => $locations->where('status', 'active')->orderBy('code')])])
            ->get()
            ->flatMap->warehouses
            ->values();

        $locations = WarehouseLocation::query()
            ->with('warehouse')
            ->where('tenant_id', $tenant->id)
            ->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->where('status', 'active')
            ->orderBy('warehouse_id')
            ->orderBy('code')
            ->get();
        $movements = StockMovement::query()->with(['product.unit', 'warehouse', 'location', 'creator'])
            ->where('tenant_id', $tenant->id)->latest()->paginate(20, ['*'], 'movements_page')->withQueryString();

        return view('workspaces.inventory.index', compact('tenant', 'productStocks', 'stocks', 'warehouses', 'locations', 'movements'));
    }

    public function adjust(Request $request, Tenant $tenant, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active'),
            ],
            'location_id' => [
                'required',
                'integer',
                Rule::exists('warehouse_locations', 'id')
                    ->where('tenant_id', $tenant->id)
                    ->where('warehouse_id', $request->integer('warehouse_id'))
                    ->where('status', 'active'),
            ],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
            'unit_cost' => ['nullable', 'numeric', 'decimal:0,2', 'gte:0', 'required_if:direction,in'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $product = Product::query()->where('tenant_id', $tenant->id)->findOrFail($data['product_id']);
        $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->findOrFail($data['warehouse_id']);
        $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->findOrFail($data['location_id']);

        if ($data['direction'] === 'in') {
            $inventory->receive($tenant, $product, $warehouse, $data['quantity'], $request->user(), 'adjustment', $data['unit_cost'], $data['reference'] ?? null, $data['notes'] ?? null, $location);
        } else {
            $inventory->issue($tenant, $product, $warehouse, $data['quantity'], $request->user(), 'adjustment', $data['reference'] ?? null, $data['notes'] ?? null, $location);
        }

        return redirect()->route('workspaces.inventory.index', $tenant->slug)->with('status', 'Stock adjustment recorded successfully.');
    }
}
