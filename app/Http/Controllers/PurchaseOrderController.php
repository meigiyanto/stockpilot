<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\InventoryService;
use App\Support\DecimalMath;
use Brick\Math\BigInteger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OverflowException;

class PurchaseOrderController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $orders = $tenant->purchaseOrders()
            ->with(['supplier', 'warehouse', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($query) => $query->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', "%{$search}%")));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('workspaces.purchase-orders.index', compact('tenant', 'orders'));
    }

    public function create(Tenant $tenant): View
    {
        $suppliers = $tenant->suppliers()->where('status', 'active')->orderBy('name')->get();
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
        $products = $tenant->products()->with('unit')->where('status', 'active')->where('track_inventory', true)->orderBy('name')->get();

        return view('workspaces.purchase-orders.create', compact('tenant', 'suppliers', 'warehouses', 'locations', 'products'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('warehouse_id'))->where('status', 'active')],
            'expected_at' => ['nullable', 'date'],
            'tax_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'discount_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $lineItems = [];
        $subtotalCents = BigInteger::of(0);

        try {
            foreach ($data['items'] as $item) {
                $lineTotalCents = DecimalMath::lineTotalMinor($item['quantity'], $item['unit_cost']);
                $subtotalCents = DecimalMath::addMoney($subtotalCents, $lineTotalCents);
                $lineItems[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['quantity'], 4, '999999999999'), 4),
                    'unit_cost' => DecimalMath::format(DecimalMath::toScaledUnits($item['unit_cost'], 2, '9999999999999'), 2),
                    'line_total' => DecimalMath::format($lineTotalCents, 2),
                ];
            }

            $taxCents = DecimalMath::toScaledUnits($data['tax_amount'] ?? '0', 2, '9999999999999');
            $discountCents = DecimalMath::toScaledUnits($data['discount_amount'] ?? '0', 2, '9999999999999');
            $grossCents = DecimalMath::addMoney($subtotalCents, $taxCents);

            if ($discountCents->compareTo($grossCents) > 0) {
                return back()->withInput()->withErrors(['discount_amount' => 'Discount cannot exceed the order subtotal plus tax.']);
            }

            $totalCents = $grossCents->minus($discountCents);
        } catch (OverflowException) {
            return back()->withInput()->withErrors(['items' => 'The order amount exceeds the supported monetary limit. Reduce the quantities or prices.']);
        }

        $order = DB::transaction(function () use ($data, $lineItems, $subtotalCents, $taxCents, $discountCents, $totalCents, $tenant, $request): PurchaseOrder {
            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            abort_unless($warehouse->status === 'active', 422, 'The destination warehouse is inactive.');
            $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($data['location_id'])->lockForUpdate()->firstOrFail();
            abort_unless($location->status === 'active', 422, 'The destination location is inactive.');
            $supplier = Supplier::query()->where('tenant_id', $tenant->id)->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();
            abort_unless($supplier->status === 'active', 422, 'The supplier is inactive.');

            $order = $tenant->purchaseOrders()->create([
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'location_id' => $data['location_id'],
                'created_by' => $request->user()->id,
                'order_number' => 'PO-TMP-'.Str::upper((string) Str::ulid()),
                'status' => 'draft',
                'expected_at' => $data['expected_at'] ?? null,
                'subtotal' => DecimalMath::format($subtotalCents, 2),
                'tax_amount' => DecimalMath::format($taxCents, 2),
                'discount_amount' => DecimalMath::format($discountCents, 2),
                'total_amount' => DecimalMath::format($totalCents, 2),
                'notes' => $data['notes'] ?? null,
            ]);

            $order->update([
                'order_number' => 'PO-'.$order->created_at->format('Ymd').'-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT),
            ]);

            foreach ($lineItems as $item) {
                $order->items()->create(['tenant_id' => $tenant->id, ...$item]);
            }

            return $order;
        });

        return redirect()->route('workspaces.purchase-orders.show', [$tenant->slug, $order->id])
            ->with('status', 'Purchase order draft created successfully.');
    }

    public function edit(Tenant $tenant, PurchaseOrder $purchaseOrder): View
    {
        abort_unless($purchaseOrder->status === 'draft', 404);

        $purchaseOrder->load('items.product');
        $suppliers = $tenant->suppliers()->where('status', 'active')->orderBy('name')->get();
        $warehouses = $tenant->branches()
            ->with(['warehouses' => fn ($query) => $query->where('status', 'active')->with('branch')])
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
        $products = $tenant->products()->with('unit')->where('status', 'active')->where('track_inventory', true)->orderBy('name')->get();
        $order = $purchaseOrder;

        return view('workspaces.purchase-orders.edit', compact('tenant', 'order', 'suppliers', 'warehouses', 'locations', 'products'));
    }

    public function update(Request $request, Tenant $tenant, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('warehouse_id'))->where('status', 'active')],
            'expected_at' => ['nullable', 'date'],
            'tax_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'discount_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
            'items.*.unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $lineItems = [];
        $subtotalCents = BigInteger::of(0);

        try {
            foreach ($data['items'] as $item) {
                $lineTotalCents = DecimalMath::lineTotalMinor($item['quantity'], $item['unit_cost']);
                $subtotalCents = DecimalMath::addMoney($subtotalCents, $lineTotalCents);
                $lineItems[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['quantity'], 4, '999999999999'), 4),
                    'unit_cost' => DecimalMath::format(DecimalMath::toScaledUnits($item['unit_cost'], 2, '9999999999999'), 2),
                    'line_total' => DecimalMath::format($lineTotalCents, 2),
                ];
            }

            $taxCents = DecimalMath::toScaledUnits($data['tax_amount'] ?? '0', 2, '9999999999999');
            $discountCents = DecimalMath::toScaledUnits($data['discount_amount'] ?? '0', 2, '9999999999999');
            $grossCents = DecimalMath::addMoney($subtotalCents, $taxCents);
            if ($discountCents->compareTo($grossCents) > 0) {
                return back()->withInput()->withErrors(['discount_amount' => 'Discount cannot exceed the order subtotal plus tax.']);
            }
            $totalCents = $grossCents->minus($discountCents);
        } catch (OverflowException) {
            return back()->withInput()->withErrors(['items' => 'The order amount exceeds the supported monetary limit. Reduce the quantities or prices.']);
        }

        DB::transaction(function () use ($data, $lineItems, $subtotalCents, $taxCents, $discountCents, $totalCents, $tenant, $purchaseOrder): void {
            $order = PurchaseOrder::query()->where('tenant_id', $tenant->id)->whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft', 422, 'Only draft purchase orders can be edited.');
            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            abort_unless($warehouse->status === 'active', 422, 'The destination warehouse is inactive.');
            $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($data['location_id'])->lockForUpdate()->firstOrFail();
            abort_unless($location->status === 'active', 422, 'The destination location is inactive.');
            $supplier = Supplier::query()->where('tenant_id', $tenant->id)->whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();
            abort_unless($supplier->status === 'active', 422, 'The supplier is inactive.');

            $order->update([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
                'expected_at' => $data['expected_at'] ?? null,
                'subtotal' => DecimalMath::format($subtotalCents, 2),
                'tax_amount' => DecimalMath::format($taxCents, 2),
                'discount_amount' => DecimalMath::format($discountCents, 2),
                'total_amount' => DecimalMath::format($totalCents, 2),
                'notes' => $data['notes'] ?? null,
            ]);
            $order->items()->delete();
            foreach ($lineItems as $item) {
                $order->items()->create(['tenant_id' => $tenant->id, ...$item]);
            }
        });

        return redirect()->route('workspaces.purchase-orders.show', [$tenant->slug, $purchaseOrder->id])
            ->with('status', 'Purchase order draft updated successfully.');
    }

    public function show(Tenant $tenant, PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'warehouse', 'location', 'creator']);
        $items = $purchaseOrder->items()->with('product.unit')->orderBy('id')->paginate(10)->withQueryString();

        return view('workspaces.purchase-orders.show', [
            'tenant' => $tenant,
            'order' => $purchaseOrder,
            'items' => $items,
        ]);
    }

    public function markOrdered(Tenant $tenant, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $purchaseOrder): void {
            $order = PurchaseOrder::query()->where('tenant_id', $tenant->id)->whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft' && $order->items()->exists(), 422, 'Only a non-empty draft order can be marked as ordered.');
            abort_unless(Supplier::query()->where('tenant_id', $tenant->id)->whereKey($order->supplier_id)->where('status', 'active')->exists(), 422, 'The supplier is inactive.');
            abort_unless(Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($order->warehouse_id)->where('status', 'active')->exists(), 422, 'The destination warehouse is inactive.');
            abort_unless(WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $order->warehouse_id)->whereKey($order->location_id)->where('status', 'active')->exists(), 422, 'The destination location is inactive.');
            $order->update(['status' => 'ordered', 'ordered_at' => now()]);
        });

        return redirect()->route('workspaces.purchase-orders.show', [$tenant->slug, $purchaseOrder->id])
            ->with('status', 'Purchase order marked as ordered.');
    }

    public function receive(Request $request, Tenant $tenant, PurchaseOrder $purchaseOrder, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'received_quantities' => ['required', 'array', 'min:1'],
            'received_quantities.*' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999999.9999'],
        ]);

        if (collect($data['received_quantities'])->every(fn ($quantity) => DecimalMath::toScaledUnits($quantity, 4, '999999999999')->compareTo(0) <= 0)) {
            return back()->withInput()->withErrors(['received_quantities' => 'Enter at least one quantity to receive.']);
        }

        DB::transaction(function () use ($data, $tenant, $purchaseOrder, $request, $inventory): void {
            $order = PurchaseOrder::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($purchaseOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(in_array($order->status, ['ordered', 'partially_received'], true), 422, 'Only ordered purchase orders can be received.');

            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($order->warehouse_id)->lockForUpdate()->firstOrFail();
            $location = WarehouseLocation::query()
                ->where('tenant_id', $tenant->id)
                ->where('warehouse_id', $warehouse->id)
                ->whereKey($order->location_id)
                ->lockForUpdate()
                ->firstOrFail();

            foreach ($data['received_quantities'] as $itemId => $quantity) {
                $quantityUnits = DecimalMath::toScaledUnits($quantity, 4, '999999999999');
                if ($quantityUnits->compareTo(0) <= 0) {
                    continue;
                }

                $item = PurchaseOrderItem::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('purchase_order_id', $order->id)
                    ->whereKey($itemId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $orderedUnits = DecimalMath::toScaledUnits((string) $item->quantity, 4, '999999999999');
                $receivedUnits = DecimalMath::toScaledUnits((string) $item->received_quantity, 4, '999999999999');
                $remainingUnits = $orderedUnits->minus($receivedUnits);
                abort_if($quantityUnits->compareTo($remainingUnits) > 0, 422, 'Received quantity cannot exceed the outstanding quantity for '.$item->product()->value('name').'.');

                $inventory->receive(
                    $tenant,
                    $item->product,
                    $warehouse,
                    $quantity,
                    $request->user(),
                    'receipt',
                    (string) $item->unit_cost,
                    $order->order_number,
                    'Goods received against purchase order '.$order->order_number,
                    $location,
                );

                $item->update(['received_quantity' => DecimalMath::format($receivedUnits->plus($quantityUnits), 4)]);
            }

            $allReceived = $order->items()->get()->every(
                fn (PurchaseOrderItem $item): bool => DecimalMath::toScaledUnits((string) $item->received_quantity, 4, '999999999999')->compareTo(DecimalMath::toScaledUnits((string) $item->quantity, 4, '999999999999')) >= 0
            );

            $order->update(['status' => $allReceived ? 'received' : 'partially_received']);
        });

        return redirect()->route('workspaces.purchase-orders.show', [$tenant->slug, $purchaseOrder->id])
            ->with('status', 'Received quantities have been posted to inventory.');
    }

    public function cancel(Tenant $tenant, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $purchaseOrder): void {
            $order = PurchaseOrder::query()->where('tenant_id', $tenant->id)->whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($order->status, ['draft', 'ordered'], true), 422, 'This purchase order cannot be cancelled.');
            abort_if($order->items()->where('received_quantity', '>', 0)->exists(), 422, 'A purchase order with received quantities cannot be cancelled.');
            $order->update(['status' => 'cancelled']);
        });

        return redirect()->route('workspaces.purchase-orders.show', [$tenant->slug, $purchaseOrder->id])
            ->with('status', 'Purchase order cancelled.');
    }
}
