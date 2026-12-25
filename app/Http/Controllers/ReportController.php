<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'warehouse_id' => ['nullable', 'integer'],
            'direction' => ['nullable', 'in:in,out'],
        ]);

        $dateFrom = isset($filters['date_from']) ? Carbon::parse($filters['date_from'], config('app.business_timezone'))->startOfDay()->utc() : null;
        $dateTo = isset($filters['date_to']) ? Carbon::parse($filters['date_to'], config('app.business_timezone'))->endOfDay()->utc() : null;

        $inventoryRows = DB::table('inventory_stocks')
            ->join('products', function (JoinClause $join): void {
                $join->on('products.id', '=', 'inventory_stocks.product_id')
                    ->on('products.tenant_id', '=', 'inventory_stocks.tenant_id');
            })
            ->join('warehouses', function (JoinClause $join): void {
                $join->on('warehouses.id', '=', 'inventory_stocks.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'inventory_stocks.tenant_id');
            })
            ->join('warehouse_locations', function (JoinClause $join): void {
                $join->on('warehouse_locations.id', '=', 'inventory_stocks.location_id')
                    ->on('warehouse_locations.tenant_id', '=', 'inventory_stocks.tenant_id')
                    ->on('warehouse_locations.warehouse_id', '=', 'inventory_stocks.warehouse_id');
            })
            ->where('inventory_stocks.tenant_id', $tenant->id)
            ->when($request->filled('warehouse_id'), fn ($query) => $query->where('inventory_stocks.warehouse_id', $request->integer('warehouse_id')))
            ->select([
                'products.name as product_name',
                'products.sku',
                'products.cost_price',
                'warehouses.name as warehouse_name',
                'warehouse_locations.code as location_code',
                'inventory_stocks.quantity',
                'inventory_stocks.updated_at',
            ])
            ->orderBy('products.name')
            ->paginate(15, ['*'], 'inventory_page')
            ->withQueryString();

        $movements = StockMovement::query()
            ->with(['product', 'warehouse', 'location', 'creator'])
            ->where('tenant_id', $tenant->id)
            ->when($dateFrom, fn ($query, $date) => $query->where('created_at', '>=', $date))
            ->when($dateTo, fn ($query, $date) => $query->where('created_at', '<=', $date))
            ->when($filters['warehouse_id'] ?? null, fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($filters['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->latest()
            ->paginate(15, ['*'], 'movement_page')
            ->withQueryString();

        $salesOrders = $tenant->salesOrders()
            ->with('customer')
            ->where('status', 'fulfilled')
            ->when($dateFrom, fn ($query, $date) => $query->where('fulfilled_at', '>=', $date))
            ->when($dateTo, fn ($query, $date) => $query->where('fulfilled_at', '<=', $date))
            ->latest('fulfilled_at')
            ->paginate(10, ['*'], 'sales_page')
            ->withQueryString();

        $purchaseOrders = $tenant->purchaseOrders()
            ->with(['supplier', 'items'])
            ->whereIn('status', ['partially_received', 'received'])
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->latest()
            ->paginate(10, ['*'], 'purchase_page')
            ->withQueryString();

        $inventoryValue = DB::table('inventory_stocks')
            ->join('products', function (JoinClause $join): void {
                $join->on('products.id', '=', 'inventory_stocks.product_id')
                    ->on('products.tenant_id', '=', 'inventory_stocks.tenant_id');
            })
            ->where('inventory_stocks.tenant_id', $tenant->id)
            ->sum(DB::raw('inventory_stocks.quantity * products.cost_price'));

        $salesRevenue = $tenant->salesOrders()
            ->where('status', 'fulfilled')
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('fulfilled_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('fulfilled_at', '<=', $date))
            ->sum('total_amount');

        $receivedPurchaseValue = DB::table('purchase_order_items')
            ->join('purchase_orders', function (JoinClause $join): void {
                $join->on('purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
                    ->on('purchase_orders.tenant_id', '=', 'purchase_order_items.tenant_id');
            })
            ->where('purchase_order_items.tenant_id', $tenant->id)
            ->whereIn('purchase_orders.status', ['partially_received', 'received'])
            ->when($dateFrom, fn ($query, $date) => $query->where('purchase_orders.created_at', '>=', $date))
            ->when($dateTo, fn ($query, $date) => $query->where('purchase_orders.created_at', '<=', $date))
            ->sum(DB::raw('purchase_order_items.received_quantity * purchase_order_items.unit_cost'));

        $warehouses = $tenant->branches()
            ->with(['warehouses' => fn ($query) => $query->where('status', 'active')])
            ->get()
            ->flatMap->warehouses
            ->values();

        return view('workspaces.reports.index', compact(
            'tenant',
            'filters',
            'inventoryRows',
            'movements',
            'salesOrders',
            'purchaseOrders',
            'inventoryValue',
            'salesRevenue',
            'receivedPurchaseValue',
            'warehouses',
        ));
    }
}
