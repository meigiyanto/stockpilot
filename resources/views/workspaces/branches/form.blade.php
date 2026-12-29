<div class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    @if ($errors->any())
        <div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700"
            >Branch name
            <input
                name="name"
                value="{{ old('name', $branch?->name) }}"
                required
                maxlength="120"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Branch code
            <input
                name="code"
                value="{{ old('code', $branch?->code) }}"
                required
                maxlength="32"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Phone
            <input
                name="phone"
                value="{{ old('phone', $branch?->phone) }}"
                maxlength="40"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Email
            <input
                type="email"
                name="email"
                value="{{ old('email', $branch?->email) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700 sm:col-span-2"
            >Address
            <input
                name="address"
                value="{{ old('address', $branch?->address) }}"
                maxlength="255"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >City
            <input
                name="city"
                value="{{ old('city', $branch?->city) }}"
                maxlength="100"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Province
            <input
                name="province"
                value="{{ old('province', $branch?->province) }}"
                maxlength="100"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Postal code
            <input
                name="postal_code"
                value="{{ old('postal_code', $branch?->postal_code) }}"
                maxlength="20"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Country
            <input
                name="country"
                value="{{ old('country', $branch?->country ?? 'Indonesia') }}"
                required
                maxlength="100"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            />
        </label>
        <label class="block text-sm font-medium text-slate-700"
            >Status
            <select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="active" @selected(old('status', $branch?->status ?? 'active') === 'active')>
                    Active
                </option>
                <option value="inactive" @selected(old('status', $branch?->status) === 'inactive')>Inactive</option>
            </select>
        </label>
    </div>
    <div class="flex justify-end gap-3">
        <a
            href="{{ route('workspaces.branches.index', $tenant->slug) }}"
            class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
        >Cancel</a>
        <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save branch</button>
    </div>
</div>
