@extends('layouts.app')

@section('title', 'Products')

@section('content')
    @php($isWorkspaceOwner = auth()->user()?->isTenantOwner($tenant) ?? false)
    <div class="mx-auto max-w-7xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Products</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Manage the tenant product catalog.</p>
            </div>
            @if ($isWorkspaceOwner)
                <a
                    href="{{ route('workspaces.products.create', $tenant->slug) }}"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
                >Add product</a>
            @endif
        </header>
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <section class="mb-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <form method="GET" class="mb-5 grid gap-3 p-4 sm:grid-cols-4">
                <input
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Search name, SKU or barcode"
                    class="rounded-lg border-slate-300 text-sm sm:col-span-2"
                />
                <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option
                            value="{{ $category->id }}"
                            @selected((string) request('category_id') === (string) $category->id)
                        >
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
                <select name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
                <div class="flex flex-wrap gap-2 sm:col-span-4">
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white">Filter</button>
                    <a
                        href="{{ route('workspaces.products.index', $tenant->slug) }}"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Reset</a>
                    <a
                        href="{{ route('workspaces.categories.index', $tenant->slug) }}"
                        class="ml-auto rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Categories</a>
                    <a
                        href="{{ route('workspaces.units.index', $tenant->slug) }}"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Units</a>
                </div>
            </form>
            <div>
                <div class="table-responsive" data-responsive-table>
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">#</th>
                                <th class="px-5 py-3">Product</th>
                                <th class="px-5 py-3">SKU / Barcode</th>
                                <th class="px-5 py-3">Category</th>
                                <th class="px-5 py-3">Unit</th>
                                <th class="px-5 py-3 text-right">Cost price</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($products as $product)
                                <tr>
                                    <td class="px-5 py-4">{{ $loop->iteration + $products->firstItem() - 1 }}</td>
                                    <td class="px-5 py-4">
                                        <p class="font-semibold text-slate-900">{{ $product->name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $product->track_inventory ? 'Inventory tracked' : 'Non-stock item' }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4">
                                        <p>{{ $product->sku }}</p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $product->barcode ?: 'No barcode' }}
                                        </p>
                                    </td>
                                    <td class="px-5 py-4">{{ $product->category?->name ?: 'Uncategorized' }}</td>
                                    <td class="px-5 py-4">{{ $product->unit->name }} ({{ $product->unit->code }})</td>
                                    <td class="px-5 py-4 text-right">
                                        Rp {{ \App\Support\DecimalMath::formatLocalized((string) $product->cost_price, 2, '9999999999999') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full px-2 py-1 text-xs {{ $product->status === 'active' ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600' }}">{{ ucfirst($product->status) }}</span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex gap-2">
                                            @if ($isWorkspaceOwner)
                                                <a
                                                    href="{{ route('workspaces.products.edit', [$tenant->slug, $product->id]) }}"
                                                    class="text-blue-600"
                                                >Edit</a>
                                            @endif
                                            @if ($isWorkspaceOwner)
                                                <form
                                                    method="POST"
                                                    action="{{ route('workspaces.products.destroy', [$tenant->slug, $product->id]) }}"
                                                    onsubmit="return confirm('Delete this product?');"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="text-red-600">Delete</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-10 text-center text-slate-500">
                                        No products found.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-5">@include('components.table-pagination', ['paginator' => $products])</div>
        </section>
    </div>
@endsection
