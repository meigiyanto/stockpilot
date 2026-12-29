<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Product name<input
                name="name"
                value="{{ old('name', $product?->name) }}"
                required
                maxlength="180"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >SKU<input
                name="sku"
                value="{{ old('sku', $product?->sku) }}"
                required
                maxlength="64"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Barcode<input
                name="barcode"
                value="{{ old('barcode', $product?->barcode) }}"
                maxlength="100"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Category<select name="category_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">Uncategorized</option>
                @foreach ($categories as $category)
                    <option
                        value="{{ $category->id }}"
                        @selected((string) old('category_id', $product?->category_id) === (string) $category->id)
                    >
                        {{ $category->name }}
                    </option>
                @endforeach</select
        ></label>
        <label class="block text-sm font-medium text-slate-700"
            >Unit<select name="unit_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">Select unit</option>
                @foreach ($units as $unit)
                    <option
                        value="{{ $unit->id }}"
                        @selected((string) old('unit_id', $product?->unit_id) === (string) $unit->id)
                    >
                        {{ $unit->name }} ({{ $unit->code }})
                    </option>
                @endforeach</select
        ></label>
        <label class="block text-sm font-medium text-slate-700"
            >Cost price (Rp)<input
                type="number"
                name="cost_price"
                value="{{ old('cost_price', $product?->cost_price ?? '0.00') }}"
                required
                min="0"
                step="0.01"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Selling price (Rp)<input
                type="number"
                name="selling_price"
                value="{{ old('selling_price', $product?->selling_price ?? '0.00') }}"
                required
                min="0"
                step="0.01"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Reorder level<input
                type="number"
                name="reorder_level"
                value="{{ \App\Support\DecimalMath::formatForInput((string) old('reorder_level', $product?->reorder_level ?? '0')) }}"
                required
                min="0"
                step="0.0001"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="active" @selected(old('status', $product?->status ?? 'active') === 'active')>
                    Active
                </option>
                <option value="inactive" @selected(old('status', $product?->status) === 'inactive')>Inactive</option>
            </select></label>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-700 sm:col-span-2"
            ><input type="hidden" name="track_inventory" value="0" /><input
                type="checkbox"
                name="track_inventory"
                value="1"
                @checked((bool) old('track_inventory', $product?->track_inventory ?? true))
                class="rounded border-slate-300 text-blue-600"
            />
            Track inventory for this product</label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Description<textarea
                name="description"
                rows="3"
                maxlength="5000"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                >{{ old('description', $product?->description) }}</textarea>
        </label>
    </div>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.products.index', $tenant->slug) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
            >Cancel</a
        ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save product</button>
    </div>
</div>
