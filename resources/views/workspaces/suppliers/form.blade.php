<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Supplier name<input
                name="name"
                value="{{ old('name', $supplier?->name) }}"
                required
                maxlength="180"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Supplier code<input
                name="code"
                value="{{ old('code', $supplier?->code) }}"
                required
                maxlength="32"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Contact person<input
                name="contact_person"
                value="{{ old('contact_person', $supplier?->contact_person) }}"
                maxlength="120"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Email<input
                type="email"
                name="email"
                value="{{ old('email', $supplier?->email) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Phone<input
                name="phone"
                value="{{ old('phone', $supplier?->phone) }}"
                maxlength="40"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Tax number<input
                name="tax_number"
                value="{{ old('tax_number', $supplier?->tax_number) }}"
                maxlength="80"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Address<input
                name="address"
                value="{{ old('address', $supplier?->address) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        /></label>
        <label class="block text-sm font-medium text-slate-700"
            >Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="active" @selected(old('status', $supplier?->status ?? 'active') === 'active')>
                    Active
                </option>
                <option value="inactive" @selected(old('status', $supplier?->status) === 'inactive')>Inactive</option>
            </select></label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Notes<textarea
                name="notes"
                rows="3"
                maxlength="2000"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                >{{ old('notes', $supplier?->notes) }}</textarea>
        </label>
    </div>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.suppliers.index', $tenant->slug) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
            >Cancel</a
        ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save supplier</button>
    </div>
</div>
