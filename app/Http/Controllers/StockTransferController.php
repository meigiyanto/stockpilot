<?php

namespace App\Http\Controllers;

use App\Models\StockTransfer;
use App\Models\StockTransferItem;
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

class StockTransferController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $transfers = $tenant->stockTransfers()
            ->with(['sourceWarehouse', 'destinationWarehouse', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($query) => $query->where('transfer_number', 'like', "%{$search}%")
                    ->orWhereHas('sourceWarehouse', fn ($warehouse) => $warehouse->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('destinationWarehouse', fn ($warehouse) => $warehouse->where('name', 'like', "%{$search}%")));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('workspaces.stock-transfers.index', compact('tenant', 'transfers'));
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

        return view('workspaces.stock-transfers.create', compact('tenant', 'warehouses', 'locations', 'products'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'source_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'source_location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('source_warehouse_id'))->where('status', 'active')],
            'destination_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'destination_location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('destination_warehouse_id'))->where('status', 'active')],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
        ]);

        if ((int) $data['source_location_id'] === (int) $data['destination_location_id']) {
            return back()->withInput()->withErrors(['destination_location_id' => 'Source and destination locations must be different.']);
        }

        $transfer = DB::transaction(function () use ($data, $tenant, $request): StockTransfer {
            $warehouseIds = collect([$data['source_warehouse_id'], $data['destination_warehouse_id']])->unique()->sort()->values();
            $warehouses = Warehouse::query()->where('tenant_id', $tenant->id)->whereIn('id', $warehouseIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($warehouses->count() === $warehouseIds->count() && $warehouses->every(fn (Warehouse $warehouse): bool => $warehouse->status === 'active'), 422, 'Both warehouses must be active.');
            $locations = WarehouseLocation::query()->where('tenant_id', $tenant->id)->whereIn('id', [$data['source_location_id'], $data['destination_location_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($locations->count() === 2 && $locations->every(fn (WarehouseLocation $location): bool => $location->status === 'active'), 422, 'Both storage locations must be active.');

            $transfer = $tenant->stockTransfers()->create([
                'source_warehouse_id' => $data['source_warehouse_id'],
                'source_location_id' => $data['source_location_id'],
                'destination_warehouse_id' => $data['destination_warehouse_id'],
                'destination_location_id' => $data['destination_location_id'],
                'created_by' => $request->user()->id,
                'transfer_number' => 'TR-TMP-'.Str::upper((string) Str::ulid()),
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
            ]);

            $transfer->update([
                'transfer_number' => 'TR-'.$transfer->created_at->format('Ymd').'-'.str_pad((string) $transfer->id, 8, '0', STR_PAD_LEFT),
            ]);

            foreach ($data['items'] as $item) {
                $transfer->items()->create([
                    'tenant_id' => $tenant->id,
                    'product_id' => $item['product_id'],
                    'quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['quantity'], 4, '999999999999'), 4),
                ]);
            }

            return $transfer;
        });

        return redirect()->route('workspaces.stock-transfers.show', [$tenant->slug, $transfer->id])
            ->with('status', 'Stock transfer draft created successfully.');
    }

    public function show(Tenant $tenant, StockTransfer $stockTransfer): View
    {
        $stockTransfer->load([
            'sourceWarehouse', 'sourceLocation', 'destinationWarehouse',
            'destinationLocation', 'creator',
        ]);
        $items = $stockTransfer->items()->with('product.unit')->orderBy('id')->paginate(10)->withQueryString();

        return view('workspaces.stock-transfers.show', [
            'tenant' => $tenant,
            'transfer' => $stockTransfer,
            'items' => $items,
        ]);
    }

    public function post(Request $request, Tenant $tenant, StockTransfer $stockTransfer, InventoryService $inventory): RedirectResponse
    {
        DB::transaction(function () use ($request, $tenant, $stockTransfer, $inventory): void {
            $transfer = StockTransfer::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($stockTransfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($transfer->status === 'draft' && $transfer->items()->exists(), 422, 'Only a non-empty draft transfer can be posted.');

            $warehouseIds = collect([$transfer->source_warehouse_id, $transfer->destination_warehouse_id])->unique()->sort()->values();
            $warehouses = Warehouse::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', $warehouseIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            abort_unless($warehouses->count() === $warehouseIds->count(), 404);
            abort_unless($warehouses->every(fn (Warehouse $warehouse): bool => $warehouse->status === 'active'), 422, 'Both warehouses must be active.');

            $locations = WarehouseLocation::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', [$transfer->source_location_id, $transfer->destination_location_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            abort_unless($locations->count() === 2, 404);
            abort_unless($locations->every(fn (WarehouseLocation $location): bool => $location->status === 'active'), 422, 'Both storage locations must be active.');

            $sourceWarehouse = $warehouses->get($transfer->source_warehouse_id);
            $destinationWarehouse = $warehouses->get($transfer->destination_warehouse_id);
            $sourceLocation = $locations->get($transfer->source_location_id);
            $destinationLocation = $locations->get($transfer->destination_location_id);
            abort_unless((int) $sourceLocation->warehouse_id === (int) $sourceWarehouse->id
                && (int) $destinationLocation->warehouse_id === (int) $destinationWarehouse->id, 404);

            $items = StockTransferItem::query()
                ->where('tenant_id', $tenant->id)
                ->where('stock_transfer_id', $transfer->id)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $inventory->issue(
                    $tenant,
                    $item->product,
                    $sourceWarehouse,
                    (string) $item->quantity,
                    $request->user(),
                    'transfer',
                    $transfer->transfer_number,
                    'Transfer out to '.$destinationWarehouse->code,
                    $sourceLocation,
                );

                $inventory->receive(
                    $tenant,
                    $item->product,
                    $destinationWarehouse,
                    (string) $item->quantity,
                    $request->user(),
                    'transfer',
                    null,
                    $transfer->transfer_number,
                    'Transfer in from '.$sourceWarehouse->code,
                    $destinationLocation,
                );
            }

            $transfer->update(['status' => 'posted', 'posted_at' => now()]);
        });

        return redirect()->route('workspaces.stock-transfers.show', [$tenant->slug, $stockTransfer->id])
            ->with('status', 'Stock transfer posted successfully.');
    }

    public function cancel(Tenant $tenant, StockTransfer $stockTransfer): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $stockTransfer): void {
            $transfer = StockTransfer::query()->where('tenant_id', $tenant->id)->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();
            abort_unless($transfer->status === 'draft', 422, 'Only draft transfers can be cancelled.');
            $transfer->update(['status' => 'cancelled']);
        });

        return redirect()->route('workspaces.stock-transfers.show', [$tenant->slug, $stockTransfer->id])
            ->with('status', 'Stock transfer cancelled.');
    }
}
