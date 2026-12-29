@extends('layouts.platform')

@section('title', 'Subscription plans')

@section('content')
    <div class="mx-auto px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Subscription plans</h1>
                <p class="mt-1 text-sm text-slate-500">Manage StockPilot SaaS pricing and tenant limits.</p>
            </div>
            <a
                href="{{ route('platform.plans.create') }}"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
            >Create plan</a>
        </header>
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[800px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Plan</th>
                            <th class="px-5 py-3">Monthly</th>
                            <th class="px-5 py-3">Yearly</th>
                            <th class="px-5 py-3">Limits</th>
                            <th class="px-5 py-3">Subscriptions</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($plans as $plan)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $plans->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-semibold">{{ $plan->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $plan->slug }}</p>
                                </td>
                                <td class="px-5 py-4 tabular-nums">
                                    {{ $plan->currency }} {{ number_format($plan->monthly_price) }}
                                </td>
                                <td class="px-5 py-4 tabular-nums">
                                    {{ $plan->yearly_price === null ? '—' : $plan->currency.' '.number_format($plan->yearly_price) }}
                                </td>
                                <td class="px-5 py-4 text-xs text-slate-600">
                                    {{ $plan->max_users ?? '∞' }} users · {{ $plan->max_products ?? '∞' }} products · {{ $plan->max_warehouses ?? '∞' }} warehouses
                                </td>
                                <td class="px-5 py-4">{{ $plan->subscriptions_count }}</td>
                                <td class="px-5 py-4">{{ $plan->is_active ? 'Active' : 'Inactive' }}</td>
                                <td class="px-5 py-4">
                                    <div class="flex gap-2">
                                        <a
                                            href="{{ route('platform.plans.edit', $plan) }}"
                                            class="text-sm font-medium text-blue-700"
                                        >Edit</a>
                                        <form
                                            method="POST"
                                            action="{{ route('platform.plans.destroy', $plan) }}"
                                            onsubmit="return confirm('Delete this plan?');"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-sm text-red-600">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-slate-500">
                                    No subscription plans created.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">@include('components.table-pagination', ['paginator' => $plans])</div>
        </div>
    </div>
@endsection
