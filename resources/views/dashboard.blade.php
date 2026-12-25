@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="flex min-h-screen">
    <aside class="hidden w-64 shrink-0 bg-slate-900 p-6 text-white md:block">
        <h1 class="text-2xl font-bold tracking-tight">StockPilot</h1>
        <p class="mt-1 text-xs text-slate-400">Inventory Management</p>
        <nav class="mt-10 space-y-2">
            @if (isset($tenant))
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="block rounded-lg bg-blue-600 px-4 py-3 text-sm font-medium">Dashboard</a>
            @else
                <a href="/" class="block rounded-lg bg-blue-600 px-4 py-3 text-sm font-medium">Dashboard</a>
            @endif
            @if (isset($tenant) && ($isTenantOwner ?? false))
                <a href="{{ route('workspaces.products.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Products</a>
                <a href="{{ route('workspaces.categories.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Categories</a>
                <a href="{{ route('workspaces.units.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Units</a>
                <a href="{{ route('workspaces.branches.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Branches & Warehouses</a>
                <a href="{{ route('workspaces.members.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Workspace Members</a>
            @endif
            @if (isset($tenant) && ($isTenantOwner ?? false))
                <a href="{{ route('workspaces.inventory.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Inventory</a>
                <a href="{{ route('workspaces.suppliers.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Suppliers</a>
                <a href="{{ route('workspaces.purchase-orders.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Purchase Orders</a>
                <a href="{{ route('workspaces.customers.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Customers</a>
                <a href="{{ route('workspaces.sales-orders.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Sales Orders</a>
                <a href="{{ route('workspaces.stock-transfers.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Stock Transfers</a>
                <a href="{{ route('workspaces.stock-adjustments.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Stock Adjustments</a>
                <a href="{{ route('workspaces.stock-adjustments.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Stock Adjustments</a>
                <a href="{{ route('workspaces.stock-transfers.index', $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm text-slate-300 hover:bg-slate-800">Stock Transfers</a>
            @else
                <span class="block rounded-lg px-4 py-3 text-sm text-slate-500">Inventory</span>
            @endif
        </nav>
    </aside>

    <main class="min-w-0 flex-1 p-5 md:p-8">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div><p class="text-sm text-slate-500">Inventory Overview</p><h2 class="mt-1 text-2xl font-bold">Dashboard</h2></div>
            <div class="flex items-center gap-3">
                @if (isset($tenant)) <a href="{{ route('workspaces.index') }}" class="text-sm font-medium text-blue-600">Switch workspace</a> @endif
                <div class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm">Workspace: <strong>{{ $tenant->name ?? 'Demo Company' }}</strong></div>
                @auth
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium">Sign out</button></form>
                @else
                    <a href="{{ route('login') }}" class="text-sm font-medium text-blue-600">Sign in</a>
                    <a href="{{ route('register') }}" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white">Create account</a>
                @endauth
            </div>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([['Total Products', '0', 'blue'], ['Total Warehouses', '0', 'violet'], ['Low Stock Items', '0', 'amber'], ['Inventory Value', 'Rp 0', 'emerald']] as $stat)
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm text-slate-500">{{ $stat[0] }}</p><p class="mt-3 text-2xl font-bold text-slate-900">{{ $stat[1] }}</p></div>
            @endforeach
        </section>

        <section class="mt-6 grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h3 class="font-semibold">Recent Stock Movements</h3><p class="mt-4 text-sm text-slate-500">No inventory transactions yet.</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h3 class="font-semibold">Low Stock Alerts</h3><p class="mt-4 text-sm text-slate-500">No low-stock products.</p></div>
        </section>
    </main>
</div>
@endsection
