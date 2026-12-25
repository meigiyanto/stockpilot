# Subscription billing and Midtrans operations

## Supported billing model

- Plans are priced in Indonesian Rupiah (IDR).
- A tenant has an active subscription plan that controls user, product, and warehouse limits.
- Paid plan checkout uses Midtrans Snap. The application creates a pending subscription and payment before requesting a Snap checkout session.
- Free plan activation does not create a Midtrans payment.
- A verified webhook, not the browser return URL, is the source of truth for payment settlement.
- Pending payments expire after 24 hours in the application and at Midtrans. The scheduled `subscriptions:expire` command reconciles abandoned pending payments and ended subscriptions.

## Configure credentials

Set these values in the environment:

- `MIDTRANS_SERVER_KEY`: private server key; never expose it to browser code.
- `MIDTRANS_CLIENT_KEY`: public client key for future client-side Snap integrations.
- `MIDTRANS_IS_PRODUCTION=false` for sandbox, `true` only for production credentials.

Register the notification endpoint as `https://your-domain.example/webhooks/midtrans`. The webhook must be reachable over HTTPS. The application validates the notification signature, order ID, and gross amount, and ignores out-of-order notifications that would downgrade a paid payment.

## Payment state handling

| Midtrans notification | Application payment status | Subscription effect |
| --- | --- | --- |
| `settlement` | `paid` | Activates the pending subscription |
| `capture` with fraud status `accept` | `paid` | Activates the pending subscription |
| `capture` with fraud status `challenge` | `pending` | No activation |
| `pending` | `pending` | No activation |
| `expire` | `expired` | Expires the pending subscription |
| `cancel`, `deny`, `failure` | `cancelled` or `failed` | Cancels the pending subscription |
| `partial_refund` | `partially_refunded` | Does not automatically revoke access |
| `refund` | `refunded` | Cancels the associated active subscription |

Partial-refund policy is intentionally conservative: the payment is marked partially refunded but the subscription remains active. Any business policy that should revoke access after a partial refund must be decided explicitly and implemented with a documented proration/refund policy.

Repeated notifications are idempotent. A later full refund can transition a partially refunded payment to refunded. A payment marked paid cannot be downgraded by a late pending/failed/expired notification. A delayed settlement for an already-cancelled checkout is recorded as paid but does not silently reactivate that cancelled subscription. A delayed settlement for an expired subscription also will not replace a different plan that has since become active; reconcile these exceptional payments against Midtrans and apply an approved credit or refund manually.

## Operational checks

- Ensure the hourly Laravel scheduler is running.
- Monitor application logs for webhook signature, amount mismatch, and checkout initialization errors.
- Reconcile payment records against the Midtrans dashboard during financial operations.
- Do not manually mark payments as paid based on a screenshot, customer claim, or browser redirect.
- Before issuing refunds from the provider dashboard, follow the organization's refund approval and customer-support process.
- Keep payment references and the minimal provider payload needed for reconciliation; never log or expose Server Keys.

## Production activation

1. Complete sandbox verification in a separate environment.
2. Obtain production Server Key and Client Key from Midtrans.
3. Set `MIDTRANS_IS_PRODUCTION=true` and production secrets in the hosting secret store.
4. Register and verify the production notification URL.
5. Make a controlled low-value transaction and reconcile the provider dashboard, webhook, payment record, and subscription.
6. Confirm duplicate notification behavior and the scheduler before enabling normal customer checkout.
