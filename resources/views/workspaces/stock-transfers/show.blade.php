@extends('layouts.app')

@section('title', $transfer->transfer_number)

@section('content')
    <div class="mx-auto max-w-6xl px-5 py-10">
        <a
            href="{{ route('workspaces.stock-transfers.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to stock transfers</a>
        @if (session('status'))
            <div class="mt-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <header class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ $transfer->transfer_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Created {{ $transfer->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                </p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm">{{ ucfirst($transfer->status) }}</span>
        </header>
        <section class="mt-6 grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
            <div>
                <p class="text-xs uppercase text-slate-500">Source</p>
                <p class="mt-1 font-semibold">{{ $transfer->sourceWarehouse->name }}</p>
                <p class="text-sm text-slate-500">
                    {{ $transfer->sourceLocation->code }} — {{ $transfer->sourceLocation->name }}
                </p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Destination</p>
                <p class="mt-1 font-semibold">{{ $transfer->destinationWarehouse->name }}</p>
                <p class="text-sm text-slate-500">
                    {{ $transfer->destinationLocation->code }} — {{ $transfer->destinationLocation->name }}
                </p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Posted at</p>
                <p class="mt-1 font-semibold">
                    {{ $transfer->posted_at?->timezone(config('app.business_timezone'))->format('d M Y H:i') ?: 'Not posted' }}
                </p>
            </div>
            @include('components.table-pagination', ['paginator' => $items])
        </section>
        <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[620px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3">SKU</th>
                            <th class="px-5 py-3 text-right">Quantity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($items as $item)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $items->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4 font-medium">{{ $item->product->name }}</td>
                                <td class="px-5 py-4">{{ $item->product->sku }}</td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $item->quantity, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @if ($transfer->notes)
            <section class="mt-4 rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Notes</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $transfer->notes }}</p>
            </section>
        @endif
        @if ($transfer->status === 'draft')
            <section class="mt-6 flex gap-3">
                <form
                    method="POST"
                    action="{{ route('workspaces.stock-transfers.post', [$tenant->slug, $transfer->id]) }}"
                    onsubmit="
                        return confirm(
                            'Post this transfer? Stock will be deducted from source and added to destination atomically.',
                        );
                    "
                >
                    @csrf
                    <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
                        Post transfer
                    </button>
                </form>
                <form
                    method="POST"
                    action="{{ route('workspaces.stock-transfers.cancel', [$tenant->slug, $transfer->id]) }}"
                    onsubmit="return confirm('Cancel this draft transfer?');"
                >
                    @csrf
                    <button class="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-600">
                        Cancel draft
                    </button>
                </form>
            </section>
        @endif
    </div>
@endsection
