@extends('layouts.app')

@section('title', $order->order_number)

@section('content')
    <div class="mx-auto max-w-6xl px-5 py-10">
        <a
            href="{{ route('workspaces.purchase-orders.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to purchase orders</a>
        @if (session('status'))
            <div class="mt-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <header class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ $order->order_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $order->supplier->name }} · Created {{ $order->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                </p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
        </header>
        <section class="mt-6 grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="text-xs uppercase text-slate-500">Supplier</p>
                <p class="mt-1 font-semibold">{{ $order->supplier->name }}</p>
                <p class="text-sm text-slate-500">{{ $order->supplier->code }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Destination</p>
                <p class="mt-1 font-semibold">{{ $order->warehouse->name }}</p>
                <p class="text-sm text-slate-500">{{ $order->location->code }} — {{ $order->location->name }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Expected delivery</p>
                <p class="mt-1 font-semibold">
                    {{ $order->expected_at?->timezone(config('app.business_timezone'))->format('d M Y') ?: 'Not set' }}
                </p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Ordered at</p>
                <p class="mt-1 font-semibold">
                    {{ $order->ordered_at?->timezone(config('app.business_timezone'))->format('d M Y H:i') ?: 'Not ordered' }}
                </p>
            </div>
            @include('components.table-pagination', ['paginator' => $items])
        </section>
        <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3 text-right">Ordered</th>
                            <th class="px-5 py-3 text-right">Received</th>
                            <th class="px-5 py-3 text-right">Outstanding</th>
                            <th class="px-5 py-3 text-right">Unit cost</th>
                            <th class="px-5 py-3 text-right">Line total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($items as $item)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $items->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4 font-medium">
                                    {{ $item->product->name }}
                                    <p class="text-xs text-slate-500">{{ $item->product->sku }}</p>
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $item->quantity, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $item->received_quantity, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed(\App\Support\DecimalMath::nonNegativeDifference((string) $item->quantity, (string) $item->received_quantity, 4, '999999999999'), (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    Rp {{ \App\Support\DecimalMath::formatLocalized((string) $item->unit_cost, 2, '9999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    Rp {{ \App\Support\DecimalMath::formatLocalized((string) $item->line_total, 2, '999999999999999') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="ml-auto max-w-sm space-y-2 border-t border-slate-100 p-5 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">Subtotal</span
                    ><span
                        >Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->subtotal, 2, '999999999999999') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Tax</span
                    ><span
                        >Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->tax_amount, 2, '999999999999999') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Discount</span
                    ><span
                        >Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->discount_amount, 2, '999999999999999') }}</span>
                </div>
                <div class="flex justify-between border-t border-slate-200 pt-2 font-bold">
                    <span>Total</span
                    ><span
                        >Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->total_amount, 2, '999999999999999') }}</span>
                </div>
            </div>
        </section>
        @if ($order->notes)
            <section class="mt-4 rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Notes</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $order->notes }}</p>
            </section>
        @endif
        <section class="mt-6 flex flex-wrap gap-3">
            @if ($order->status === 'draft')
                <a
                    href="{{ route('workspaces.purchase-orders.edit', [$tenant->slug, $order->id]) }}"
                    class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-white"
                >Edit draft</a>
                <form
                    method="POST"
                    action="{{ route('workspaces.purchase-orders.order', [$tenant->slug, $order->id]) }}"
                    onsubmit="return confirm('Mark this purchase order as ordered?');"
                >
                    @csrf
                    <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
                        Mark as ordered
                    </button>
                </form>
                <form
                    method="POST"
                    action="{{ route('workspaces.purchase-orders.cancel', [$tenant->slug, $order->id]) }}"
                    onsubmit="return confirm('Cancel this draft?');"
                >
                    @csrf
                    <button class="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-600">
                        Cancel draft
                    </button>
                </form>
            @elseif (in_array($order->status, ['ordered', 'partially_received'], true))
                <form
                    method="POST"
                    action="{{ route('workspaces.purchase-orders.receive', [$tenant->slug, $order->id]) }}"
                    class="w-full rounded-xl border border-slate-200 bg-white p-5"
                >
                    @csrf
                    <h2 class="font-semibold text-slate-900">Receive goods</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        Enter the quantities received in this delivery. Inventory will be updated in the selected
                        destination location.
                    </p>
                    <div class="mt-4 space-y-3">
                        @foreach ($items as $item)
                            @php($remaining = max(0, (float) $item->quantity - (float) $item->received_quantity))
                            <label class="grid items-center gap-2 text-sm sm:grid-cols-2"
                                ><span
                                    >{{ $item->product->name }}
                                    <span class="text-slate-500"
                                        >· remaining {{ \App\Support\DecimalMath::formatLocalizedTrimmed(\App\Support\DecimalMath::nonNegativeDifference((string) $item->quantity, (string) $item->received_quantity, 4, '999999999999'), (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}</span
                                    ></span
                                ><input
                                    type="number"
                                    name="received_quantities[{{ $item->id }}]"
                                    min="0"
                                    max="{{ $remaining }}"
                                    step="0.0001"
                                    value="0"
                                    class="rounded-lg border-slate-300 text-sm"
                            /></label>
                        @endforeach
                    </div>
                    <button class="mt-4 rounded-lg bg-green-700 px-4 py-2 text-sm font-semibold text-white">
                        Post received quantities
                    </button>
                </form>
                <form
                    method="POST"
                    action="{{ route('workspaces.purchase-orders.cancel', [$tenant->slug, $order->id]) }}"
                    onsubmit="return confirm('Cancel this order?');"
                >
                    @csrf
                    <button class="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-600">
                        Cancel order
                    </button>
                </form>
            @endif
        </section>
    </div>
@endsection
