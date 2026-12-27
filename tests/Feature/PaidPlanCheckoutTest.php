<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaidPlanCheckoutTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function ownerContext(): array
    {
        $this->seed(SubscriptionPlanSeeder::class);

        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create([
            'name' => 'Billing Owner',
            'email' => 'owner@billing.test',
        ]);
        $member = User::factory()->create();
        $tenant->users()->attach($owner, ['role' => 'owner']);
        $tenant->users()->attach($member, ['role' => 'member']);

        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.signature_key' => 'test-signature-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
        ]);

        return compact('tenant', 'owner', 'member');
    }

    public function test_seeder_creates_paid_plans_idempotently(): void
    {
        $this->seed(SubscriptionPlanSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);

        $this->assertSame(1, SubscriptionPlan::query()
            ->where('slug', 'free')->count());
        $this->assertSame(1, SubscriptionPlan::query()
            ->where('slug', 'pro')->count());
        $this->assertSame(1, SubscriptionPlan::query()
            ->where('slug', 'business')->count());

        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();
        $this->assertSame(49000, $pro->monthly_price);
        $this->assertSame(10, $pro->max_users);
        $this->assertSame(500, $pro->max_products);
        $this->assertSame(5, $pro->max_warehouses);
        $this->assertTrue($pro->is_active);

        $business = SubscriptionPlan::query()
            ->where('slug', 'business')->firstOrFail();
        $this->assertSame(149000, $business->monthly_price);
        $this->assertSame(50, $business->max_users);
        $this->assertSame(5000, $business->max_products);
        $this->assertSame(25, $business->max_warehouses);
        $this->assertTrue($business->is_active);
    }

    public function test_billing_page_lists_paid_plans(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();

        $this->actingAs($owner)
            ->get(route('workspaces.billing.index', $tenant->slug))
            ->assertOk()
            ->assertSee('Pro')
            ->assertSee('49,000')
            ->assertSee('Business')
            ->assertSee('149,000');
    }

    public function test_owner_checkout_creates_pending_payment_and_snap_request(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();
        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'test-snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com'
                    .'/snap/v4/redirection/test-snap-token',
            ]),
        ]);

        $response = $this->actingAs($owner)->post(
            route('workspaces.billing.subscribe', $tenant->slug),
            [
                'subscription_plan_id' => $pro->id,
                'billing_cycle' => 'monthly',
            ],
        );

        $response->assertRedirect(
            'https://app.sandbox.midtrans.com'
            .'/snap/v4/redirection/test-snap-token'
        );

        $payment = Payment::query()->sole();
        $this->assertSame('pending', $payment->status);
        $this->assertSame(49000, $payment->amount);
        $this->assertSame('IDR', $payment->currency);
        $this->assertSame('test-snap-token', $payment->snap_token);
        $this->assertSame('pending', $payment->subscription->status);
        $this->assertSame($pro->id, $payment->subscription
            ->subscription_plan_id);

        Http::assertSent(function (HttpRequest $request) use ($payment) {
            $data = $request->data();

            return $request->url() === 'https://app.sandbox.midtrans.com'
                .'/snap/v1/transactions'
                && $data['transaction_details']['order_id']
                    === $payment->order_id
                && $data['transaction_details']['gross_amount'] === 49000
                && $data['customer_details']['email']
                    === 'owner@billing.test'
                && $data['customer_details']['first_name']
                    === 'Billing Owner'
                && $data['item_details'][0]['price'] === 49000
                && $data['item_details'][0]['quantity'] === 1;
        });
    }

    public function test_yearly_checkout_uses_yearly_price(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();
        $business = SubscriptionPlan::query()
            ->where('slug', 'business')->firstOrFail();

        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'test-snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com'
                    .'/snap/v4/redirection/test-snap-token',
            ]),
        ]);

        $this->actingAs($owner)->post(
            route('workspaces.billing.subscribe', $tenant->slug),
            [
                'subscription_plan_id' => $business->id,
                'billing_cycle' => 'yearly',
            ],
        )->assertRedirect();

        $this->assertSame(1490000, Payment::query()->sole()->amount);
    }

    public function test_midtrans_http_error_fails_without_active_subscription(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();
        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake([
            'app.sandbox.midtrans.com/*' => Http::response(
                ['error_messages' => ['test failure']],
                500,
            ),
        ]);

        $this->actingAs($owner)
            ->from(route('workspaces.billing.index', $tenant->slug))
            ->post(route('workspaces.billing.subscribe', $tenant->slug), [
                'subscription_plan_id' => $pro->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertRedirect(route('workspaces.billing.index', $tenant->slug))
            ->assertSessionHasErrors('payment');

        $payment = Payment::query()->sole();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('cancelled', $payment->subscription->status);
        $this->assertFalse($tenant->subscriptions()
            ->where('status', 'pending')->exists());
    }

    public function test_midtrans_connection_failure_fails_friendly(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();
        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();

        Http::fake(function () {
            throw new ConnectionException('test timeout');
        });

        $this->actingAs($owner)
            ->from(route('workspaces.billing.index', $tenant->slug))
            ->post(route('workspaces.billing.subscribe', $tenant->slug), [
                'subscription_plan_id' => $pro->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertSessionHasErrors('payment');

        $payment = Payment::query()->sole();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('cancelled', $payment->subscription->status);
    }

    public function test_empty_server_key_fails_without_calling_midtrans(): void
    {
        ['tenant' => $tenant, 'owner' => $owner] = $this->ownerContext();
        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();
        config(['services.midtrans.server_key' => '']);
        Http::fake();

        $this->actingAs($owner)
            ->from(route('workspaces.billing.index', $tenant->slug))
            ->post(route('workspaces.billing.subscribe', $tenant->slug), [
                'subscription_plan_id' => $pro->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertSessionHasErrors('payment');

        Http::assertNothingSent();
        $payment = Payment::query()->sole();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('cancelled', $payment->subscription->status);
    }

    public function test_member_cannot_checkout(): void
    {
        ['tenant' => $tenant, 'member' => $member] = $this->ownerContext();
        $pro = SubscriptionPlan::query()->where('slug', 'pro')->firstOrFail();
        Http::fake();

        $this->actingAs($member)->post(
            route('workspaces.billing.subscribe', $tenant->slug),
            [
                'subscription_plan_id' => $pro->id,
                'billing_cycle' => 'monthly',
            ],
        )->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, Payment::query()->count());
    }
}
