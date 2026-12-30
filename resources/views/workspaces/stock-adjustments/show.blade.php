@extends('layouts.app')

@section('title', $adjustment->adjustment_number)

@section('content')
    <div class="mx-auto px-5 py-10">
        <a
            href="{{ route('workspaces.stock-adjustments.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to stock adjustments</a>
        @if (session('status'))
            <div class="mt-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <header class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ $adjustment->adjustment_number }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Created {{ $adjustment->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                </p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-sm">{{ ucfirst($adjustment->status) }}</span>
        </header>
        <section class="mt-6 grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
            <div>
                <p class="text-xs uppercase text-slate-500">Warehouse</p>
                <p class="mt-1 font-semibold">{{ $adjustment->warehouse->name }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Location</p>
                <p class="mt-1 font-semibold">{{ $adjustment->location->code }} — {{ $adjustment->location->name }}</p>
            </div>
            <div>
                <p class="text-xs uppercase text-slate-500">Posted at</p>
                <p class="mt-1 font-semibold">
                    {{ $adjustment->posted_at?->timezone(config('app.business_timezone'))->format('d M Y H:i') ?: 'Not posted' }}
                </p>
            </div>
            @if ($adjustment->external_reference)
                <div>
                    <p class="text-xs uppercase text-slate-500">External reference</p>
                    <p class="mt-1 font-semibold">{{ $adjustment->external_reference }}</p>
                </div>
            @endif
            @include('components.table-pagination', ['paginator' => $items])
        </section>
        <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3 text-right">System quantity</th>
                            <th class="px-5 py-3 text-right">Counted quantity</th>
                            <th class="px-5 py-3 text-right">Difference</th>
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
                                    {{ $item->system_quantity === null ? '—' : \App\Support\DecimalMath::formatLocalizedTrimmed((string) $item->system_quantity, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $item->counted_quantity, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                                <td class="px-5 py-4 text-right tabular-nums">
                                    {{ $item->difference === null ? '—' : \App\Support\DecimalMath::formatLocalizedSignedTrimmed((string) $item->difference, (int) ($item->product->unit?->decimal_places ?? 4), '999999999999') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @if ($adjustment->notes)
            <section class="mt-4 rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="font-semibold">Notes</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $adjustment->notes }}</p>
            </section>
        @endif
        @if ($adjustment->status === 'draft')
            <section class="mt-6 flex flex-wrap gap-3">
                <form
                    method="POST"
                    action="{{ route('workspaces.stock-adjustments.post', [$tenant->slug, $adjustment->id]) }}"
                    onsubmit="
                        return confirm(
                            'Post this physical count? All stock differences will be applied to the ledger.',
                        );
                    "
                >
                    @csrf
                    <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
                        Post stock count
                    </button>
                </form>
                <form
                    method="POST"
                    action="{{ route('workspaces.stock-adjustments.cancel', [$tenant->slug, $adjustment->id]) }}"
                    onsubmit="return confirm('Cancel this draft stock count?');"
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
