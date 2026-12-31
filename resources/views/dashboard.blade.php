@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="min-h-screen">
        <div class="p-5 md:p-8">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-sm text-slate-500">Inventory Overview</p>
                    <h2 class="mt-1 text-2xl font-bold">Dashboard</h2>
                </div>
                <div class="flex items-center gap-3">
                    @if (isset($tenant))
                        <a href="{{ route('workspaces.index') }}" class="text-sm font-medium text-blue-600"
                            >Switch workspace</a>
                    @endif
                    @isset($tenant)
                        <div class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm">
                            Workspace: <strong>{{ $tenant->name }}</strong>
                        </div>
                    @endisset
                    @auth
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium">
                                Sign out
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="text-sm font-medium text-blue-600">Sign in</a>
                        <a
                            href="{{ route('register') }}"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white"
                        >Create account</a>
                    @endauth
                </div>
            </header>

            @if (isset($hasActiveSubscription) && ! $hasActiveSubscription && ($isTenantOwner ?? false))
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p>This workspace is in read-only mode because it has no effective active subscription.</p>
                    <a href="{{ route('workspaces.billing.index', $tenant->slug) }}" class="font-semibold underline"
                        >Review billing and activate a plan</a>
                </div>
            @endif

            @if (! empty($dashboard))
                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ([['Total Products', number_format($dashboard['totalProducts'])], ['Total Warehouses', number_format($dashboard['totalWarehouses'])], ['Low Stock Items', number_format($dashboard['lowStockCount'])], ['Inventory Value', 'Rp '.\App\Support\DecimalMath::formatLocalized((string) $dashboard['inventoryValue'], 2, '999999999999999')], ['Open Purchase Orders', number_format($dashboard['pendingPurchases'])], ['Orders Awaiting Fulfilment', number_format($dashboard['pendingSales'])]] as $stat)
                        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-slate-500">{{ $stat[0] }}</p>
                            <p class="mt-3 text-2xl font-bold text-slate-900">{{ $stat[1] }}</p>
                        </div>
                    @endforeach
                </section>
                <section class="mt-6 grid gap-6 xl:grid-cols-2">
                    <div class="responsive-list overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="border-b border-slate-100 p-5">
                            <h3 class="font-semibold">Recent Stock Movements</h3>
                        </div>
                        @forelse ($dashboard['recentMovements'] as $movement)
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 last:border-0">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $movement->product->name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $movement->warehouse->name }} · {{ $movement->location->code }} · {{ $movement->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                                    </p>
                                </div>
                                <span class="text-sm font-semibold {{ $movement->direction === 'in' ? 'text-green-700' : 'text-red-700' }}">{{ $movement->direction === 'in' ? '+' : '−' }}{{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $movement->quantity, (int) ($movement->product->unit?->decimal_places ?? 4), '999999999999') }}</span>
                            </div>
                        @empty
                            <p class="p-6 text-sm text-slate-500">No inventory movements yet.</p>
                        @endforelse
                    </div>
                    <div class="responsive-list overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <div class="border-b border-slate-100 p-5">
                            <h3 class="font-semibold">Low Stock Alerts</h3>
                            <p class="mt-1 text-xs text-slate-500">
                                Products at or below their configured reorder level.
                            </p>
                        </div>
                        @forelse ($dashboard['lowStockProducts'] as $product)
                            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 last:border-0">
                                <div>
                                    <p class="font-medium text-slate-900">{{ $product->name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $product->sku }} · Reorder at {{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $product->reorder_level, 4, '999999999999') }}
                                    </p>
                                </div>
                                <span class="text-sm font-semibold text-amber-700"
                                    >{{ \App\Support\DecimalMath::formatLocalizedTrimmed((string) $product->available_quantity, 4, '999999999999') }} on
                                    hand</span>
                            </div>
                        @empty
                            <p class="p-6 text-sm text-slate-500">
                                No products are currently below their reorder level.
                            </p>
                        @endforelse
                    </div>
                </section>
                <section class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ([['Active Suppliers', $dashboard['totalSuppliers']], ['Active Customers', $dashboard['totalCustomers']], ['Inventory Value', 'Rp '.\App\Support\DecimalMath::formatLocalized((string) $dashboard['inventoryValue'], 2, '999999999999999')]] as $stat)
                        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-slate-500">{{ $stat[0] }}</p>
                            <p class="mt-3 text-xl font-bold text-slate-900">{{ $stat[1] }}</p>
                        </div>
                    @endforeach
                    @if ($isTenantOwner ?? false)
                        <a
                            href="{{ route('workspaces.audit-logs.index', $tenant->slug) }}"
                            class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                            ><p class="text-sm text-slate-500">Workspace history</p>
                            <p class="mt-3 font-semibold text-blue-700">Open audit logs →</p></a>
                    @endif
                </section>
            @else
                <section class="rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
                    <h3 class="font-semibold text-slate-900">Workspace overview</h3>
                    <p class="mt-2 text-sm text-slate-500">
                        Dashboard metrics and inventory management are available to the workspace owner.
                    </p>
                </section>
            @endif
        </div>
    </div>
@endsection
