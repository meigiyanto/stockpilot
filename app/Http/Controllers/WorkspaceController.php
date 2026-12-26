<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\StockMovement;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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

    public function create(): View
    {
        return view('workspaces.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['slug' => Str::slug($request->input('slug', $request->input('name', '')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:180', 'alpha_dash', Rule::unique('tenants', 'slug')],
        ]);

        $tenant = DB::transaction(function () use ($request, $data): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $data['name'],
                'slug' => Str::slug($data['slug']),
                'status' => 'active',
            ]);

            $tenant->users()->attach($request->user(), ['role' => 'owner']);
            $freePlan = SubscriptionPlan::query()->firstOrCreate(
                ['slug' => 'free'],
                [
                    'name' => 'Free', 'description' => 'A starter workspace for small teams.', 'currency' => 'IDR', 'monthly_price' => 0,
                    'yearly_price' => 0, 'max_users' => 2, 'max_products' => 25,
                    'max_warehouses' => 1, 'features' => ['Product catalog', 'Inventory ledger', 'Basic reports'],
                    'is_active' => true, 'sort_order' => 0,
                ],
            );
            $freePlan = SubscriptionPlan::query()->whereKey($freePlan->id)->lockForUpdate()->firstOrFail();
            abort_unless($freePlan->is_active, 503, 'The free subscription plan is currently unavailable.');
            $tenant->subscriptions()->create([
                'subscription_plan_id' => $freePlan->id,
                'status' => 'active',
                'billing_cycle' => 'monthly',
                'starts_at' => now(),
            ]);

            AuditLog::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $request->user()->id,
                'event' => 'workspaces.store',
                'subject_type' => Tenant::class,
                'subject_id' => (string) $tenant->id,
                'properties' => ['status_code' => 302],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 512),
            ]);

            return $tenant;
        });

        return redirect()->route('workspaces.show', $tenant->slug)
            ->with('status', 'Workspace created successfully.');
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
                ->leftJoin('inventory_stocks', function ($join): void {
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
                    ->join('products', function ($join): void {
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
