<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <label class="block text-sm font-medium text-slate-700"
        >Warehouse name
        <input
            name="name"
            value="{{ old('name', $warehouse?->name) }}"
            required
            maxlength="120"
            class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        />
    </label>
    <label class="block text-sm font-medium text-slate-700"
        >Warehouse code
        <input
            name="code"
            value="{{ old('code', $warehouse?->code) }}"
            required
            maxlength="32"
            class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        />
    </label>
    <label class="block text-sm font-medium text-slate-700"
        >Address
        <input
            name="address"
            value="{{ old('address', $warehouse?->address) }}"
            maxlength="255"
            class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        />
    </label>
    <label class="block text-sm font-medium text-slate-700"
        >Status
        <select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            <option value="active" @selected(old('status', $warehouse?->status ?? 'active') === 'active')>
                Active
            </option>
            <option value="inactive" @selected(old('status', $warehouse?->status) === 'inactive')>Inactive</option>
        </select>
    </label>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
        >Cancel</a>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save warehouse</button>
    </div>
</div>
