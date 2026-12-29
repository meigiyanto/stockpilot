@extends('layouts.app')

@section('title', 'Purchase orders')

@section('content')
    <div class="mx-auto max-w-7xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Purchase orders</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Purchase and receiving workflow</p>
            </div>
            <a
                href="{{ route('workspaces.purchase-orders.create', $tenant->slug) }}"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
            >Create purchase order</a>
        </header>
        
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        <section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <form method="GET" class="mb-4 flex flex-wrap gap-2 p-4">
                <input
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search order or supplier"
                    class="rounded-lg border-slate-300 text-sm"
                /><select name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach (['draft', 'ordered', 'partially_received', 'received', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>
                            {{ ucfirst(str_replace('_', ' ', $status)) }}
                        </option>
                    @endforeach</select
                ><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Filter</button>
            </form>
            
            <div>
                <div class="table-responsive" data-responsive-table>
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Order</th>
                                <th class="px-5 py-3">Supplier</th>
                                <th class="px-5 py-3">Warehouse</th>
                                <th class="px-5 py-3">Date</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($orders as $order)
                                <tr>
                                    <td class="px-5 py-4 font-medium">
                                        <a
                                            href="{{ route('workspaces.purchase-orders.show', [$tenant->slug, $order->id]) }}"
                                            class="text-blue-700"
                                        >{{ $order->order_number }}</a>
                                    </td>
                                    <td class="px-5 py-4">{{ $order->supplier->name }}</td>
                                    <td class="px-5 py-4">{{ $order->warehouse->name }}</td>
                                    <td class="px-5 py-4">
                                        {{ $order->created_at->timezone(config('app.business_timezone'))->format('d M Y') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full bg-slate-100 px-2 py-1 text-xs">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                                    </td>
                                    <td class="px-5 py-4 text-right tabular-nums">
                                        Rp {{ \App\Support\DecimalMath::formatLocalized((string) $order->total_amount, 2, '999999999999999') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-10 text-center text-slate-500">
                                        No purchase orders yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-4">@include('components.table-pagination', ['paginator' => $orders])</div>
        </section>
    </div>
@endsection
