@php
    $workspaceNavigation = [
        ['label' => 'Dashboard', 'icon' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', 'route' => 'workspaces.show', 'active' => 'workspaces.show'],
        ['label' => 'Branches & Warehouses', 'icon' => 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6', 'route' => 'workspaces.branches.index', 'active' => 'workspaces.branches.*'],
        ['label' => 'Products', 'icon' => 'M21 8l-9-5-9 5v8l9 5 9-5V8zM3 8l9 5 9-5M12 13v8', 'route' => 'workspaces.products.index', 'active' => 'workspaces.products.*'],
        ['label' => 'Categories', 'icon' => 'M20 13l-7 7-9-9V4h7l9 9zM7.5 7.5h.01', 'route' => 'workspaces.categories.index', 'active' => 'workspaces.categories.*'],
        ['label' => 'Units', 'icon' => 'M8 3h8l1 7H7l1-7zM12 10v8M5 21h14M8 18h8', 'route' => 'workspaces.units.index', 'active' => 'workspaces.units.*'],
        ['label' => 'Inventory', 'icon' => 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5', 'route' => 'workspaces.inventory.index', 'active' => 'workspaces.inventory.*'],
        ['label' => 'Suppliers', 'icon' => 'M4 21V10M20 21V10M3 6l1.5-3h15L21 6c0 1.7-1.3 3-3 3-1.2 0-2.2-.7-2.7-1.7-.5 1-1.5 1.7-2.8 1.7S10.2 8.3 9.7 7.3C9.2 8.3 8.2 9 7 9 4.7 9 3 7.7 3 6zM9 21v-6h6v6', 'route' => 'workspaces.suppliers.index', 'active' => 'workspaces.suppliers.*'],
        ['label' => 'Purchase Orders', 'icon' => 'M7 3h7l5 5v13H7zM14 3v5h5M12 11v7M9 15l3 3 3-3', 'route' => 'workspaces.purchase-orders.index', 'active' => 'workspaces.purchase-orders.*'],
        ['label' => 'Customers', 'icon' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8', 'route' => 'workspaces.customers.index', 'active' => 'workspaces.customers.*'],
        ['label' => 'Sales Orders', 'icon' => 'M7 3h7l5 5v13H7zM14 3v5h5M9 15l2 2 4-4', 'route' => 'workspaces.sales-orders.index', 'active' => 'workspaces.sales-orders.*'],
        ['label' => 'Stock Transfers', 'icon' => 'M7 4L3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7', 'route' => 'workspaces.stock-transfers.index', 'active' => 'workspaces.stock-transfers.*'],
        ['label' => 'Stock Adjustments', 'icon' => 'M4 7h9M17 7h3M4 12h3M11 12h9M4 17h11M19 17h1M13 5v4M7 10v4M15 15v4', 'route' => 'workspaces.stock-adjustments.index', 'active' => 'workspaces.stock-adjustments.*'],
        ['label' => 'Reports', 'icon' => 'M3 20h18M6 20v-6M11 20V6M16 20v-9M21 20v-3', 'route' => 'workspaces.reports.index', 'active' => 'workspaces.reports.*'],
        ['label' => 'Workspace Members', 'icon' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6', 'route' => 'workspaces.members.index', 'active' => 'workspaces.members.*', 'owner' => true],
        ['label' => 'Billing & Subscription', 'icon' => 'M3 6h18v12H3zM3 10h18M7 15h4', 'route' => 'workspaces.billing.index', 'active' => 'workspaces.billing.*', 'owner' => true],
        ['label' => 'Audit Logs', 'icon' => 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3zM9 12l2 2 4-4', 'route' => 'workspaces.audit-logs.index', 'active' => 'workspaces.audit-logs.*', 'owner' => true],
    ];
    $isWorkspaceOwner = auth()->user()?->isTenantOwner($tenant) ?? false;
    $workspaceNavigation = array_values(array_filter(
        $workspaceNavigation,
        fn (array $item): bool => $isWorkspaceOwner || ! ($item['owner'] ?? false),
    ));
@endphp
<div
    data-sidebar-overlay
    aria-hidden="true"
    class="pointer-events-none fixed inset-0 z-40 bg-slate-950/60 opacity-0 transition-opacity duration-300 md:hidden"
></div>
<aside
    id="workspace-sidebar"
    data-sidebar
    data-open="false"
    aria-label="Workspace navigation"
    class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] shrink-0 -translate-x-full flex-col bg-slate-900 text-white shadow-xl transition-transform duration-300 ease-in-out md:static md:z-auto md:max-w-none md:translate-x-0 md:shadow-none"
>
    <div data-sidebar-header class="border-b border-slate-800 px-6 py-6">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0" data-sidebar-brand-full>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-2xl font-bold tracking-tight"
                    >StockPilot</a>
                <p class="mt-1 text-xs text-slate-400">Inventory Management</p>
            </div>
            <a
                href="{{ route('workspaces.show', $tenant->slug) }}"
                data-sidebar-brand-short
                title="StockPilot"
                aria-label="StockPilot"
                class="text-xl font-bold tracking-tight"
            >SP</a>
            <button
                type="button"
                data-sidebar-collapse
                aria-label="Collapse sidebar"
                aria-expanded="true"
                aria-controls="workspace-sidebar"
                class="hidden shrink-0 rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-white md:inline-flex"
            >
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6" />
                </svg>
            </button>

            <button
                type="button"
                data-sidebar-close
                aria-label="Close navigation menu"
                class="-mr-2 rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-white md:hidden"
            >
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
        <p class="mt-5 truncate text-sm font-semibold text-white" data-sidebar-meta>{{ $tenant->name }}</p>
        <a
            href="{{ route('workspaces.index') }}"
            data-sidebar-meta
            class="mt-1 inline-block text-xs text-slate-400 hover:text-white"
        >Switch workspace</a>
    </div>
    <nav class="flex-1 space-y-1 overflow-y-auto p-4">
        @foreach ($workspaceNavigation as $item)
            <a
                href="{{ route($item['route'], $tenant->slug) }}"
                title="{{ $item['label'] }}"
                aria-label="{{ $item['label'] }}"
                class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm font-medium transition {{ request()->routeIs($item['active']) ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
            >
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" /></svg>
                <span data-sidebar-label>{{ $item['label'] }}</span>
            </a>
        @endforeach
        @if (auth()->user()?->is_platform_admin)
            <a
                href="{{ route('platform.plans.index') }}"
                title="Platform Plans"
                aria-label="Platform Plans"
                class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm font-medium text-slate-300 hover:bg-slate-800 hover:text-white"
            >
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2 2-6z" /></svg>
                <span data-sidebar-label>Platform Plans</span>
            </a>
        @endif
    </nav>
    <div class="border-t border-slate-800 p-4">
        <p class="truncate px-4 text-xs text-slate-400" data-sidebar-meta>{{ auth()->user()?->name }}</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">
            @csrf
            <button
                data-sidebar-signout
                title="Sign out"
                aria-label="Sign out"
                class="flex w-full items-center gap-3 rounded-lg px-4 py-2 text-left text-sm text-slate-300 hover:bg-slate-800"
            >
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" /></svg>
                ><span data-sidebar-label>Sign out</span>
            </button>
        </form>
    </div>
</aside>
<div class="min-w-0 flex-1">
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 md:hidden">
        <button
            type="button"
            data-sidebar-toggle
            aria-label="Open navigation menu"
            aria-expanded="false"
            aria-controls="workspace-sidebar"
            class="-ml-1 rounded-lg p-2 text-slate-700 hover:bg-slate-100"
        >
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
            </svg>
        </button>
        <div class="min-w-0 flex-1">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="block truncate font-bold text-slate-900"
                >StockPilot</a>
            <span class="block truncate text-xs text-slate-500">{{ $tenant->name }}</span>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="shrink-0">
            @csrf
            <button class="rounded-lg px-2 py-2 text-xs font-medium text-slate-500 hover:bg-slate-100">Sign out</button>
        </form>
    </header>
    <div class="min-w-0">
        @yield('content')
    </div>
</div>
