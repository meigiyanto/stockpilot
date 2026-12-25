<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $tenants = $request->user()
            ->tenants()
            ->where('tenants.status', 'active')
            ->orderBy('tenants.name')
            ->get();

        return view('workspaces.index', ['tenants' => $tenants]);
    }

    public function show(Request $request, Tenant $tenant): View
    {
        $isTenantOwner = $request->user()->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivot('role', 'owner')
            ->exists();

        $dashboard = null;

        if ($isTenantOwner) {
            $lowStockProducts = DB::table('products')
                ->leftJoin('inventory_stocks', function (JoinClause $join): void {
                    $join->on('inventory_stocks.product_id', '=', 'products.id')
                        ->on('inventory_stocks.tenant_id', '=', 'products.tenant_id');
                })
                ->where('products.tenant_id', $tenant->id)
                ->where('products.status', 'active')
                ->where('products.track_inventory', true)
                ->where('products.reorder_level', '>', 0)
                ->groupBy('products.id', 'products.name', 'products.sku', 'products.reorder_level')
                ->havingRaw('COALESCE(SUM(inventory_stocks.quantity), 0) <= products.reorder_level')
                ->selectRaw('products.id, products.name, products.sku, products.reorder_level, COALESCE(SUM(inventory_stocks.quantity), 0) as available_quantity')
                ->orderBy('available_quantity')
                ->get();

            $dashboard = [
                'totalProducts' => $tenant->products()->where('status', 'active')->count(),
                'totalWarehouses' => DB::table('warehouses')->where('tenant_id', $tenant->id)->where('status', 'active')->count(),
                'lowStockCount' => $lowStockProducts->count(),
                'lowStockProducts' => $lowStockProducts->take(8),
                'inventoryValue' => DB::table('inventory_stocks')
                    ->join('products', function (JoinClause $join): void {
                        $join->on('products.id', '=', 'inventory_stocks.product_id')
                            ->on('products.tenant_id', '=', 'inventory_stocks.tenant_id');
                    })
                    ->where('inventory_stocks.tenant_id', $tenant->id)
                    ->sum(DB::raw('inventory_stocks.quantity * products.cost_price')),
                'totalSuppliers' => $tenant->suppliers()->where('status', 'active')->count(),
                'totalCustomers' => $tenant->customers()->where('status', 'active')->count(),
                'pendingPurchases' => $tenant->purchaseOrders()->whereIn('status', ['ordered', 'partially_received'])->count(),
                'pendingSales' => $tenant->salesOrders()->where('status', 'confirmed')->count(),
                'recentMovements' => StockMovement::query()
                    ->with(['product', 'warehouse', 'location', 'creator'])
                    ->where('tenant_id', $tenant->id)
                    ->latest()
                    ->limit(8)
                    ->get(),
            ];
        }

        return view('dashboard', compact('tenant', 'isTenantOwner', 'dashboard'));
    }
}
