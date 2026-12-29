<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Plan name<input
                name="name"
                value="{{ old('name', $plan?->name) }}"
                required
                maxlength="120"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Slug<input
                name="slug"
                value="{{ old('slug', $plan?->slug) }}"
                required
                maxlength="120"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Currency<input
                name="currency"
                value="{{ old('currency', $plan?->currency ?? 'IDR') }}"
                required
                maxlength="3"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Sort order<input
                type="number"
                name="sort_order"
                value="{{ old('sort_order', $plan?->sort_order ?? 0) }}"
                min="0"
                required
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Monthly price (minor currency units)<input
                type="number"
                name="monthly_price"
                value="{{ old('monthly_price', $plan?->monthly_price ?? 0) }}"
                min="0"
                required
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Yearly price (optional)<input
                type="number"
                name="yearly_price"
                value="{{ old('yearly_price', $plan?->yearly_price) }}"
                min="0"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Maximum users<input
                type="number"
                name="max_users"
                value="{{ old('max_users', $plan?->max_users) }}"
                min="1"
                placeholder="Unlimited"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Maximum products<input
                type="number"
                name="max_products"
                value="{{ old('max_products', $plan?->max_products) }}"
                min="1"
                placeholder="Unlimited"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Maximum warehouses<input
                type="number"
                name="max_warehouses"
                value="{{ old('max_warehouses', $plan?->max_warehouses) }}"
                min="1"
                placeholder="Unlimited"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="flex items-center gap-2 pt-6 text-sm"
            ><input type="hidden" name="is_active" value="0" /><input
                type="checkbox"
                name="is_active"
                value="1"
                @checked(old('is_active', $plan?->is_active ?? true))
                class="rounded border-slate-300"
            />
            Active and available for purchase</label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Description<textarea
                name="description"
                rows="2"
                maxlength="2000"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                >{{ old('description', $plan?->description) }}</textarea>
        </label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Features (one per line)<textarea
                name="features_text"
                rows="5"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                >{{ old('features_text', implode("\n", $plan?->features ?? [])) }}</textarea>
        </label>
    </div>
    <p class="text-xs text-slate-500">
        Prices are entered as whole minor units. For IDR, enter rupiah (for example, 99000).
    </p>
    <div class="flex justify-end gap-3">
        <a href="{{ route('platform.plans.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
            >Cancel</a
        ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save plan</button>
    </div>
</div>
