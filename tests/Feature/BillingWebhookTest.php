<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BillingWebhookTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const SIGNATURE_KEY = 'test-signature-key';

    private function pendingPayment(): array
    {
        config(['services.midtrans.signature_key' => self::SIGNATURE_KEY]);

        $tenant = Tenant::factory()->create();
        $plan = SubscriptionPlan::query()->create([
            'name' => 'Growth',
            'slug' => 'growth',
            'currency' => 'IDR',
            'monthly_price' => 99000,
            'yearly_price' => 990000,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $subscription = $tenant->subscriptions()->create([
            'subscription_plan_id' => $plan->id,
            'status' => 'pending',
            'billing_cycle' => 'monthly',
        ]);
        $payment = Payment::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_id' => $subscription->id,
            'order_id' => 'TEST-ORDER-1',
            'provider' => 'midtrans',
            'amount' => 99000,
            'currency' => 'IDR',
            'status' => 'pending',
        ]);

        return compact('tenant', 'plan', 'subscription', 'payment');
    }

    private function notification(array $overrides = []): array
    {
        $notification = array_merge([
            'order_id' => 'TEST-ORDER-1',
            'status_code' => '200',
            'gross_amount' => '99000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'test-transaction-1',
            'payment_type' => 'bank_transfer',
            'currency' => 'IDR',
        ], $overrides);

        $notification['signature_key'] = $overrides['signature_key'] ?? hash(
            'sha512',
            $notification['order_id'].
            $notification['status_code'].
            $notification['gross_amount'].
            self::SIGNATURE_KEY,
        );

        return $notification;
    }

    public function test_settlement_with_valid_signature_activates_subscription(): void
    {
        ['tenant' => $tenant, 'subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();
        $this->travelTo(Carbon::parse('2026-12-27 10:00:00'));

        $this->postJson(route('webhooks.midtrans'), $this->notification())
            ->assertOk()
            ->assertJson(['received' => true, 'payment_status' => 'paid']);

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('2026-12-27 10:00:00', $subscription->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-27 10:00:00', $subscription->ends_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'billing.payment.paid',
        ]);
    }

    public function test_repeated_settlement_is_idempotent(): void
    {
        ['subscription' => $subscription] = $this->pendingPayment();
        $this->travelTo(Carbon::parse('2026-12-27 10:00:00'));
        $this->postJson(route('webhooks.midtrans'), $this->notification())->assertOk();
        $endsAt = $subscription->refresh()->ends_at;

        $this->travel(2)->days();
        $this->postJson(route('webhooks.midtrans'), $this->notification())
            ->assertOk()
            ->assertJson(['payment_status' => 'paid']);

        $this->assertTrue($endsAt->equalTo($subscription->refresh()->ends_at));
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'billing.payment.paid')->count());
    }

    public function test_notification_with_wrong_signature_is_rejected(): void
    {
        ['subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();

        $this->postJson(route('webhooks.midtrans'), $this->notification([
            'signature_key' => str_repeat('0', 128),
        ]))->assertForbidden();

        $this->assertSame('pending', $payment->refresh()->status);
        $this->assertSame('pending', $subscription->refresh()->status);
    }

    public function test_notification_is_rejected_when_signature_key_is_empty(): void
    {
        ['subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();
        config(['services.midtrans.signature_key' => '']);

        $notification = $this->notification();
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].
            $notification['gross_amount'],
        );

        $this->postJson(route('webhooks.midtrans'), $notification)
            ->assertForbidden();
        $this->assertSame('pending', $payment->refresh()->status);
        $this->assertSame('pending', $subscription->refresh()->status);
    }

    public function test_notification_with_mismatched_amount_is_rejected(): void
    {
        ['subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();

        $this->postJson(route('webhooks.midtrans'), $this->notification([
            'gross_amount' => '99001.00',
        ]))->assertUnprocessable();

        $this->assertSame('pending', $payment->refresh()->status);
        $this->assertSame('pending', $subscription->refresh()->status);
    }

    public function test_confirmed_refund_cancels_the_subscription(): void
    {
        ['subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();
        $this->postJson(route('webhooks.midtrans'), $this->notification())->assertOk();
        $this->assertSame('active', $subscription->refresh()->status);

        $this->postJson(route('webhooks.midtrans'), $this->notification([
            'transaction_status' => 'refund',
            'refund_amount' => '99000.00',
            'bank_confirmed_at' => '2026-12-28 09:00:00',
        ]))->assertOk()->assertJson(['payment_status' => 'refunded']);

        $this->assertSame('refunded', $payment->refresh()->status);
        $subscription->refresh();
        $this->assertSame('cancelled', $subscription->status);
        $this->assertNotNull($subscription->cancelled_at);
    }

    public function test_expire_notification_expires_pending_payment_and_subscription(): void
    {
        ['subscription' => $subscription, 'payment' => $payment]
            = $this->pendingPayment();

        $this->postJson(route('webhooks.midtrans'), $this->notification([
            'status_code' => '407',
            'transaction_status' => 'expire',
        ]))->assertOk()->assertJson(['payment_status' => 'expired']);

        $this->assertSame('expired', $payment->refresh()->status);
        $this->assertSame('expired', $subscription->refresh()->status);
    }
}
