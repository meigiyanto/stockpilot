<?php

namespace App\Http\Controllers;

use App\Models\InventoryStock;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\InventoryService;
use App\Support\DecimalMath;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StockAdjustmentController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $adjustments = $tenant->stockAdjustments()
            ->with(['warehouse', 'location', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($adjustments) => $adjustments
                    ->where('adjustment_number', 'like', "%{$search}%")
                    ->orWhere('external_reference', 'like', "%{$search}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('workspaces.stock-adjustments.index', compact('tenant', 'adjustments'));
    }

    public function create(Tenant $tenant): View
    {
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
        $products = $tenant->products()->where('status', 'active')->where('track_inventory', true)->orderBy('name')->get();

        return view('workspaces.stock-adjustments.create', compact('tenant', 'warehouses', 'locations', 'products'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('warehouse_id'))->where('status', 'active')],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.counted_quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999999.9999'],
        ]);

        $adjustment = DB::transaction(function () use ($data, $tenant, $request): StockAdjustment {
            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            abort_unless($warehouse->status === 'active', 422, 'The adjustment warehouse is inactive.');
            $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($data['location_id'])->lockForUpdate()->firstOrFail();
            abort_unless($location->status === 'active', 422, 'The adjustment location is inactive.');

            $adjustment = $tenant->stockAdjustments()->create([
                'warehouse_id' => $data['warehouse_id'],
                'location_id' => $data['location_id'],
                'created_by' => $request->user()->id,
                'adjustment_number' => 'ADJ-TMP-'.Str::upper((string) Str::ulid()),
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
            ]);

            $adjustment->update([
                'adjustment_number' => 'ADJ-'.$adjustment->created_at->format('Ymd').'-'.str_pad((string) $adjustment->id, 8, '0', STR_PAD_LEFT),
            ]);

            foreach ($data['items'] as $item) {
                $adjustment->items()->create([
                    'tenant_id' => $tenant->id,
                    'product_id' => $item['product_id'],
                    'counted_quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['counted_quantity'], 4, '999999999999'), 4),
                ]);
            }

            return $adjustment;
        });

        return redirect()->route('workspaces.stock-adjustments.show', [$tenant->slug, $adjustment->id])
            ->with('status', 'Stock count draft created. Post it after verifying the physical count.');
    }

    public function show(Tenant $tenant, StockAdjustment $stockAdjustment): View
    {
        $stockAdjustment->load(['warehouse', 'location', 'creator']);
        $items = $stockAdjustment->items()->with('product.unit')->orderBy('id')->paginate(10)->withQueryString();

        return view('workspaces.stock-adjustments.show', [
            'tenant' => $tenant,
            'adjustment' => $stockAdjustment,
            'items' => $items,
        ]);
    }

    public function post(Tenant $tenant, StockAdjustment $stockAdjustment, Request $request, InventoryService $inventory): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $stockAdjustment, $request, $inventory): void {
            $adjustment = StockAdjustment::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($stockAdjustment->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($adjustment->status === 'draft' && $adjustment->items()->exists(), 422, 'Only a non-empty draft stock count can be posted.');

            $warehouse = Warehouse::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($adjustment->warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();
            $location = WarehouseLocation::query()
                ->where('tenant_id', $tenant->id)
                ->where('warehouse_id', $warehouse->id)
                ->whereKey($adjustment->location_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($warehouse->status === 'active' && $location->status === 'active', 422, 'The warehouse and location must be active.');

            $items = StockAdjustmentItem::query()
                ->where('tenant_id', $tenant->id)
                ->where('stock_adjustment_id', $adjustment->id)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $stock = InventoryStock::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('product_id', $item->product_id)
                    ->where('warehouse_id', $warehouse->id)
                    ->where('location_id', $location->id)
                    ->lockForUpdate()
                    ->first();

                $systemUnits = DecimalMath::toScaledUnits((string) ($stock?->quantity ?? '0'), 4, '999999999999');
                $countedUnits = DecimalMath::toScaledUnits((string) $item->counted_quantity, 4, '999999999999');
                $differenceUnits = $countedUnits->minus($systemUnits);
                $differenceIsNegative = $differenceUnits->getSign() < 0;
                $absoluteDifferenceUnits = $differenceIsNegative ? $differenceUnits->negated() : $differenceUnits;

                if ($differenceUnits->compareTo(0) > 0) {
                    $inventory->receive(
                        $tenant,
                        $item->product,
                        $warehouse,
                        DecimalMath::format($differenceUnits, 4),
                        $request->user(),
                        'adjustment',
                        (string) $item->product->cost_price,
                        $adjustment->adjustment_number,
                        'Physical stock count adjustment',
                        $location,
                    );
                } elseif ($differenceUnits->compareTo(0) < 0) {
                    $inventory->issue(
                        $tenant,
                        $item->product,
                        $warehouse,
                        DecimalMath::format($absoluteDifferenceUnits, 4),
                        $request->user(),
                        'adjustment',
                        $adjustment->adjustment_number,
                        'Physical stock count adjustment',
                        $location,
                    );
                }

                $item->update([
                    'system_quantity' => DecimalMath::format($systemUnits, 4),
                    'difference' => ($differenceIsNegative ? '-' : '').DecimalMath::format($absoluteDifferenceUnits, 4),
                ]);
            }

            $adjustment->update(['status' => 'posted', 'posted_at' => now()]);
        });

        return redirect()->route('workspaces.stock-adjustments.show', [$tenant->slug, $stockAdjustment->id])
            ->with('status', 'Stock count posted. Inventory balances and movement ledger have been updated.');
    }

    public function cancel(Tenant $tenant, StockAdjustment $stockAdjustment): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $stockAdjustment): void {
            $adjustment = StockAdjustment::query()->where('tenant_id', $tenant->id)->whereKey($stockAdjustment->id)->lockForUpdate()->firstOrFail();
            abort_unless($adjustment->status === 'draft', 422, 'Only draft stock counts can be cancelled.');
            $adjustment->update(['status' => 'cancelled']);
        });

        return redirect()->route('workspaces.stock-adjustments.show', [$tenant->slug, $stockAdjustment->id])
            ->with('status', 'Stock count cancelled.');
    }
}
