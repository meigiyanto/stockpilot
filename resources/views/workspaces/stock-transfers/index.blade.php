@extends('layouts.app')

@section('title', 'Stock transfers')

@section('content')
    <div class="mx-auto max-w-7xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Stock transfers</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Move stock between storage locations</p>
            </div>
            <a
                href="{{ route('workspaces.stock-transfers.create', $tenant->slug) }}"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
            >Create transfer</a>
        </header>
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        <section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <form method="GET" class="mb-4 flex flex-wrap gap-2 p-4">
                <input
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search transfer or warehouse"
                    class="rounded-lg border-slate-300 text-sm"
                /><select name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach (['draft', 'posted', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>
                            {{ ucfirst($status) }}
                        </option>
                    @endforeach</select
                ><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Filter</button>
            </form>
            <div>
                <div class="table-responsive" data-responsive-table>
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Transfer</th>
                                <th class="px-5 py-3">Source</th>
                                <th class="px-5 py-3">Destination</th>
                                <th class="px-5 py-3">Created</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($transfers as $transfer)
                                <tr>
                                    <td class="px-5 py-4 font-medium">
                                        <a
                                            href="{{ route('workspaces.stock-transfers.show', [$tenant->slug, $transfer->id]) }}"
                                            class="text-blue-700"
                                        >{{ $transfer->transfer_number }}</a>
                                    </td>
                                    <td class="px-5 py-4">{{ $transfer->sourceWarehouse->name }}</td>
                                    <td class="px-5 py-4">{{ $transfer->destinationWarehouse->name }}</td>
                                    <td class="px-5 py-4">
                                        {{ $transfer->created_at->timezone(config('app.business_timezone'))->format('d M Y') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full bg-slate-100 px-2 py-1 text-xs">{{ ucfirst($transfer->status) }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-10 text-center text-slate-500">
                                        No stock transfers yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-4">@include('components.table-pagination', ['paginator' => $transfers])</div>
        </section>
    </div>
@endsection
