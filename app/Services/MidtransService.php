<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\DecimalMath;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MidtransService
{
    public function createSnapTransaction(Payment $payment, Tenant $tenant, User $user, SubscriptionPlan $plan): array
    {
        if ($payment->currency !== 'IDR' || $plan->currency !== 'IDR') {
            throw new RuntimeException('Midtrans checkout currently supports IDR only.');
        }

        $serverKey = trim((string) config('services.midtrans.server_key'));

        if ($serverKey === '') {
            throw new RuntimeException('Midtrans server key is not configured.');
        }

        $baseUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(20)
            ->post($baseUrl.'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $payment->order_id,
                    'gross_amount' => $payment->amount,
                ],
                'customer_details' => [
                    'first_name' => $user->name,
                    'email' => $user->email,
                ],
                'item_details' => [[
                    'id' => 'subscription-'.$plan->id,
                    'price' => $payment->amount,
                    'quantity' => 1,
                    'name' => Str::limit('StockPilot '.$plan->name.' subscription', 50, ''),
                ]],
                'callbacks' => [
                    'finish' => route('workspaces.billing.index', $tenant->slug),
                ],
                'expiry' => [
                    'start_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                    'unit' => 'hour',
                    'duration' => 24,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans could not create the payment checkout session.');
        }

        $data = $response->json();

        if (! is_array($data) || ! is_string($data['token'] ?? null) || ! is_string($data['redirect_url'] ?? null) || trim($data['token']) === '' || trim($data['redirect_url']) === '') {
            throw new RuntimeException('Midtrans returned an incomplete checkout response.');
        }

        $checkoutUrl = parse_url($data['redirect_url']);
        $expectedHost = config('services.midtrans.is_production')
            ? 'app.midtrans.com'
            : 'app.sandbox.midtrans.com';

        if (($checkoutUrl['scheme'] ?? null) !== 'https' || ($checkoutUrl['host'] ?? null) !== $expectedHost || isset($checkoutUrl['port']) || isset($checkoutUrl['user'])) {
            throw new RuntimeException('Midtrans returned an unexpected checkout URL.');
        }

        return [
            'snap_token' => $data['token'],
            'checkout_url' => $data['redirect_url'],
        ];
    }

    public function handleNotification(array $notification): Payment
    {
        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status'] as $key) {
            if (! isset($notification[$key]) || ! is_scalar($notification[$key])) {
                throw new HttpException(422, 'Invalid payment notification.');
            }
        }

        $signatureKey = trim((string) config('services.midtrans.signature_key'));
        $expectedSignature = hash(
            'sha512',
            (string) $notification['order_id'].
            (string) $notification['status_code'].
            (string) $notification['gross_amount'].
            $signatureKey,
        );

        if ($signatureKey === '' || ! hash_equals($expectedSignature, (string) $notification['signature_key'])) {
            throw new HttpException(403, 'Invalid payment notification signature.');
        }

        $transactionStatus = strtolower(trim((string) $notification['transaction_status']));
        $supportedStatuses = ['authorize', 'settlement', 'capture', 'pending', 'expire', 'cancel', 'deny', 'failure', 'refund', 'partial_refund', 'chargeback', 'partial_chargeback'];

        if (! in_array($transactionStatus, $supportedStatuses, true)) {
            throw new HttpException(422, 'Unsupported payment notification status.');
        }

        if ($transactionStatus === 'settlement' && (string) $notification['status_code'] !== '200') {
            throw new HttpException(422, 'Successful payment notifications must have status code 200.');
        }

        if (isset($notification['currency']) && strtoupper((string) $notification['currency']) !== 'IDR') {
            throw new HttpException(422, 'Unsupported payment currency.');
        }

        return DB::transaction(function () use ($notification, $transactionStatus): Payment {
            $paymentReference = Payment::query()
                ->where('order_id', (string) $notification['order_id'])
                ->firstOrFail();
            $tenant = Tenant::query()->whereKey($paymentReference->tenant_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($paymentReference->id)->lockForUpdate()->firstOrFail();

            $notifiedAmount = $this->normalizeIdrAmount($notification['gross_amount']);
            $expectedAmount = $this->normalizeIdrAmount((string) $payment->amount);

            if ($notifiedAmount === null || $expectedAmount === null || $notifiedAmount !== $expectedAmount) {
                throw new HttpException(422, 'Payment amount does not match the invoice.');
            }

            if (isset($notification['refund_amount'])) {
                $refundAmount = $this->normalizeIdrAmount($notification['refund_amount']);

                if ($refundAmount === null
                    || DecimalMath::toScaledUnits($refundAmount, 2, 9999999999999) > DecimalMath::toScaledUnits($expectedAmount, 2, 9999999999999)) {
                    throw new HttpException(422, 'Refund amount exceeds the original invoice amount.');
                }
            }

            if (in_array($payment->status, ['refunded', 'chargeback'], true)) {
                return $payment;
            }

            $allowedTransitions = match ($payment->status) {
                'refund_pending' => ['refund', 'partial_chargeback', 'chargeback'],
                'partial_refund_pending' => ['partial_refund', 'refund', 'partial_chargeback', 'chargeback'],
                'partially_refunded' => ['partial_refund', 'refund', 'partial_chargeback', 'chargeback'],
                'partially_disputed' => ['partial_chargeback', 'chargeback', 'refund', 'partial_refund'],
                default => null,
            };

            if ($allowedTransitions !== null && ! in_array($transactionStatus, $allowedTransitions, true)) {
                return $payment;
            }

            if (in_array($payment->status, ['paid', 'partially_refunded'], true)
                && ! in_array($transactionStatus, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true)) {
                return $payment;
            }

            $previousStatus = $payment->status;
            $fraudStatus = strtolower(trim((string) ($notification['fraud_status'] ?? '')));
            $status = match ($transactionStatus) {
                'settlement' => in_array($fraudStatus, ['', 'accept'], true) ? 'paid' : 'failed',
                'capture' => (string) $notification['status_code'] === '200' && in_array($fraudStatus, ['', 'accept'], true) ? 'paid' : ($fraudStatus === 'challenge' ? 'pending' : 'failed'),
                'authorize', 'pending' => 'pending',
                'expire' => 'expired',
                'cancel' => 'cancelled',
                'deny', 'failure' => 'failed',
                'refund' => filled($notification['bank_confirmed_at'] ?? null) ? 'refunded' : 'refund_pending',
                'partial_refund' => filled($notification['bank_confirmed_at'] ?? null) ? 'partially_refunded' : 'partial_refund_pending',
                'chargeback' => 'chargeback',
                'partial_chargeback' => 'partially_disputed',
            };

            $payment->update([
                'provider_reference' => isset($notification['transaction_id']) ? (string) $notification['transaction_id'] : $payment->provider_reference,
                'payment_type' => isset($notification['payment_type']) ? (string) $notification['payment_type'] : $payment->payment_type,
                'status' => $status,
                'paid_at' => $status === 'paid' ? ($payment->paid_at ?? now()) : $payment->paid_at,
                'expired_at' => $status === 'expired' ? ($payment->expired_at ?? now()) : $payment->expired_at,
                'failure_reason' => in_array($status, ['failed', 'cancelled', 'expired', 'chargeback'], true) ? (string) ($notification['status_message'] ?? $transactionStatus) : null,
                'provider_payload' => Arr::only($notification, [
                    'transaction_status', 'transaction_id', 'payment_type', 'status_code',
                    'fraud_status', 'settlement_time', 'transaction_time', 'currency', 'refund_amount', 'bank_confirmed_at',
                ]),
            ]);

            $subscription = Subscription::query()
                ->where('tenant_id', $payment->tenant_id)
                ->whereKey($payment->subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($status === 'paid' && in_array($subscription->status, ['pending', 'expired'], true)) {
                $current = $tenant->subscriptions()
                    ->with('plan')
                    ->where('status', 'active')
                    ->where('id', '<>', $subscription->id)
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->orderBy('starts_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $hasNewerDifferentPaidPlan = $subscription->status === 'expired'
                    && $current->contains(fn (Subscription $activeSubscription): bool =>
                        $activeSubscription->plan?->slug !== 'free'
                        && (int) $activeSubscription->subscription_plan_id !== (int) $subscription->subscription_plan_id
                    );

                if (! $hasNewerDifferentPaidPlan) {
                    $startsAt = now();

                    foreach ($current as $activeSubscription) {
                        if ($activeSubscription->plan?->slug === 'free') {
                            $activeSubscription->update([
                                'status' => 'cancelled',
                                'cancelled_at' => now(),
                                'ends_at' => now(),
                                'cancel_at_period_end' => false,
                            ]);

                            continue;
                        }

                        if ($activeSubscription->ends_at && $activeSubscription->ends_at->greaterThan($startsAt)) {
                            $startsAt = $activeSubscription->ends_at->copy();
                        }
                    }

                    $subscription->update([
                        'status' => 'active',
                        'starts_at' => $startsAt,
                        'ends_at' => $subscription->billing_cycle === 'yearly'
                            ? $startsAt->copy()->addYearNoOverflow()
                            : $startsAt->copy()->addMonthNoOverflow(),
                        'cancelled_at' => null,
                        'cancel_at_period_end' => false,
                        'provider' => 'midtrans',
                    ]);
                }
            } elseif (in_array($status, ['failed', 'cancelled', 'expired'], true) && $subscription->status === 'pending') {
                $subscription->update(['status' => $status === 'expired' ? 'expired' : 'cancelled']);
            } elseif (in_array($status, ['refunded', 'chargeback'], true) && in_array($subscription->status, ['active', 'pending'], true)) {
                $subscription->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'ends_at' => now(),
                    'cancel_at_period_end' => false,
                ]);
            }

            if ($previousStatus !== $status) {
                AuditLog::query()->create([
                    'tenant_id' => $payment->tenant_id,
                    'event' => 'billing.payment.'.$status,
                    'subject_type' => Payment::class,
                    'subject_id' => (string) $payment->id,
                    'properties' => [
                        'order_id' => $payment->order_id,
                        'amount' => $payment->amount,
                        'currency' => $payment->currency,
                        'transaction_status' => $transactionStatus,
                        'subscription_status' => $subscription->status,
                        'refund_amount' => $notification['refund_amount'] ?? null,
                    ],
                ]);
            }

            return $payment->refresh();
        });
    }

    private function normalizeIdrAmount(mixed $amount): ?string
    {
        $amount = (string) $amount;

        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $fraction = str_pad($fraction, 2, '0');

        return $whole.'.'.$fraction;
    }
}
