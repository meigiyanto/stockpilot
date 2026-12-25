@extends('layouts.app')

@section('title', 'Inventory')

@section('content')
<div class="mx-auto max-w-7xl px-5 py-10">
    <header class="mb-8 flex flex-wrap items-center justify-between gap-4"><div><a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600">← Back to dashboard</a><h1 class="mt-2 text-2xl font-bold text-slate-900">Inventory</h1><p class="mt-1 text-sm text-slate-500">Stock balances and immutable movement history for {{ $tenant->name }}.</p></div></header>
    @if (session('status')) <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div> @endif
    @if ($errors->any()) <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div> @endif
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900">Record stock adjustment</h2>
        <form method="POST" action="{{ route('workspaces.inventory.adjust', $tenant->slug) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">@csrf
            <select name="product_id" required class="rounded-lg border-slate-300 text-sm"><option value="">Select product</option>@foreach ($tenant->products()->where('track_inventory', true)->where('status', 'active')->orderBy('name')->get() as $product)<option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }} ({{ $product->sku }})</option>@endforeach</select>
            <select name="warehouse_id" required class="rounded-lg border-slate-300 text-sm"><option value="">Select warehouse</option>@foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') == $warehouse->id)>{{ $warehouse->name }} — {{ $warehouse->branch->name }}</option>@endforeach</select>
            <select name="location_id" required class="rounded-lg border-slate-300 text-sm"><option value="">Select storage location</option>@foreach ($locations as $location)<option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->warehouse->name }} · {{ $location->code }} — {{ $location->name }}</option>@endforeach</select>
            <select name="direction" required class="rounded-lg border-slate-300 text-sm"><option value="in" @selected(old('direction') === 'in')>Stock in</option><option value="out" @selected(old('direction') === 'out')>Stock out</option></select>
            <input type="number" name="quantity" min="0.0001" step="0.0001" value="{{ old('quantity') }}" placeholder="Quantity" required class="rounded-lg border-slate-300 text-sm">
            <input type="number" name="unit_cost" min="0" step="0.01" value="{{ old('unit_cost') }}" placeholder="Unit cost (required for stock in)" class="rounded-lg border-slate-300 text-sm">
            <input name="reference" value="{{ old('reference') }}" maxlength="100" placeholder="Reference (optional)" class="rounded-lg border-slate-300 text-sm">
            <input name="notes" value="{{ old('notes') }}" maxlength="2000" placeholder="Notes (optional)" class="rounded-lg border-slate-300 text-sm sm:col-span-2">
            <div class="sm:col-span-2 lg:col-span-4"><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Record movement</button></div>
        </form>
    </section>
    <section class="mb-6 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 p-5"><h2 class="font-semibold text-slate-900">Stock balances by location</h2></div>
        <form method="GET" class="flex flex-wrap gap-2 p-4"><input name="search" value="{{ request('search') }}" placeholder="Search product or SKU" class="rounded-lg border-slate-300 text-sm"><select name="warehouse_id" class="rounded-lg border-slate-300 text-sm"><option value="">All warehouses</option>@foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((string) request('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>@endforeach</select><select name="location_id" class="rounded-lg border-slate-300 text-sm"><option value="">All locations</option>@foreach ($locations as $location)<option value="{{ $location->id }}" @selected((string) request('location_id') === (string) $location->id)>{{ $location->warehouse->name }} · {{ $location->code }}</option>@endforeach</select><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Filter</button></form>
        <table class="w-full min-w-[820px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Product</th><th class="px-5 py-3">SKU</th><th class="px-5 py-3">Warehouse</th><th class="px-5 py-3">Location</th><th class="px-5 py-3 text-right">On hand</th><th class="px-5 py-3">Updated</th></tr></thead><tbody class="divide-y divide-slate-100">
        @forelse ($stocks as $stock)<tr><td class="px-5 py-4 font-medium text-slate-900">{{ $stock->product->name }}</td><td class="px-5 py-4">{{ $stock->product->sku }}</td><td class="px-5 py-4">{{ $stock->warehouse->name }}</td><td class="px-5 py-4">{{ $stock->location->code }} — {{ $stock->location->name }}</td><td class="px-5 py-4 text-right font-semibold tabular-nums">{{ number_format((float) $stock->quantity, 4, ',', '.') }} {{ $stock->product->unit->symbol ?: $stock->product->unit->code }}</td><td class="px-5 py-4 text-slate-500">{{ $stock->updated_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}</td></tr>
        @empty<tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No stock balances yet.</td></tr>@endforelse
        </tbody></table><div class="p-4">{{ $stocks->links() }}</div>
    </section>
    <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 p-5"><h2 class="font-semibold text-slate-900">Recent stock movements</h2></div><table class="w-full min-w-[820px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Product</th><th class="px-5 py-3">Warehouse</th><th class="px-5 py-3">Location</th><th class="px-5 py-3">Movement</th><th class="px-5 py-3 text-right">Quantity</th><th class="px-5 py-3">Reference</th><th class="px-5 py-3">By</th></tr></thead><tbody class="divide-y divide-slate-100">
    @forelse ($movements as $movement)<tr><td class="px-5 py-4">{{ $movement->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}</td><td class="px-5 py-4">{{ $movement->product->name }}</td><td class="px-5 py-4">{{ $movement->warehouse->name }}</td><td class="px-5 py-4">{{ $movement->location->code }}</td><td class="px-5 py-4"><span class="{{ $movement->direction === 'in' ? 'text-green-700' : 'text-red-700' }}">{{ strtoupper($movement->direction) }} · {{ ucfirst($movement->reason) }}</span></td><td class="px-5 py-4 text-right tabular-nums">{{ number_format((float) $movement->quantity, 4, ',', '.') }}</td><td class="px-5 py-4">{{ $movement->reference ?: '—' }}</td><td class="px-5 py-4">{{ $movement->creator?->name ?: 'System' }}</td></tr>
    @empty<tr><td colspan="8" class="px-5 py-10 text-center text-slate-500">No stock movements recorded.</td></tr>@endforelse
    </tbody></table></section>
</div>
@endsection
