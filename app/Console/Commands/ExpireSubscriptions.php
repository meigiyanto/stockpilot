<?php

namespace App\\Console\\Commands;

use App\\Models\\AuditLog;
use App\\Models\\Payment;
use App\\Models\\Subscription;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Expire ended subscriptions and abandoned pending payments';

    public function handle(): int
    {
        Payment::query()
            ->where('status', 'pending')
            ->whereNotNull('expired_at')
            ->where('expired_at', '<=', now())
            ->chunkById(100, function ($payments): void {
                foreach ($payments as $payment) {
                    DB::transaction(function () use ($payment): void {
                        $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

                        if (! $lockedPayment || $lockedPayment->status !== 'pending' || $lockedPayment->expired_at?->isFuture()) {
                            return;
                        }

                        $lockedPayment->update(['status' => 'expired']);

                        $subscription = Subscription::query()
                            ->where('tenant_id', $lockedPayment->tenant_id)
                            ->whereKey($lockedPayment->subscription_id)
                            ->lockForUpdate()
                            ->first();

                        if ($subscription?->status === 'pending') {
                            $subscription->update(['status' => 'expired']);
                            AuditLog::query()->create([
                                'tenant_id' => $lockedPayment->tenant_id,
                                'event' => 'billing.subscription.expired',
                                'subject_type' => Subscription::class,
                                'subject_id' => (string) $subscription->id,
                                'properties' => ['order_id' => $lockedPayment->order_id, 'source' => 'scheduler'],
                            ]);
                        }

                        AuditLog::query()->create([
                            'tenant_id' => $lockedPayment->tenant_id,
                            'event' => 'billing.payment.expired',
                            'subject_type' => Payment::class,
                            'subject_id' => (string) $lockedPayment->id,
                            'properties' => ['order_id' => $lockedPayment->order_id, 'amount' => $lockedPayment->amount, 'currency' => $lockedPayment->currency, 'source' => 'scheduler'],
                        ]);
                    });
                }
            });

        Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->chunkById(100, function ($subscriptions): void {
                foreach ($subscriptions as $subscription) {
                    DB::transaction(function () use ($subscription): void {
                        $lockedSubscription = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

                        if (! $lockedSubscription || $lockedSubscription->status !== 'active' || ! $lockedSubscription->ends_at || $lockedSubscription->ends_at->isFuture()) {
                            return;
                        }

                        $lockedSubscription->update([
                            'status' => 'expired',
                            'cancel_at_period_end' => false,
                        ]);

                        AuditLog::query()->create([
                            'tenant_id' => $lockedSubscription->tenant_id,
                            'event' => 'billing.subscription.expired',
                            'subject_type' => Subscription::class,
                            'subject_id' => (string) $lockedSubscription->id,
                            'properties' => ['source' => 'scheduler'],
                        ]);
                    });
                }
            });

        return self::SUCCESS;
    }
}
