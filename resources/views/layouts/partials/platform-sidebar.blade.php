<div data-sidebar-overlay aria-hidden="true"
    class="pointer-events-none fixed inset-0 z-40 bg-slate-950/60 opacity-0 transition-opacity duration-300 md:hidden"></div>
<aside id="platform-sidebar" data-sidebar data-open="false" aria-label="Platform admin navigation"
    class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] shrink-0 -translate-x-full flex-col bg-slate-900 text-white shadow-xl transition-transform duration-300 ease-in-out md:static md:z-auto md:max-w-none md:translate-x-0 md:shadow-none">
    <div class="border-b border-slate-800 px-6 py-6">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('platform.plans.index') }}" class="text-2xl font-bold tracking-tight">StockPilot</a>
                <p class="mt-1 text-xs text-slate-400">Platform Admin</p>
            </div>
            <button type="button" data-sidebar-close aria-label="Close navigation menu"
                class="-mr-2 rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-white md:hidden">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
    </div>
    <nav class="flex-1 space-y-1 overflow-y-auto p-4">
        <a href="{{ route('platform.plans.index') }}"
            class="block rounded-lg px-4 py-3 text-sm font-medium transition {{ request()->routeIs('platform.plans.*') ? 'bg-blue-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">Subscription Plans</a>
        <a href="{{ route('workspaces.index') }}"
            class="block rounded-lg px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-slate-800 hover:text-white">Back to Dashboard</a>
    </nav>
    <div class="border-t border-slate-800 p-4">
        <p class="truncate px-4 text-sm font-semibold text-white">{{ auth()->user()?->name }}</p>
        <p class="truncate px-4 text-xs text-slate-400">{{ auth()->user()?->email }}</p>
        <form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<button class="w-full rounded-lg px-4 py-2 text-left text-sm text-slate-300 hover:bg-slate-800">Sign out</button></form>
    </div>
</aside>
<div class="min-w-0 flex-1">
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 md:hidden">
        <button type="button" data-sidebar-toggle aria-label="Open navigation menu" aria-expanded="false"
            aria-controls="platform-sidebar"
            class="-ml-1 rounded-lg p-2 text-slate-700 hover:bg-slate-100">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
            </svg>
        </button>
        <div class="min-w-0 flex-1">
            <a href="{{ route('platform.plans.index') }}" class="block truncate font-bold text-slate-900">StockPilot</a>
            <span class="block truncate text-xs text-slate-500">Platform Admin</span>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="shrink-0">@csrf<button class="rounded-lg px-2 py-2 text-xs font-medium text-slate-500 hover:bg-slate-100">Sign out</button></form>
    </header>
    <div class="min-w-0">
        @yield('content')
    </div>
</div>
