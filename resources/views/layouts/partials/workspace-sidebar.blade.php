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
<aside class="hidden w-64 shrink-0 flex-col bg-slate-900 text-white md:flex">
    <div class="border-b border-slate-800 px-6 py-6">
        <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-2xl font-bold tracking-tight">StockPilot</a>
        <p class="mt-1 text-xs text-slate-400">Inventory Management</p>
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
    <div class="border-b border-slate-200 bg-white px-4 py-3 md:hidden">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="font-bold text-slate-900">StockPilot</a>
            <span class="max-w-[60%] truncate text-xs text-slate-500">{{ $tenant->name }}</span>
        </div>
        <nav class="mt-3 flex gap-2 overflow-x-auto pb-1">
            @foreach ($workspaceNavigation as $item)
                <a href="{{ route($item['route'], $tenant->slug) }}" class="shrink-0 rounded-lg px-3 py-2 text-xs font-medium {{ request()->routeIs($item['active']) ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $item['label'] }}</a>
            @endforeach
        </nav>
        <div class="mt-2 flex items-center justify-between">
            <a href="{{ route('workspaces.index') }}" class="text-xs text-blue-600">Switch workspace</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-xs text-slate-500">Sign out</button></form>
        </div>
    </div>
    <div class="min-w-0">
        @yield('content')
    </div>
</div>