<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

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
            ->chunkById(100, function ($expiredPayments): void {
                foreach ($expiredPayments as $payment) {
                    DB::transaction(function () use ($payment): void {
                        $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();

                        if (! $lockedPayment || $lockedPayment->status !== 'pending' || $lockedPayment->expired_at?->isFuture()) {
                            return;
                        }

                        $lockedPayment->update(['status' => 'expired']);

                        Subscription::query()
                            ->where('tenant_id', $lockedPayment->tenant_id)
                            ->whereKey($lockedPayment->subscription_id)
                            ->where('status', 'pending')
                            ->update(['status' => 'expired']);
                    });
                }
            });

        Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->update(['status' => 'expired', 'cancel_at_period_end' => false]);

        return self::SUCCESS;
    }
}
