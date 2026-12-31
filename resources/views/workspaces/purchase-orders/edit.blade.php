@extends('layouts.app')

@section('title', 'Edit purchase order')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a
            href="{{ route('workspaces.purchase-orders.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to purchase orders</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit draft purchase order</h1>
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <form
            method="POST"
            action="{{ route('workspaces.purchase-orders.update', [$tenant->slug, $order->id]) }}"
            class="mt-6 space-y-6"
        >
            @csrf
            @method('PUT')
            <section class="grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700"
                    >Supplier<select
                        name="supplier_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select supplier</option>
                        @foreach ($suppliers as $supplier)
                            <option
                                value="{{ $supplier->id }}"
                                @selected(old('supplier_id', $order->supplier_id) == $supplier->id)
                            >
                                {{ $supplier->name }} ({{ $supplier->code }})
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Expected delivery date<input
                        type="date"
                        name="expected_at"
                        value="{{ old('expected_at', $order->expected_at?->format('Y-m-d')) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Destination warehouse<select
                        name="warehouse_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option
                                value="{{ $warehouse->id }}"
                                @selected(old('warehouse_id', $order->warehouse_id) == $warehouse->id)
                            >
                                {{ $warehouse->branch->name }} — {{ $warehouse->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Destination location<select
                        name="location_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select location</option>
                        @foreach ($locations as $location)
                            <option
                                value="{{ $location->id }}"
                                @selected(old('location_id', $order->location_id) == $location->id)
                            >
                                {{ $location->warehouse->name }} · {{ $location->code }} — {{ $location->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Tax amount (Rp)<input
                        type="number"
                        name="tax_amount"
                        min="0"
                        step="0.01"
                        value="{{ old('tax_amount', $order->tax_amount) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Discount amount (Rp)<input
                        type="number"
                        name="discount_amount"
                        min="0"
                        step="0.01"
                        value="{{ old('discount_amount', $order->discount_amount) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
                    >Notes<textarea
                        name="notes"
                        rows="2"
                        maxlength="4000"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                        >{{ old('notes', $order->notes) }}</textarea>
                </label>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-6">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="font-semibold text-slate-900">Order items</h2>
                    <button
                        type="button"
                        id="add-purchase-item"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        Add item
                    </button>
                </div>
                <div id="purchase-items" class="space-y-3">
                    @foreach (old('items', $order->items->map(fn ($item) => ['product_id' => $item->product_id, 'quantity' => $item->quantity, 'unit_cost' => $item->unit_cost])->all()) as $index => $item)
                        <div
                            class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12"
                            data-purchase-item
                        >
                            <label class="text-sm sm:col-span-6"
                                >Product<select
                                    name="items[{{ $index }}][product_id]"
                                    required
                                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                                >
                                    <option value="">Select product</option>
                                    @foreach ($products as $product)
                                        <option
                                            value="{{ $product->id }}"
                                            @selected(($item['product_id'] ?? '') == $product->id)
                                        >
                                            {{ $product->name }} · {{ $product->sku }}
                                        </option>
                                    @endforeach</select
                            ></label>
                            <label class="text-sm sm:col-span-2"
                                >Quantity<input
                                    type="number"
                                    name="items[{{ $index }}][quantity]"
                                    value="{{ \App\Support\DecimalMath::formatForInput((string) ($item['quantity'] ?? '')) }}"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                            /></label>
                            <label class="text-sm sm:col-span-3"
                                >Unit cost (Rp)<input
                                    type="number"
                                    name="items[{{ $index }}][unit_cost]"
                                    value="{{ $item['unit_cost'] ?? '' }}"
                                    min="0"
                                    step="0.01"
                                    required
                                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                            /></label>
                            <div class="flex items-end sm:col-span-1">
                                <button
                                    type="button"
                                    data-remove-item
                                    class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                                >
                                    ×
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="purchase-item-template"
                    ><div class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12" data-purchase-item>
                        <label class="text-sm sm:col-span-6"
                            >Product<select
                                name="items[__INDEX__][product_id]"
                                required
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                            >
                                <option value="">Select product</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">
                                        {{ $product->name }} · {{ $product->sku }}
                                    </option>
                                @endforeach</select></label
                        ><label class="text-sm sm:col-span-2"
                            >Quantity<input
                                type="number"
                                name="items[__INDEX__][quantity]"
                                value="1"
                                min="0.0001"
                                step="0.0001"
                                required
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm" /></label
                        ><label class="text-sm sm:col-span-3"
                            >Unit cost (Rp)<input
                                type="number"
                                name="items[__INDEX__][unit_cost]"
                                value="0.00"
                                min="0"
                                step="0.01"
                                required
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                        /></label>
                        <div class="flex items-end sm:col-span-1">
                            <button
                                type="button"
                                data-remove-item
                                class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                            >
                                ×
                            </button>
                        </div>
                    </div></template>
                <p class="mt-3 text-xs text-slate-500">
                    Order totals are calculated by the server from line quantities, unit costs, tax, and discount.
                </p>
            </section>
            <div class="flex justify-end gap-3">
                <a
                    href="{{ route('workspaces.purchase-orders.index', $tenant->slug) }}"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Cancel</a
                ><button class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white">Update draft</button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const list = document.getElementById('purchase-items');
            const template = document.getElementById('purchase-item-template');
            const indexes = [...list.querySelectorAll('select[name^="items["]')].map((element) =>
                Number(element.name.match(/^items\[(\d+)\]/)?.[1] ?? -1),
            );
            let nextIndex = Math.max(-1, ...indexes) + 1;
            document.getElementById('add-purchase-item').addEventListener('click', () => {
                if (nextIndex >= 100) return;
                const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
                list.insertAdjacentHTML('beforeend', html);
            });
            list.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-item]');
                if (!button) return;
                if (list.querySelectorAll('[data-purchase-item]').length > 1)
                    button.closest('[data-purchase-item]').remove();
            });
        })();
    </script>
@endsection
