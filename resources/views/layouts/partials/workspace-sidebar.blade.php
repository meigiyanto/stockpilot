@php
    $workspaceNavigation = [
        ['label' => 'Dashboard', 'route' => 'workspaces.show', 'active' => 'workspaces.show'],
        ['label' => 'Branches & Warehouses', 'route' => 'workspaces.branches.index', 'active' => 'workspaces.branches.*'],
        ['label' => 'Products', 'route' => 'workspaces.products.index', 'active' => 'workspaces.products.*'],
        ['label' => 'Categories', 'route' => 'workspaces.categories.index', 'active' => 'workspaces.categories.*'],
        ['label' => 'Units', 'route' => 'workspaces.units.index', 'active' => 'workspaces.units.*'],
        ['label' => 'Inventory', 'route' => 'workspaces.inventory.index', 'active' => 'workspaces.inventory.*'],
        ['label' => 'Suppliers', 'route' => 'workspaces.suppliers.index', 'active' => 'workspaces.suppliers.*'],
        ['label' => 'Purchase Orders', 'route' => 'workspaces.purchase-orders.index', 'active' => 'workspaces.purchase-orders.*'],
        ['label' => 'Customers', 'route' => 'workspaces.customers.index', 'active' => 'workspaces.customers.*'],
        ['label' => 'Sales Orders', 'route' => 'workspaces.sales-orders.index', 'active' => 'workspaces.sales-orders.*'],
        ['label' => 'Stock Transfers', 'route' => 'workspaces.stock-transfers.index', 'active' => 'workspaces.stock-transfers.*'],
        ['label' => 'Stock Adjustments', 'route' => 'workspaces.stock-adjustments.index', 'active' => 'workspaces.stock-adjustments.*'],
        ['label' => 'Reports', 'route' => 'workspaces.reports.index', 'active' => 'workspaces.reports.*'],
        ['label' => 'Workspace Members', 'route' => 'workspaces.members.index', 'active' => 'workspaces.members.*', 'owner' => true],
        ['label' => 'Billing & Subscription', 'route' => 'workspaces.billing.index', 'active' => 'workspaces.billing.*', 'owner' => true],
        ['label' => 'Audit Logs', 'route' => 'workspaces.audit-logs.index', 'active' => 'workspaces.audit-logs.*', 'owner' => true],
    ];
    $isWorkspaceOwner = auth()->user()?->isTenantOwner($tenant) ?? false;
    $workspaceNavigation = array_values(array_filter(
        $workspaceNavigation,
        fn (array $item): bool => $isWorkspaceOwner || ! ($item['owner'] ?? false),
    ));
@endphp
<div data-sidebar-overlay aria-hidden="true"
    class="pointer-events-none fixed inset-0 z-40 bg-slate-950/60 opacity-0 transition-opacity duration-300 md:hidden"></div>
<aside id="workspace-sidebar" data-sidebar data-open="false" aria-label="Workspace navigation"
    class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] shrink-0 -translate-x-full flex-col bg-slate-900 text-white shadow-xl transition-transform duration-300 ease-in-out md:static md:z-auto md:max-w-none md:translate-x-0 md:shadow-none">
    <div class="border-b border-slate-800 px-6 py-6">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-2xl font-bold tracking-tight">StockPilot</a>
                <p class="mt-1 text-xs text-slate-400">Inventory Management</p>
            </div>
            <button type="button" data-sidebar-close aria-label="Close navigation menu"
                class="-mr-2 rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-white md:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
        <p class="mt-5 truncate text-sm font-semibold text-white">{{ $tenant->name }}</p>
        <a href="{{ route('workspaces.index') }}" class="mt-1 inline-block text-xs text-slate-400 hover:text-white">Switch workspace</a>
    </div>
    <nav class="flex-1 space-y-1 overflow-y-auto p-4">
        @foreach ($workspaceNavigation as $item)
            <a href="{{ route($item['route'], $tenant->slug) }}" class="block rounded-lg px-4 py-3 text-sm font-medium transition {{ request()->routeIs($item['active']) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">{{ $item['label'] }}</a>
        @endforeach
        @if (auth()->user()?->is_platform_admin)
            <a href="{{ route('platform.plans.index') }}" class="block rounded-lg px-4 py-3 text-sm font-medium text-slate-300 hover:bg-slate-800 hover:text-white">Platform Plans</a>
        @endif
    </nav>
    <div class="border-t border-slate-800 p-4">
        <p class="truncate px-4 text-xs text-slate-400">{{ auth()->user()?->name }}</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<button class="w-full rounded-lg px-4 py-2 text-left text-sm text-slate-300 hover:bg-slate-800">Sign out</button></form>
    </div>
</aside>
<div class="min-w-0 flex-1">
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 md:hidden">
        <button type="button" data-sidebar-toggle aria-label="Open navigation menu" aria-expanded="false"
            aria-controls="workspace-sidebar"
            class="-ml-1 rounded-lg p-2 text-slate-700 hover:bg-slate-100">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
            </svg>
        </button>
        <div class="min-w-0 flex-1">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="block truncate font-bold text-slate-900">StockPilot</a>
            <span class="block truncate text-xs text-slate-500">{{ $tenant->name }}</span>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="shrink-0">@csrf<button class="rounded-lg px-2 py-2 text-xs font-medium text-slate-500 hover:bg-slate-100">Sign out</button></form>
    </header>
    <div class="min-w-0">
        @yield('content')
    </div>
</div>