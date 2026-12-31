<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-5 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Location code
            <input
                name="code"
                value="{{ old('code', $location?->code) }}"
                required
                maxlength="32"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Location name
            <input
                name="name"
                value="{{ old('name', $location?->name) }}"
                required
                maxlength="120"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Zone
            <input
                name="zone"
                value="{{ old('zone', $location?->zone) }}"
                maxlength="60"
                placeholder="e.g. ZONE-A"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Aisle
            <input
                name="aisle"
                value="{{ old('aisle', $location?->aisle) }}"
                maxlength="60"
                placeholder="e.g. A-01"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Rack
            <input
                name="rack"
                value="{{ old('rack', $location?->rack) }}"
                maxlength="60"
                placeholder="e.g. R-02"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Bin
            <input
                name="bin"
                value="{{ old('bin', $location?->bin) }}"
                maxlength="60"
                placeholder="e.g. B-04"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
    </div>
    <label class="block text-sm font-medium text-slate-700"
        >Notes
        <textarea
            name="notes"
            rows="3"
            maxlength="2000"
            class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        >{{ old('notes', $location?->notes) }}</textarea>
    </label>
    <label class="block text-sm font-medium text-slate-700"
        >Status
        <select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            <option value="active" @selected(old('status', $location?->status ?? 'active') === 'active')>Active</option>
            <option value="inactive" @selected(old('status', $location?->status) === 'inactive')>Inactive</option>
        </select>
    </label>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id]) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
        >Cancel</a>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save location</button>
    </div>
</div>
