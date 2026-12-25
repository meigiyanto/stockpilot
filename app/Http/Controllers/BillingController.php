<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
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

        $upcomingSubscription = $tenant->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        $pendingSubscription = $tenant->subscriptions()
            ->with('plan')
            ->where('status', 'pending')
            ->latest()
            ->first();

        $plans = SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('monthly_price')->get();
        $payments = $tenant->payments()->latest()->limit(20)->get();

        return view('workspaces.billing.index', compact('tenant', 'subscription', 'upcomingSubscription', 'pendingSubscription', 'plans', 'payments'));
    }

    public function subscribe(Request $request, Tenant $tenant, MidtransService $midtrans): RedirectResponse
    {
        $data = $request->validate([
            'subscription_plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);

        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($data['subscription_plan_id']);
        $amount = $data['billing_cycle'] === 'yearly' ? $plan->yearly_price : $plan->monthly_price;

        if ($tenant->subscriptions()->where('status', 'pending')->exists()) {
            return back()->withErrors(['subscription' => 'A payment is already awaiting completion. Complete or wait for it to expire before choosing another plan.']);
        }

        if ($amount === null) {
            return back()->withErrors(['billing_cycle' => 'Yearly billing is not available for this plan.']);
        }

        if ($amount === 0) {
            DB::transaction(function () use ($tenant, $plan, $data): void {
                $lockedPlan = SubscriptionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedPlan->is_active && ($data['billing_cycle'] === 'yearly' ? $lockedPlan->yearly_price : $lockedPlan->monthly_price) === 0, 409, 'The selected plan is no longer available at this price.');
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                abort_if($tenant->subscriptions()->where('status', 'pending')->lockForUpdate()->exists(), 409, 'A payment is already awaiting completion.');
                $activeSubscriptions = $tenant->subscriptions()
                    ->with('plan')
                    ->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->lockForUpdate()
                    ->get();

                abort_if(
                    $activeSubscriptions->contains(fn (Subscription $current): bool => $current->plan?->slug !== 'free'),
                    409,
                    'A prepaid paid subscription period is still active or scheduled. Wait until all paid periods end before switching to Free.',
                );

                abort_if(
                    $activeSubscriptions->contains(fn (Subscription $current): bool => $current->plan?->slug === 'free'),
                    409,
                    'The Free plan is already active.',
                );

                $tenant->subscriptions()->create([
                    'subscription_plan_id' => $lockedPlan->id,
                    'status' => 'active',
                    'billing_cycle' => $data['billing_cycle'],
                    'starts_at' => now(),
                ]);
            });

            return redirect()->route('workspaces.billing.index', $tenant->slug)
                ->with('status', 'Your free subscription is now active.');
        }

        [$subscription, $payment] = DB::transaction(function () use ($tenant, $plan, $data, $amount): array {
            $lockedPlan = SubscriptionPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $lockedAmount = $data['billing_cycle'] === 'yearly' ? $lockedPlan->yearly_price : $lockedPlan->monthly_price;
            abort_unless($lockedPlan->is_active && $lockedAmount === $amount, 409, 'The selected plan is no longer available at this price.');
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            abort_if($tenant->subscriptions()->where('status', 'pending')->lockForUpdate()->exists(), 409, 'A payment is already awaiting completion. Complete or wait for it to expire before choosing another plan.');

            $subscription = $tenant->subscriptions()->create([
                'subscription_plan_id' => $lockedPlan->id,
                'status' => 'pending',
                'billing_cycle' => $data['billing_cycle'],
                'provider' => 'midtrans',
            ]);

            $payment = $tenant->payments()->create([
                'subscription_id' => $subscription->id,
                'order_id' => 'SP-'.$tenant->id.'-'.Str::upper((string) Str::ulid()),
                'provider' => 'midtrans',
                'amount' => $amount,
                'currency' => $lockedPlan->currency,
                'status' => 'pending',
                'expired_at' => now()->addDay(),
            ]);

            return [$subscription, $payment];
        });

        try {
            $checkout = $midtrans->createSnapTransaction($payment, $tenant, $request->user(), $plan);
            $payment->update($checkout);
        } catch (Throwable $exception) {
            report($exception);

            $paymentWasConfirmed = DB::transaction(function () use ($tenant, $payment, $subscription): bool {
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = $payment->newQuery()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->status !== 'pending') {
                    return $lockedPayment->status === 'paid';
                }

                $lockedPayment->update([
                    'status' => 'failed',
                    'failure_reason' => 'Checkout initialization failed.',
                ]);

                $lockedSubscription = Subscription::query()
                    ->where('tenant_id', $tenant->id)
                    ->whereKey($subscription->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSubscription->status === 'pending') {
                    $lockedSubscription->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                }

                AuditLog::query()->create([
                    'tenant_id' => $tenant->id,
                    'event' => 'billing.payment.checkout_failed',
                    'subject_type' => Payment::class,
                    'subject_id' => (string) $lockedPayment->id,
                    'properties' => ['order_id' => $lockedPayment->order_id, 'reason' => 'Checkout initialization failed.'],
                ]);

                return false;
            });

            if ($paymentWasConfirmed) {
                return redirect()->route('workspaces.billing.index', $tenant->slug)
                    ->with('status', 'Payment confirmation was received. Review the subscription status below.');
            }

            return back()->withErrors(['payment' => 'The payment checkout could not be initialized. Please try again later.']);
        }

        return redirect()->away($payment->checkout_url);
    }

    public function cancel(Tenant $tenant): RedirectResponse
    {
        $cancellationResult = DB::transaction(function () use ($tenant): string {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_if($tenant->subscriptions()->where('status', 'pending')->exists(), 409, 'A payment is awaiting completion. Complete it or wait for it to expire before cancelling the subscription.');
            $subscriptions = $tenant->subscriptions()
                ->where('status', 'active')
                ->orderBy('starts_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $now = now();
            $currentSubscription = $subscriptions->filter(fn (Subscription $subscription): bool =>
                (! $subscription->starts_at || $subscription->starts_at->lessThanOrEqualTo($now))
                && (! $subscription->ends_at || $subscription->ends_at->greaterThan($now))
            )->sortByDesc('starts_at')->first();
            $futureSubscriptions = $subscriptions->filter(fn (Subscription $subscription): bool =>
                $subscription->starts_at && $subscription->starts_at->greaterThan($now)
            );

            foreach ($futureSubscriptions as $futureSubscription) {
                $futureSubscription->update([
                    'status' => 'cancelled',
                    'cancelled_at' => $now,
                    'ends_at' => $now,
                    'cancel_at_period_end' => false,
                ]);
            }

            if (! $currentSubscription) {
                abort_if($futureSubscriptions->isEmpty(), 404);
                return 'upcoming_cancelled';
            }

            if ($currentSubscription->ends_at === null) {
                $currentSubscription->update([
                    'status' => 'cancelled',
                    'cancelled_at' => $now,
                    'ends_at' => $now,
                    'cancel_at_period_end' => false,
                ]);

                return $futureSubscriptions->isNotEmpty() ? 'immediate_with_future_cancelled' : 'immediate';
            }

            $currentSubscription->update(['cancel_at_period_end' => true]);

            return $futureSubscriptions->isNotEmpty() ? 'scheduled_with_future_cancelled' : 'scheduled';
        });

        return redirect()->route('workspaces.billing.index', $tenant->slug)
            ->with('status', match ($cancellationResult) {
                'upcoming_cancelled' => 'The upcoming subscription period has been cancelled.',
                'immediate' => 'The Free subscription has been cancelled.',
                'immediate_with_future_cancelled' => 'The Free subscription and its upcoming renewal have been cancelled.',
                'scheduled_with_future_cancelled' => 'Cancellation is scheduled for the end of the current period, and the upcoming renewal has been cancelled.',
                default => 'Subscription cancellation has been scheduled for the end of the billing period.',
            });
    }

}
