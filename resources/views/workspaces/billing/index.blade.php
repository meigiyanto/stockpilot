@extends('layouts.app')

@section('title', 'Billing')

@section('content')
    <div class="mx-auto max-w-6xl px-5 py-10">
        <header class="mb-8">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                >← Back to workspace</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Billing and subscription</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Manage plan, limits, and payments</p>
        </header>
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <section class="mb-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-slate-900">Current subscription</h2>
            @if ($subscription)
                <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-xl font-bold">{{ $subscription->plan->name }}</p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ ucfirst($subscription->billing_cycle) }} · Active since {{ $subscription->starts_at?->timezone(config('app.business_timezone'))->format('d M Y') ?: '—' }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $subscription->ends_at ? 'Current period ends '.$subscription->ends_at->timezone(config('app.business_timezone'))->format('d M Y') : 'No scheduled expiration' }}
                        </p>
                    </div>
                </div>
                <div class="mt-5 grid gap-3 text-sm sm:grid-cols-3">
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-slate-500">Users</p>
                        <p class="mt-1 font-semibold">
                            {{ $tenant->users()->count() }} / {{ $subscription->plan->max_users ?? 'Unlimited' }}
                        </p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-slate-500">Products</p>
                        <p class="mt-1 font-semibold">
                            {{ $tenant->products()->count() }} / {{ $subscription->plan->max_products ?? 'Unlimited' }}
                        </p>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-slate-500">Warehouses</p>
                        <p class="mt-1 font-semibold">
                            {{ $tenant->branches()->withCount('warehouses')->get()->sum('warehouses_count') }} / {{ $subscription->plan->max_warehouses ?? 'Unlimited' }}
                        </p>
                    </div>
                </div>
            @else
                <p class="mt-3 text-sm text-amber-700">
                    No active subscription. Choose a plan below to restore workspace limits and access.
                </p>
            @endif
        </section>
        @if ($upcomingSubscription)
            <section class="mb-8 rounded-xl border border-blue-200 bg-blue-50 p-5">
                <h2 class="font-semibold text-blue-900">Upcoming subscription period</h2>
                <p class="mt-1 text-sm text-blue-800">
                    {{ $upcomingSubscription->plan->name }} · {{ ucfirst($upcomingSubscription->billing_cycle) }}
                </p>
                <p class="mt-1 text-sm text-blue-800">
                    Starts {{ $upcomingSubscription->starts_at->timezone(config('app.business_timezone'))->format('d M Y') }}.
                    This period was purchased in advance and will become effective automatically.
                </p>
            </section>
        @endif
        @if ($pendingSubscription)
            @php($pendingPayment = $pendingSubscription->payments()->latest()->first())
            <section class="mb-8 rounded-xl border border-amber-200 bg-amber-50 p-5">
                <h2 class="font-semibold text-amber-900">Payment awaiting completion</h2>
                <p class="mt-1 text-sm text-amber-800">
                    {{ $pendingSubscription->plan->name }} · {{ ucfirst($pendingSubscription->billing_cycle) }}
                </p>
                @if ($pendingPayment?->expired_at)
                    <p class="mt-2 text-xs text-amber-800">
                        Payment expires {{ $pendingPayment->expired_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}.
                    </p>
                @endif
                @if ($pendingPayment?->checkout_url)
                    <a
                        href="{{ $pendingPayment->checkout_url }}"
                        class="mt-3 inline-flex rounded-lg bg-amber-700 px-4 py-2 text-sm font-semibold text-white"
                    >Continue payment</a>
                @else
                    <p class="mt-2 text-sm text-amber-800">
                        Checkout is being prepared or awaiting a payment gateway update. Refresh this page shortly.
                    </p>
                @endif
            </section>
        @endif
        <section class="mb-8">
            <h2 class="mb-1 text-lg font-semibold text-slate-900">Available plans</h2>
            <p class="mb-4 text-sm text-slate-500">
                Subscriptions are manually renewed and never auto-charge. Access continues through each prepaid period;
                simply do not purchase another period when you no longer need the workspace.
            </p>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @forelse ($plans as $plan)
                    <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-900">{{ $plan->name }}</h3>
                        <p class="mt-1 min-h-10 text-sm text-slate-500">{{ $plan->description }}</p>
                        <p class="mt-4 text-2xl font-bold text-slate-900">
                            {{ $plan->currency }} {{ number_format($plan->monthly_price) }}<span
                                class="text-sm font-normal text-slate-500"
                            >
                                / month</span>
                        </p>
                        @if ($plan->yearly_price !== null)
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $plan->currency }} {{ number_format($plan->yearly_price) }} / year
                            </p>
                        @endif
                        <ul class="mt-4 space-y-2 text-sm text-slate-600">
                            <li>Users: {{ $plan->max_users ?? 'Unlimited' }}</li>
                            <li>Products: {{ $plan->max_products ?? 'Unlimited' }}</li>
                            <li>Warehouses: {{ $plan->max_warehouses ?? 'Unlimited' }}</li>
                            @foreach ($plan->features ?? [] as $feature)
                                <li>• {{ $feature }}</li>
                            @endforeach
                        </ul>
                        @if (! $pendingSubscription)
                            @if ($plan->slug === 'free' && $hasPrepaidPaidPeriods)
                                <p class="mt-5 rounded-lg bg-slate-50 p-3 text-sm text-slate-500">
                                    Available after all paid subscription periods have ended.
                                </p>
                            @elseif ($plan->slug === 'free' && $subscription?->plan?->slug === 'free')
                                <p class="mt-5 rounded-lg bg-slate-50 p-3 text-sm text-slate-500">
                                    The Free plan is already active.
                                </p>
                            @else
                                <form
                                    method="POST"
                                    action="{{ route('workspaces.billing.subscribe', $tenant->slug) }}"
                                    class="mt-5 space-y-3"
                                >
                                    @csrf
                                    <input type="hidden" name="subscription_plan_id" value="{{ $plan->id }}" /><label
                                        class="block text-sm font-medium text-slate-700"
                                        >Billing cycle<select
                                            name="billing_cycle"
                                            class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                                        >
                                            <option value="monthly">Monthly</option>
                                            @if ($plan->yearly_price !== null)
                                                <option value="yearly">Yearly</option>
                                            @endif</select></label
                                    ><button
                                        class="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
                                    >
                                        {{ $plan->monthly_price === 0 ? 'Activate free plan' : 'Choose plan' }}
                                    </button>
                                </form>
                            @endif
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-slate-500">
                        No subscription plans are available. Contact the platform administrator.
                    </p>
                @endforelse
            </div>
        </section>
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 p-5">
                <h2 class="font-semibold text-slate-900">Payment history</h2>
            </div>
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-center">#</th>
                            <th class="px-5 py-3">Order ID</th>
                            <th class="px-5 py-3">Created</th>
                            <th class="px-5 py-3">Amount</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3">Provider</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($payments as $payment)
                            <tr>
                                <td class="px-5 py-4 text-center text-xs tabular-nums text-slate-500">
                                    {{ $loop->iteration + $payments->firstItem() - 1 }}
                                </td>
                                <td class="px-5 py-4 font-mono text-xs">{{ $payment->order_id }}</td>
                                <td class="px-5 py-4">
                                    {{ $payment->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i') }}
                                </td>
                                <td class="px-5 py-4">
                                    {{ $payment->currency }} {{ number_format($payment->amount) }}
                                </td>
                                <td class="px-5 py-4">{{ str($payment->status)->headline() }}</td>
                                <td class="px-5 py-4">{{ ucfirst($payment->provider) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">No payments yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">@include('components.table-pagination', ['paginator' => $payments])</div>
        </section>
    </div>
@endsection
