@extends('layouts.app')

@section('title', 'Create stock count')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a
            href="{{ route('workspaces.stock-adjustments.index', $tenant->slug) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to stock adjustments</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create physical stock count</h1>
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <form
            method="POST"
            action="{{ route('workspaces.stock-adjustments.store', $tenant->slug) }}"
            class="mt-6 space-y-6"
        >
            @csrf
            <section class="grid gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700"
                    >Warehouse<select
                        name="warehouse_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected(old('warehouse_id') == $warehouse->id)>
                                {{ $warehouse->branch->name }} — {{ $warehouse->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Location<select
                        name="location_id"
                        required
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">Select location</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>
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
                    <h2 class="font-semibold text-slate-900">Counted products</h2>
                    <button
                        type="button"
                        id="add-count-item"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        Add product
                    </button>
                </div>
                <div id="count-items" class="space-y-3">
                    @foreach (old('items', [['product_id' => '', 'counted_quantity' => '0']]) as $index => $item)
                        <div class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12" data-count-item>
                            <label class="text-sm sm:col-span-8"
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
                            <label class="text-sm sm:col-span-3"
                                >Physical quantity<input
                                    type="number"
                                    name="items[{{ $index }}][counted_quantity]"
                                    value="{{ $item['counted_quantity'] ?? '' }}"
                                    min="0"
                                    step="0.0001"
                                    required
                                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                            /></label>
                            <div class="flex items-end sm:col-span-1">
                                <button
                                    type="button"
                                    data-remove-count-item
                                    class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                                >
                                    ×
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="count-item-template"
                    ><div class="grid gap-3 rounded-lg border border-slate-100 p-3 sm:grid-cols-12" data-count-item>
                        <label class="text-sm sm:col-span-8"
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
                        ><label class="text-sm sm:col-span-3"
                            >Physical quantity<input
                                type="number"
                                name="items[__INDEX__][counted_quantity]"
                                value="0"
                                min="0"
                                step="0.0001"
                                required
                                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                        /></label>
                        <div class="flex items-end sm:col-span-1">
                            <button
                                type="button"
                                data-remove-count-item
                                class="w-full rounded-lg border border-red-200 px-2 py-2 text-sm text-red-600"
                            >
                                ×
                            </button>
                        </div>
                    </div></template>
                <p class="mt-3 text-xs text-slate-500">
                    The system balance is captured when you post the count, not when the draft is created. Posting
                    creates ledger movements for each difference.
                </p>
            </section>
            <div class="flex justify-end gap-3">
                <a
                    href="{{ route('workspaces.stock-adjustments.index', $tenant->slug) }}"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Cancel</a
                ><button class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white">
                    Save count draft
                </button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const list = document.getElementById('count-items');
            const template = document.getElementById('count-item-template');
            const indexes = [...list.querySelectorAll('select[name^="items["')].map((element) =>
                Number(element.name.match(/^items\[(\d+)\]/)?.[1] ?? -1),
            );
            let nextIndex = Math.max(-1, ...indexes) + 1;
            document.getElementById('add-count-item').addEventListener('click', () => {
                if (nextIndex >= 200) return;
                list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
            });
            list.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-count-item]');
                if (!button) return;
                if (list.querySelectorAll('[data-count-item]').length > 1) button.closest('[data-count-item]').remove();
            });
        })();
    </script>
@endsection
