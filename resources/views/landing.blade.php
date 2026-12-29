@extends('layouts.app')

@section('title', 'StockPilot')

@section('content')
    <div class="min-h-screen bg-slate-100">
        <header class="mx-auto flex max-w-6xl items-center justify-between px-5 py-5">
            <div>
                <p class="text-2xl font-bold tracking-tight text-slate-900">StockPilot</p>
                <p class="text-xs text-slate-500">Inventory Management</p>
            </div>
            <nav class="flex items-center gap-3">
                <a href="{{ route('login') }}" class="text-sm font-medium text-blue-600">Sign in</a>
                <a
                    href="{{ route('register') }}"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white"
                >Create account</a>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-5 pb-16">
            <section class="py-10 text-center md:py-16">
                <h1 class="mx-auto max-w-3xl text-4xl font-bold tracking-tight text-slate-900 md:text-5xl">
                    Know exactly what is in stock, in every warehouse.
                </h1>
                <p class="mx-auto mt-5 max-w-2xl text-lg text-slate-600">
                    StockPilot keeps one trustworthy inventory ledger for your team: every receipt, sale, transfer, and
                    adjustment is recorded, so balances never drift from reality.
                </p>
                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('register') }}" class="rounded-lg bg-blue-600 px-6 py-3 font-medium text-white"
                        >Start a free workspace</a>
                    <a
                        href="{{ route('login') }}"
                        class="rounded-lg border border-slate-300 bg-white px-6 py-3 font-medium text-slate-700"
                    >Sign in</a>
                </div>
                <p class="mt-4 text-sm text-slate-500">Free plan included: up to 2 users, 25 products, 1 warehouse.</p>
            </section>

            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['Inventory ledger', 'Stock changes only through recorded movements with before/after balances. Negative stock is rejected, never silently posted.'],
                    ['Purchasing & sales', 'Purchase orders with partial receiving and sales orders with fulfilment, both posting straight to the ledger.'],
                    ['Transfers & adjustments', 'Move stock between warehouses and locations, and post physical-count adjustments with a full audit trail.'],
                    ['Multi-tenant workspaces', 'Each workspace owns its catalog, warehouses, orders, and reports, isolated from every other workspace.'],
                    ['Owner & member roles', 'Owners manage master data, members, and billing. Members run daily operations: orders, receiving, fulfilment, and counts.'],
                    ['Dashboard & reports', 'Inventory value, low-stock alerts against reorder levels, pending orders, and recent movements from live data.'],
                ] as $feature)
                    <article class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h2 class="font-semibold text-slate-900">{{ $feature[0] }}</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $feature[1] }}</p>
                    </article>
                @endforeach
            </section>

            <section class="mt-10 rounded-xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
                <h2 class="text-xl font-bold text-slate-900">Built for small trading teams</h2>
                <p class="mt-3 max-w-3xl leading-7 text-slate-600">
                    Branches, warehouses, and storage locations; suppliers and customers; categories, units, SKUs, and
                    reorder levels; subscription plans with workspace limits. If your stock still lives in a spreadsheet
                    that nobody trusts, StockPilot gives your team one ledger everyone can rely on.
                </p>
            </section>
        </main>

        <footer class="border-t border-slate-200 py-6 text-center text-sm text-slate-500">
            StockPilot — inventory management for small teams.
        </footer>
    </div>
@endsection
