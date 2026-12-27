# Subscription billing and Midtrans operations

## Supported billing model

- Plans are priced in Indonesian Rupiah (IDR).
- A tenant has an active subscription plan that controls user, product, and warehouse limits.
- Paid plan checkout uses Midtrans Snap. The application creates a pending subscription and payment before requesting a Snap checkout session.
- Free plan activation does not create a Midtrans payment.
- Subscriptions are manually renewed; automatic recurring charges are not enabled. Paid plan changes activate after payment confirmation and are scheduled after any current or already prepaid subscription periods, so paid time is not discarded.
- Paid periods expire automatically at their stored end dates. There are no automatic charges; simply do not purchase another period when you no longer need the workspace. Any already prepaid future period remains valid. The Free plan can be activated only after all paid periods, including prepaid future periods, have ended.
- A workspace without an effective active subscription remains readable but enters read-only mode; the billing page remains available for renewal.
- A verified webhook, not the browser return URL, is the source of truth for payment settlement.
- Pending payments expire after 24 hours in the application and at Midtrans. The scheduled `subscriptions:expire` command reconciles abandoned pending payments and ended subscriptions.

## Seeded plans

`php artisan db:seed` seeds the plan catalog idempotently; re-seeding
does not duplicate plans or overwrite prices and limits changed by a
platform admin. The paid prices below are proposed launch prices and
can be changed by a platform admin.

| Plan | Monthly | Yearly | Users | Products | Warehouses |
| --- | ---: | ---: | ---: | ---: | ---: |
| Free | IDR 0 | IDR 0 | 2 | 25 | 1 |
| Pro | IDR 49,000 | IDR 490,000 | 10 | 500 | 5 |
| Business | IDR 149,000 | IDR 1,490,000 | 50 | 5,000 | 25 |

## Verification status

Paid checkout is covered by automated tests with a faked Midtrans HTTP
API: pending payment creation, Snap request payload, redirect handling,
and friendly failure on provider errors, connection failures, and a
missing server key. It has **not** yet been proven against the real
Midtrans Sandbox or Production. Follow
[billing-sandbox.md](billing-sandbox.md) to run that proof with sandbox
credentials; keys belong only in the local `.env` of the machine
running the server, never in chat or in the repository.

## Configure credentials

Set these values in the environment:

- `MIDTRANS_SERVER_KEY`: private server key for authenticated server-side Snap requests; never expose it to browser code.
- `MIDTRANS_SIGNATURE_KEY`: notification Signature Secret Key. It may differ from the Server Key; use the dedicated Signature Secret Key to verify webhook signatures.
- `MIDTRANS_CLIENT_KEY`: public client key for future client-side Snap integrations.
- `MIDTRANS_IS_PRODUCTION=false` for sandbox, `true` only for production credentials.

Register the notification endpoint as `https://your-domain.example/webhooks/midtrans`. The webhook must be reachable over HTTPS. The application validates the notification signature, order ID, and gross amount, and ignores out-of-order notifications that would downgrade a paid payment.

## Payment state handling

| Midtrans notification | Application payment status | Subscription effect |
| --- | --- | --- |
| `settlement` | `paid` | Activates the paid period now or schedules it after existing prepaid periods |
| `capture` with fraud status `accept` | `paid` | Activates the pending subscription |
| `capture` with fraud status `challenge` | `pending` | No activation |
| `pending` | `pending` | No activation |
| `expire` | `expired` | Expires the pending subscription |
| `cancel`, `deny`, `failure` | `cancelled` or `failed` | Cancels the pending subscription |
| `partial_refund` | `partial_refund_pending`, then `partially_refunded` after `bank_confirmed_at` | Does not automatically revoke access |
| `refund` | `refund_pending`, then `refunded` after `bank_confirmed_at` | Cancels the associated active subscription only after refund confirmation |
| `partial_chargeback` | `partially_disputed` | Flags the payment for review; access remains active pending a business decision |
| `chargeback` | `chargeback` | Cancels the associated active subscription |

Partial-refund policy is intentionally conservative: the payment is marked partially refunded but the subscription remains active. Any business policy that should revoke access after a partial refund must be decided explicitly and implemented with a documented proration/refund policy.

Refund notifications are not treated as completed until Midtrans includes `bank_confirmed_at`; the earlier notification is retained as a pending refund state. This avoids revoking service before the bank/payment provider confirms the refund.

Repeated notifications are idempotent. A later full refund can transition a partially refunded payment to refunded. A payment marked paid cannot be downgraded by a late pending/failed/expired notification. A delayed settlement can reactivate its pending, expired, or cancelled subscription; the paid period is scheduled after any current or already prepaid periods so the customer does not lose purchased time. Terminal refunded and chargeback states cannot be downgraded by later settlement notifications.

## Operational checks

- Ensure the Laravel scheduler is running every minute; it executes subscription/payment expiry reconciliation every five minutes.
- Monitor application logs for webhook signature, amount mismatch, and checkout initialization errors.
- Reconcile payment records against the Midtrans dashboard during financial operations.
- Do not manually mark payments as paid based on a screenshot, customer claim, or browser redirect.
- Before issuing refunds from the provider dashboard, follow the organization's refund approval and customer-support process.
- Keep payment references and the minimal provider payload needed for reconciliation; never log or expose Server Keys.

## Production activation

1. Complete sandbox verification in a separate environment.
2. Obtain production Server Key, Signature Secret Key, and Client Key from Midtrans.
3. Set `MIDTRANS_IS_PRODUCTION=true` and production secrets in the hosting secret store.
4. Register and verify the production notification URL.
5. Make a controlled low-value transaction and reconcile the provider dashboard, webhook, payment record, and subscription.
6. Confirm duplicate notification behavior and the scheduler before enabling normal customer checkout.
