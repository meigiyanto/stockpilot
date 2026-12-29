<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Customer name<input
                name="name"
                value="{{ old('name', $customer?->name) }}"
                required
                maxlength="180"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Customer code<input
                name="code"
                value="{{ old('code', $customer?->code) }}"
                required
                maxlength="32"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Email<input
                type="email"
                name="email"
                value="{{ old('email', $customer?->email) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Phone<input
                name="phone"
                value="{{ old('phone', $customer?->phone) }}"
                maxlength="40"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Tax number<input
                name="tax_number"
                value="{{ old('tax_number', $customer?->tax_number) }}"
                maxlength="80"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="active" @selected(old('status', $customer?->status ?? 'active') === 'active')>
                    Active
                </option>
                <option value="inactive" @selected(old('status', $customer?->status) === 'inactive')>Inactive</option>
            </select></label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Address<input
                name="address"
                value="{{ old('address', $customer?->address) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Notes<textarea
                name="notes"
                rows="3"
                maxlength="2000"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                >{{ old('notes', $customer?->notes) }}</textarea>
        </label>
    </div>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.customers.index', $tenant->slug) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
            >Cancel</a
        ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save customer</button>
    </div>
</div>
