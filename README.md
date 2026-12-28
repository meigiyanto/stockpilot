# StockPilot

StockPilot is a multi-tenant SaaS inventory and order-management application built with Laravel. Each workspace owns its catalog, warehouses, storage locations, inventory ledger, purchasing, sales, and reports.

## Product capabilities

- Workspace registration, membership, owner roles, email verification, and password reset.
- Tenant-scoped branches, warehouses, and warehouse storage locations.
- Product catalog with categories, units, SKU/barcode uniqueness, and reorder levels.
- Transaction-based inventory ledger with warehouse/location balances and stock movement history.
- Supplier and purchase-order receiving workflows.
- Customer and sales-order fulfilment workflows.
- Inter-warehouse/location stock transfers and physical stock adjustments.
- Tenant audit trail and operational dashboard/reports.
- Subscription plans, tenant resource limits, and Midtrans Snap payment integration.

All stock changes are recorded through the inventory ledger; application workflows must not write stock balances directly.

## Technology

- PHP 8.4.1+
- Laravel 13
- Livewire 4
- MariaDB/MySQL or SQLite for local development
- Tailwind CSS 3 and Vite 8

For production, use a supported Linux server environment with PHP-FPM, a transactional InnoDB database, HTTPS, and a supervised scheduler/worker. The Termux ARMv7 environment is suitable for constrained development tasks but is not the recommended production host.

## Local development

1. Install PHP dependencies:

   ```bash
   composer install
   ```

2. Create the environment file and application key:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Configure a local database in `.env`, then migrate and seed:

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

4. Install and build frontend assets:

   ```bash
   npm install
   npm run build
   ```

5. Start the development server:

   ```bash
   php artisan serve
   ```

For active frontend development, use `npm run dev`. Ensure the selected PHP extensions and database driver meet Laravel's requirements. On 32-bit ARM/Termux systems, a native Vite/Rollup toolchain package may be unavailable; build assets in a compatible Linux CI or x64 environment rather than forcing an incompatible binary installation.

## Platform administrator

Register and verify the account that will administer subscription plans. Set `STOCKPILOT_ADMIN_EMAIL` to its email address, then run:

```bash
php artisan db:seed --class=PlatformAdminSeeder
```

This seeder promotes an existing account; it does not create a user.

## Midtrans

Set `MIDTRANS_SERVER_KEY`, `MIDTRANS_SIGNATURE_KEY`, `MIDTRANS_CLIENT_KEY`, and `MIDTRANS_IS_PRODUCTION` in the environment. The Signature Secret Key is distinct from the Server Key and is used to verify webhooks. Configure the Midtrans notification URL to:

`https://your-domain.example/webhooks/midtrans`

Use sandbox credentials outside production. Payment status is updated only after a verified provider notification; a browser redirect is not proof of payment.

Seeding creates three plans: Free (IDR 0), Pro (IDR 49,000/month), and Business (IDR 149,000/month). The paid prices are proposed launch prices that a platform admin can change. Paid checkout is covered by automated tests against a faked Midtrans HTTP API; it has not yet been proven against the real Midtrans Sandbox or Production. To run the sandbox proof with your own sandbox keys, follow the [billing sandbox runbook](docs/billing-sandbox.md). Keys belong only in the local `.env` of the machine running the server, never in chat or in the repository.

## Production operations

Read these guides before deploying or enabling paid subscriptions:

- [Production deployment](docs/production-deployment.md)
- [Subscription billing and Midtrans operations](docs/billing-midtrans.md)

Production requires HTTPS, real SMTP delivery, secure environment secrets, a database backup/restore process, a running Laravel scheduler, monitoring, and environment-specific release validation.

## Security

Do not commit `.env`, application keys, database dumps, Midtrans Server Keys, or customer data. Report suspected vulnerabilities privately to the repository maintainer rather than opening a public issue.
