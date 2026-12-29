<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Unit name<input
                name="name"
                value="{{ old('name', $unit?->name) }}"
                required
                maxlength="80"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Code<input
                name="code"
                value="{{ old('code', $unit?->code) }}"
                required
                maxlength="20"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Symbol<input
                name="symbol"
                value="{{ old('symbol', $unit?->symbol) }}"
                maxlength="20"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Decimal places<input
                type="number"
                name="decimal_places"
                value="{{ old('decimal_places', $unit?->decimal_places ?? 0) }}"
                required
                min="0"
                max="4"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="active" @selected(old('status', $unit?->status ?? 'active') === 'active')>Active</option>
                <option value="inactive" @selected(old('status', $unit?->status) === 'inactive')>Inactive</option>
            </select></label>
    </div>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.units.index', $tenant->slug) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
            >Cancel</a
        ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save unit</button>
    </div>
</div>
