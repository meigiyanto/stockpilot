<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\MidtransService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class BillingController extends Controller
{
    public function index(Tenant $tenant): View
    {
        $subscription = $tenant->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('starts_at')
            ->first();

        $pendingSubscription = $tenant->subscriptions()
            ->with('plan')
            ->where('status', 'pending')
            ->latest()
            ->first();

        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('monthly_price')->get();
        $payments = $tenant->payments()->latest()->limit(20)->get();

        return view('workspaces.billing.index', compact('tenant', 'subscription', 'pendingSubscription', 'plans', 'payments'));
    }

    public function subscribe(Request $request, Tenant $tenant, MidtransService $midtrans): RedirectResponse
    {
        $data = $request->validate([
            'subscription_plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);

        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($data['subscription_plan_id']);
        $amount = $data['billing_cycle'] === 'yearly' ? $plan->yearly_price : $plan->monthly_price;

        if ($amount === null) {
            return back()->withErrors(['billing_cycle' => 'Yearly billing is not available for this plan.']);
        }

        if ($amount === 0) {
            DB::transaction(function () use ($tenant, $plan, $data): void {
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $tenant->subscriptions()->where('status', 'active')->lockForUpdate()->get()->each(function (Subscription $current): void {
                    $current->update(['status' => 'cancelled', 'cancelled_at' => now(), 'ends_at' => now()]);
                });

                $tenant->subscriptions()->create([
                    'subscription_plan_id' => $plan->id,
                    'status' => 'active',
                    'billing_cycle' => $data['billing_cycle'],
                    'starts_at' => now(),
                ]);
            });

            return redirect()->route('workspaces.billing.index', $tenant->slug)
                ->with('status', 'Your free subscription is now active.');
        }

        [$subscription, $payment] = DB::transaction(function () use ($tenant, $plan, $data, $amount): array {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            $tenant->subscriptions()->where('status', 'pending')->lockForUpdate()->get()->each(function (Subscription $pending): void {
                $pending->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                $pending->payments()->where('status', 'pending')->update(['status' => 'cancelled']);
            });

            $subscription = $tenant->subscriptions()->create([
                'subscription_plan_id' => $plan->id,
                'status' => 'pending',
                'billing_cycle' => $data['billing_cycle'],
                'provider' => 'midtrans',
            ]);

            $payment = $tenant->payments()->create([
                'subscription_id' => $subscription->id,
                'order_id' => 'SP-'.$tenant->id.'-'.Str::upper((string) Str::ulid()),
                'provider' => 'midtrans',
                'amount' => $amount,
                'currency' => $plan->currency,
                'status' => 'pending',
            ]);

            return [$subscription, $payment];
        });

        try {
            $checkout = $midtrans->createSnapTransaction($payment, $tenant, $request->user(), $plan);
            $payment->update($checkout);
        } catch (Throwable $exception) {
            report($exception);
            $payment->update(['status' => 'failed', 'failure_reason' => 'Checkout initialization failed.']);
            $subscription->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return back()->withErrors(['payment' => 'The payment checkout could not be initialized. Please try again later.']);
        }

        return redirect()->away($payment->checkout_url);
    }

    public function cancel(Tenant $tenant): RedirectResponse
    {
        DB::transaction(function () use ($tenant): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $subscription = $tenant->subscriptions()
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->lockForUpdate()
                ->latest('starts_at')
                ->firstOrFail();

            if ($subscription->ends_at === null) {
                $subscription->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'ends_at' => now(),
                    'cancel_at_period_end' => false,
                ]);
            } else {
                $subscription->update(['cancel_at_period_end' => true]);
            }
        });

        return redirect()->route('workspaces.billing.index', $tenant->slug)
            ->with('status', 'Subscription cancellation has been scheduled.');
    }

    public function cancelPending(Tenant $tenant): RedirectResponse
    {
        DB::transaction(function () use ($tenant): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $pending = $tenant->subscriptions()->where('status', 'pending')->lockForUpdate()->get();

            foreach ($pending as $subscription) {
                $subscription->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                $subscription->payments()->where('status', 'pending')->update(['status' => 'cancelled']);
            }
        });

        return redirect()->route('workspaces.billing.index', $tenant->slug)
            ->with('status', 'Pending checkout cancelled.');
    }
}
