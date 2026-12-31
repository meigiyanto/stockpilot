<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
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

class SalesOrderController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $orders = $tenant->salesOrders()
            ->with(['customer', 'warehouse', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->trim()->toString();
                $query->where(fn ($query) => $query->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%")));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('workspaces.sales-orders.index', compact('tenant', 'orders'));
    }

    public function create(Tenant $tenant): View
    {
        $customers = $tenant->customers()->where('status', 'active')->orderBy('name')->get();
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

        return view('workspaces.sales-orders.create', compact('tenant', 'customers', 'warehouses', 'locations', 'products'));
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('warehouse_id'))->where('status', 'active')],
            'tax_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'discount_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $lineItems = [];
        $subtotalCents = BigInteger::of(0);

        try {
            foreach ($data['items'] as $item) {
                $lineTotalCents = DecimalMath::lineTotalMinor($item['quantity'], $item['unit_price']);
                $subtotalCents = DecimalMath::addMoney($subtotalCents, $lineTotalCents);
                $lineItems[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['quantity'], 4, '999999999999'), 4),
                    'unit_price' => DecimalMath::format(DecimalMath::toScaledUnits($item['unit_price'], 2, '9999999999999'), 2),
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

        $order = DB::transaction(function () use ($data, $lineItems, $subtotalCents, $taxCents, $discountCents, $totalCents, $tenant, $request): SalesOrder {
            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            abort_unless($warehouse->status === 'active', 422, 'The fulfilment warehouse is inactive.');
            $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($data['location_id'])->lockForUpdate()->firstOrFail();
            abort_unless($location->status === 'active', 422, 'The fulfilment location is inactive.');
            $customer = Customer::query()->where('tenant_id', $tenant->id)->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
            abort_unless($customer->status === 'active', 422, 'The customer is inactive.');

            $order = $tenant->salesOrders()->create([
                'customer_id' => $data['customer_id'],
                'warehouse_id' => $data['warehouse_id'],
                'location_id' => $data['location_id'],
                'created_by' => $request->user()->id,
                'order_number' => 'SO-TMP-'.Str::upper((string) Str::ulid()),
                'status' => 'draft',
                'subtotal' => DecimalMath::format($subtotalCents, 2),
                'tax_amount' => DecimalMath::format($taxCents, 2),
                'discount_amount' => DecimalMath::format($discountCents, 2),
                'total_amount' => DecimalMath::format($totalCents, 2),
                'notes' => $data['notes'] ?? null,
            ]);

            $order->update([
                'order_number' => 'SO-'.$order->created_at->format('Ymd').'-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT),
            ]);

            foreach ($lineItems as $item) {
                $order->items()->create(['tenant_id' => $tenant->id, ...$item]);
            }

            return $order;
        });

        return redirect()->route('workspaces.sales-orders.show', [$tenant->slug, $order->id])
            ->with('status', 'Sales order draft created successfully.');
    }

    public function edit(Tenant $tenant, SalesOrder $salesOrder): View
    {
        abort_unless($salesOrder->status === 'draft', 404);

        $salesOrder->load('items.product');
        $customers = $tenant->customers()->where('status', 'active')->orderBy('name')->get();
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
        $order = $salesOrder;

        return view('workspaces.sales-orders.edit', compact('tenant', 'order', 'customers', 'warehouses', 'locations', 'products'));
    }

    public function update(Request $request, Tenant $tenant, SalesOrder $salesOrder): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('tenant_id', $tenant->id)->where('warehouse_id', $request->integer('warehouse_id'))->where('status', 'active')],
            'tax_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'discount_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenant->id)->where('status', 'active')->where('track_inventory', true)],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999.9999'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $lineItems = [];
        $subtotalCents = BigInteger::of(0);

        try {
            foreach ($data['items'] as $item) {
                $lineTotalCents = DecimalMath::lineTotalMinor($item['quantity'], $item['unit_price']);
                $subtotalCents = DecimalMath::addMoney($subtotalCents, $lineTotalCents);
                $lineItems[] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => DecimalMath::format(DecimalMath::toScaledUnits($item['quantity'], 4, '999999999999'), 4),
                    'unit_price' => DecimalMath::format(DecimalMath::toScaledUnits($item['unit_price'], 2, '9999999999999'), 2),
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

        DB::transaction(function () use ($data, $lineItems, $subtotalCents, $taxCents, $discountCents, $totalCents, $tenant, $salesOrder): void {
            $order = SalesOrder::query()->where('tenant_id', $tenant->id)->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft', 422, 'Only draft sales orders can be edited.');
            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            abort_unless($warehouse->status === 'active', 422, 'The source warehouse is inactive.');
            $location = WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $warehouse->id)->whereKey($data['location_id'])->lockForUpdate()->firstOrFail();
            abort_unless($location->status === 'active', 422, 'The source location is inactive.');
            $customer = Customer::query()->where('tenant_id', $tenant->id)->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
            abort_unless($customer->status === 'active', 422, 'The customer is inactive.');

            $order->update([
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                'location_id' => $location->id,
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

        return redirect()->route('workspaces.sales-orders.show', [$tenant->slug, $salesOrder->id])
            ->with('status', 'Sales order draft updated successfully.');
    }

    public function show(Tenant $tenant, SalesOrder $salesOrder): View
    {
        $salesOrder->load(['customer', 'warehouse', 'location', 'creator']);
        $items = $salesOrder->items()->with('product.unit')->orderBy('id')->paginate(10)->withQueryString();

        return view('workspaces.sales-orders.show', [
            'tenant' => $tenant,
            'order' => $salesOrder,
            'items' => $items,
        ]);
    }

    public function confirm(Tenant $tenant, SalesOrder $salesOrder): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $salesOrder): void {
            $order = SalesOrder::query()->where('tenant_id', $tenant->id)->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'draft' && $order->items()->exists(), 422, 'Only a non-empty draft sales order can be confirmed.');
            abort_unless(Customer::query()->where('tenant_id', $tenant->id)->whereKey($order->customer_id)->where('status', 'active')->exists(), 422, 'The customer is inactive.');
            abort_unless(Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($order->warehouse_id)->where('status', 'active')->exists(), 422, 'The source warehouse is inactive.');
            abort_unless(WarehouseLocation::query()->where('tenant_id', $tenant->id)->where('warehouse_id', $order->warehouse_id)->whereKey($order->location_id)->where('status', 'active')->exists(), 422, 'The source location is inactive.');
            $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        });

        return redirect()->route('workspaces.sales-orders.show', [$tenant->slug, $salesOrder->id])
            ->with('status', 'Sales order confirmed.');
    }

    public function fulfill(Request $request, Tenant $tenant, SalesOrder $salesOrder, InventoryService $inventory): RedirectResponse
    {
        DB::transaction(function () use ($request, $tenant, $salesOrder, $inventory): void {
            $order = SalesOrder::query()->where('tenant_id', $tenant->id)->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'confirmed', 422, 'Only confirmed sales orders can be fulfilled.');

            $warehouse = Warehouse::query()->where('tenant_id', $tenant->id)->whereKey($order->warehouse_id)->lockForUpdate()->firstOrFail();
            $location = WarehouseLocation::query()
                ->where('tenant_id', $tenant->id)
                ->where('warehouse_id', $warehouse->id)
                ->whereKey($order->location_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($warehouse->status === 'active' && $location->status === 'active', 422, 'The source warehouse and location must be active.');

            $items = SalesOrderItem::query()
                ->where('tenant_id', $tenant->id)
                ->where('sales_order_id', $order->id)
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $inventory->issue(
                    $tenant,
                    $item->product,
                    $warehouse,
                    (string) $item->quantity,
                    $request->user(),
                    'sale',
                    $order->order_number,
                    'Fulfilled sales order '.$order->order_number,
                    $location,
                );
            }

            $order->update(['status' => 'fulfilled', 'fulfilled_at' => now()]);
        });

        return redirect()->route('workspaces.sales-orders.show', [$tenant->slug, $salesOrder->id])
            ->with('status', 'Sales order fulfilled and stock issued.');
    }

    public function cancel(Tenant $tenant, SalesOrder $salesOrder): RedirectResponse
    {
        DB::transaction(function () use ($tenant, $salesOrder): void {
            $order = SalesOrder::query()->where('tenant_id', $tenant->id)->whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($order->status, ['draft', 'confirmed'], true), 422, 'This sales order cannot be cancelled.');
            $order->update(['status' => 'cancelled']);
        });

        return redirect()->route('workspaces.sales-orders.show', [$tenant->slug, $salesOrder->id])
            ->with('status', 'Sales order cancelled.');
    }
}
