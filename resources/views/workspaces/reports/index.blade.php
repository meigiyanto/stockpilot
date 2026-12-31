@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    <div class="mx-auto max-w-7xl px-5 py-10">
        <header class="mb-8">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                >← Back to workspace</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Reports</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Inventory valuation and transaction history</p>
        </header>
        <form
            method="GET"
            class="mb-6 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4"
        >
            <label class="text-sm font-medium text-slate-700"
                >From date<input
                    type="date"
                    name="date_from"
                    value="{{ $filters['date_from'] ?? '' }}"
                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            /></label>
            <label class="text-sm font-medium text-slate-700"
                >To date<input
                    type="date"
                    name="date_to"
                    value="{{ $filters['date_to'] ?? '' }}"
                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            /></label>
            <label class="text-sm font-medium text-slate-700"
                >Warehouse<select name="warehouse_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $warehouse)
                        <option
                            value="{{ $warehouse->id }}"
                            @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->id)
                        >
                            {{ $warehouse->name }}
                        </option>
                    @endforeach</select
            ></label>
            <label class="text-sm font-medium text-slate-700"
                >Movement direction<select name="direction" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All directions</option>
                    <option value="in" @selected(($filters['direction'] ?? '') === 'in')>Stock in</option>
                    <option value="out" @selected(($filters['direction'] ?? '') === 'out')>Stock out</option>
                </select></label>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Apply filters</button
                ><a
                    href="{{ route('workspaces.reports.index', $tenant->slug) }}"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Reset</a>
            </div>
        </form>
        <section class="mb-6 grid gap-4 sm:grid-cols-3">
            @foreach ([['Inventory valuation', 'Rp '.\App\Support\DecimalMath::formatLocalized((string) $inventoryValue, 2, '999999999999999')], ['Fulfilled sales', 'Rp '.\App\Support\DecimalMath::formatLocalized((string) $salesRevenue, 2, '999999999999999')], ['Received purchase value', 'Rp '.\App\Support\DecimalMath::formatLocalized((string) $receivedPurchaseValue, 2, '999999999999999')]] as $stat)
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">{{ $stat[0] }}</p>
                    <p class="mt-3 text-xl font-bold text-slate-900">{{ $stat[1] }}</p>
                </div>
            @endforeach
        </section>
        <section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 p-5">
                <h2 class="font-semibold text-slate-900">Inventory valuation by location</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Current on-hand quantity multiplied by each product's current cost price.
                </p>
            </div>
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[820px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3">SKU</th>
                            <th class="px-5 py-3">Warehouse</th>
                            <th class="px-5 py-3">Location</th>
                            <th class="px-5 py-3 text-right">Quantity</th>
                            <th class="px-5 py-3 text-right">Cost price</th>
                            <th class="px-5 py-3 text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($inventoryRows as $row)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $inventoryRows->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4 font-medium">{{ $row->product_name }}</td>
                                <td class="px-5 py-4">{{ $row->sku }}</td>
                                <td class="px-5 py-4">{{ $row->warehouse_name }}</td>
                                <td class="px-5 py-4">{{ $row->location_code }}</td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $row->quantity, 4, '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    Rp {{ \App\Support\DecimalMath::formatLocalized((string) $row->cost_price, 2, '9999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    Rp {{ \App\Support\DecimalMath::formatLocalized(\App\Support\DecimalMath::format(\App\Support\DecimalMath::lineTotalMinor((string) $row->quantity, (string) $row->cost_price), 2), 2, '999999999999999') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-slate-500">
                                    No inventory balances.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">@include('components.table-pagination', ['paginator' => $inventoryRows])</div>
        </section>
        <section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 p-5">
                <h2 class="font-semibold text-slate-900">Stock movement ledger</h2>
            </div>
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Date</th>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3">Warehouse / Location</th>
                            <th class="px-5 py-3">Reason</th>
                            <th class="px-5 py-3 text-right">Quantity</th>
                            <th class="px-5 py-3 text-right">Balance after</th>
                            <th class="px-5 py-3">Reference</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($movements as $movement)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $movements->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4">
                                    {{ $movement->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                                </td>
                                <td class="px-5 py-4 font-medium">{{ $movement->product->name }}</td>
                                <td class="px-5 py-4">
                                    {{ $movement->warehouse->name }} · {{ $movement->location->code }}
                                </td>
                                <td class="px-5 py-4">
                                    {{ strtoupper($movement->direction) }} · {{ ucfirst(str_replace('_', ' ', $movement->reason)) }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $movement->quantity, (int) ($movement->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $movement->quantity_after, (int) ($movement->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4">{{ $movement->reference ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-slate-500">
                                    No movements match these filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">@include('components.table-pagination', ['paginator' => $movements])</div>
        </section>
        <div class="grid gap-6 xl:grid-cols-2">
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-5">
                    <h2 class="font-semibold text-slate-900">Fulfilled sales orders</h2>
                </div>
                <div class="table-responsive" data-responsive-table>
                    <table class="w-full min-w-[520px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3 text-center">#</th>
                                <th class="px-5 py-3">Order</th>
                                <th class="px-5 py-3">Customer</th>
                                <th class="px-5 py-3">Fulfilled</th>
                                <th class="px-5 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($salesOrders as $order)
                                <tr>
                                    <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                        {{ $loop->iteration + $salesOrders->firstItem() - 1 }}
                                    </td>
                                    <td class="px-5 py-4">{{ $order->order_number }}</td>
                                    <td class="px-5 py-4">{{ $order->customer->name }}</td>
                                    <td class="px-5 py-4">
                                        {{ $order->fulfilled_at?->timezone(config('app.business_timezone'))->format('d M Y') }}
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->total_amount, 2, '999999999999999') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center text-slate-500">
                                        No fulfilled sales orders.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4">@include('components.table-pagination', ['paginator' => $salesOrders])</div>
            </section>
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-5">
                    <h2 class="font-semibold text-slate-900">Received purchase orders</h2>
                </div>
                <div class="table-responsive" data-responsive-table>
                    <table class="w-full min-w-[520px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3 text-center">#</th>
                                <th class="px-5 py-3">Order</th>
                                <th class="px-5 py-3">Supplier</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($purchaseOrders as $order)
                                <tr>
                                    <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                        {{ $loop->iteration + $purchaseOrders->firstItem() - 1 }}
                                    </td>
                                    <td class="px-5 py-4">{{ $order->order_number }}</td>
                                    <td class="px-5 py-4">{{ $order->supplier->name }}</td>
                                    <td class="px-5 py-4">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</td>
                                    <td class="px-5 py-4 text-right">
                                        Rp {{ \App\Support\DecimalMath::formatLocalized(\App\Support\DecimalMath::format($order->items->reduce(fn ($total, $item) => \App\Support\DecimalMath::addMoney($total, \App\Support\DecimalMath::lineTotalMinor((string) $item->received_quantity, (string) $item->unit_cost)), \Brick\Math\BigInteger::of(0)), 2), 2, '999999999999999') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-8 text-center text-slate-500">
                                        No received purchase orders.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4">@include('components.table-pagination', ['paginator' => $purchaseOrders])</div>
            </section>
        </div>
    </div>
@endsection
