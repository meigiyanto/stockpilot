@extends('layouts.app')

@section('title', 'Create stock transfer')

@section('content')
    <div class="mx-auto max-w-5xl px-5 py-10">
        <a
            href="{{ route('workspaces.stock-transfers.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to stock transfers</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create stock transfer</h1>
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <form
            method="POST"
            action="{{ route('workspaces.stock-transfers.store', $tenant->slug) }}"
            class="mt-6 space-y-6"
        >
            @csrf
            <section class="grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700"
                    >Source warehouse<select
                        name="source_warehouse_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select source warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option
                                value="{{ $warehouse->id }}"
                                @selected(old('source_warehouse_id') == $warehouse->id)
                            >
                                {{ $warehouse->branch->name }} — {{ $warehouse->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Source location<select
                        name="source_location_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select source location</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}" @selected(old('source_location_id') == $location->id)>
                                {{ $location->warehouse->name }} · {{ $location->code }} — {{ $location->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Destination warehouse<select
                        name="destination_warehouse_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select destination warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option
                                value="{{ $warehouse->id }}"
                                @selected(old('destination_warehouse_id') == $warehouse->id)
                            >
                                {{ $warehouse->branch->name }} — {{ $warehouse->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Destination location<select
                        name="destination_location_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select destination location</option>
                        @foreach ($locations as $location)
                            <option
                                value="{{ $location->id }}"
                                @selected(old('destination_location_id') == $location->id)
                            >
                                {{ $location->warehouse->name }} · {{ $location->code }} — {{ $location->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
                    >Notes<textarea
                        name="notes"
                        rows="2"
                        maxlength="4000"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                        >{{ old('notes') }}</textarea>
                </label>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-6">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="font-semibold text-slate-900">Transfer items</h2>
                    <button
                        type="button"
                        id="add-transfer-item"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        Add item
                    </button>
                </div>
                <div id="transfer-items" class="space-y-3">
                    @foreach (old('items', [['product_id' => '', 'quantity' => '1']]) as $index => $item)
                        <div
                            class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12"
                            data-transfer-item
                        >
                            <label class="text-sm sm:col-span-9"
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
                                    value="{{ $item['quantity'] ?? '' }}"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                            /></label>
                            <div class="flex items-end sm:col-span-1">
                                <button
                                    type="button"
                                    data-remove-transfer-item
                                    class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                                >
                                    ×
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="transfer-item-template"
                    ><div class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12" data-transfer-item>
                        <label class="text-sm sm:col-span-9"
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
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                        /></label>
                        <div class="flex items-end sm:col-span-1">
                            <button
                                type="button"
                                data-remove-transfer-item
                                class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                            >
                                ×
                            </button>
                        </div>
                    </div></template>
            </section>
            <div class="flex justify-end gap-3">
                <a
                    href="{{ route('workspaces.stock-transfers.index', $tenant->slug) }}"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Cancel</a
                ><button class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white">
                    Save transfer draft
                </button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const list = document.getElementById('transfer-items');
            const template = document.getElementById('transfer-item-template');
            const indexes = [...list.querySelectorAll('select[name^="items["')].map((element) =>
                Number(element.name.match(/^items\[(\d+)\]/)?.[1] ?? -1),
            );
            let nextIndex = Math.max(-1, ...indexes) + 1;
            document.getElementById('add-transfer-item').addEventListener('click', () => {
                if (nextIndex >= 100) return;
                list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
            });
            list.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-transfer-item]');
                if (!button) return;
                if (list.querySelectorAll('[data-transfer-item]').length > 1)
                    button.closest('[data-transfer-item]').remove();
            });
        })();
    </script>
@endsection
