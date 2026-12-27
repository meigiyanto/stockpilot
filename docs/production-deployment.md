# StockPilot production deployment

This guide targets a Linux VPS with PHP-FPM, Nginx, MariaDB/MySQL, and Node.js available during deployment. Do not expose the repository root as the web root; the document root must be the application's `public/` directory.

## 1. Runtime requirements

- PHP 8.4.1 or newer, matching the locked Symfony dependencies, with the Laravel-required extensions and PDO driver for the selected database.
- Composer 2.
- MariaDB or MySQL with InnoDB and `utf8mb4`.
- Node.js and npm compatible with the locked Vite toolchain; build assets in CI or on the server.
- A supported Linux server architecture. The Android/Termux ARMv7 development environment is not a production host recommendation.

Use a dedicated database and database account for StockPilot. Grant only the permissions required by the application and migrations.

## 2. Deploy the application

1. Deploy the reviewed release/branch to a versioned release directory.
2. Install PHP dependencies: `composer install --no-dev --prefer-dist --optimize-autoloader`.
3. Install frontend dependencies and build assets: `npm ci` then `npm run build`. The resulting `public/build` directory must be deployed with the release.
4. Create the production `.env` outside version control. Generate `APP_KEY` once and preserve it across deployments.
5. Configure the database, mail transport, session, cache, queue, and Midtrans values described below.
6. Ensure `storage/`, `storage/logs/`, `storage/framework/views/`, and `bootstrap/cache/` are writable by the PHP-FPM user.
7. Run `php artisan migrate --force` after taking a database backup.
8. Run `php artisan db:seed --force` on the first installation to create the Free plan and apply the configured platform administrator. The seeder is designed to be safe to run again.
9. Run `php artisan storage:link` if public file uploads are enabled by the deployment.
10. Cache production configuration and routes: `php artisan optimize`.

Never run `migrate:fresh`, `db:wipe`, or destructive seed commands against production data.

## 3. Production environment

Set at minimum:

```dotenv
APP_NAME=StockPilot
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
APP_TIMEZONE=UTC
APP_BUSINESS_TIMEZONE=Asia/Jakarta
DB_TIMEZONE=+00:00

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=stockpilot
DB_USERNAME=stockpilot_app
DB_PASSWORD=use-a-long-unique-secret

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS=no-reply@your-domain.example
MAIL_FROM_NAME=StockPilot

MIDTRANS_SERVER_KEY=your-production-server-key
MIDTRANS_SIGNATURE_KEY=your-production-signature-secret
MIDTRANS_CLIENT_KEY=your-production-client-key
MIDTRANS_IS_PRODUCTION=true
STOCKPILOT_ADMIN_EMAIL=platform-admin@your-domain.example
```

Keep `APP_TIMEZONE=UTC` for stored timestamps. `APP_BUSINESS_TIMEZONE` controls local report and audit-log date boundaries.

Use secrets from the hosting provider's secret manager where available. Do not commit real credentials, `.env`, database dumps, or payment payloads to Git. Keep `APP_DEBUG=false` in production.

If the database driver is MariaDB, Laravel also supports `DB_CONNECTION=mariadb`; use the driver name configured by your deployment. Database, cache, queue, and session tables must exist before their corresponding drivers are used. Review the repository migrations before provisioning a new database.

## 4. Web server and HTTPS

Configure Nginx/Apache to serve only `public/` and pass PHP requests to PHP-FPM. Deny access to `.env`, source files, vendor files, storage internals, and hidden files. Enable HTTPS and redirect HTTP to HTTPS. Configure trusted proxies correctly when TLS terminates at a load balancer so Laravel detects secure requests and emits HSTS on HTTPS responses.

Use a process manager for PHP-FPM and restart/reload it during deployment. Do not use Laravel's development server in production.

## 5. Scheduler and queue worker

StockPilot reconciles pending payment and subscription expiration every five minutes. The scheduler uses a shared cache lock for single-server execution across app instances. Add the Laravel scheduler to the system crontab:

```cron
* * * * * cd /var/www/stockpilot/current && php artisan schedule:run >> /dev/null 2>&1
```

The configured queue driver is database-backed. If queued jobs are introduced or enabled, run a supervised worker and configure graceful restarts:

```bash
php artisan queue:work database --sleep=3 --tries=3 --timeout=90
php artisan queue:restart
```

Keep the worker under Supervisor or an equivalent process manager. Monitor failed jobs and retry only after inspecting their cause.

## 6. Platform administrator

Register and verify the intended administrator account first. Set `STOCKPILOT_ADMIN_EMAIL` to that account's normalized email, then run:

```bash
php artisan config:clear
php artisan config:cache
php artisan db:seed --class=PlatformAdminSeeder --force
```

Refresh the cached configuration after changing `STOCKPILOT_ADMIN_EMAIL`. The seeder does not create an account and will warn if the email does not match an existing user. Protect this account with a unique password and secure email access. Then run `php artisan stockpilot:preflight` and resolve every failed check before go-live.

## 7. Midtrans

Configure the production Server Key, Signature Secret Key, and Client Key from the Midtrans production dashboard. The Signature Secret Key is used for notification verification and may differ from the Server Key; never assume they are interchangeable. Set `MIDTRANS_IS_PRODUCTION=true` only after production credentials are available. Register this notification URL in Midtrans:

`https://your-domain.example/webhooks/midtrans`

The endpoint is a public POST route and is intentionally exempt from browser CSRF validation; it verifies Midtrans' SHA-512 signature and invoice amount before changing payment state. Keep the Server Key secret. Do not trust a browser redirect as proof of payment; only verified notifications change subscription status.

Start with sandbox credentials and a separate non-production environment. Confirm that payment callbacks reach the webhook, that duplicate callbacks are harmless, and that expiry scheduling runs before switching live traffic. Never use production keys in development or CI.

## 8. Backups, monitoring, and recovery

- Take encrypted, off-server database backups at least daily and before every migration.
- Back up user-uploaded files and any non-reproducible storage data.
- Retain multiple backup generations and periodically perform a restore drill in an isolated environment.
- Monitor HTTP 5xx rates, PHP-FPM health, database capacity/locks, disk space, scheduler execution, queue failures, and payment webhook failures.
- Run `php artisan inventory:reconcile` periodically and after inventory migrations. This read-only command compares stock balances with the movement ledger; investigate discrepancies and record approved corrective movements rather than editing balances directly.
- Rotate logs and restrict access to logs containing email addresses, IP addresses, or provider metadata.
- Treat tenant audit logs and stock movements as append-only operational records. Define a retention/archive policy that matches contractual and legal requirements; do not edit ledger history to correct balances.
- Keep a documented rollback release. Database rollback is not automatically safe; prefer forward fixes and restore from a verified backup only under an incident plan.

## 9. Release checklist

- [ ] HTTPS works and HTTP redirects to HTTPS.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, and secure session cookies are active.
- [ ] Database credentials are least-privilege and backups are verified.
- [ ] Email verification and password-reset emails reach real inboxes.
- [ ] Scheduler is running and the subscription expiry command is scheduled.
- [ ] Platform administrator is assigned to the intended verified account.
- [ ] Midtrans production credentials and notification URL are configured.
- [ ] Tenant isolation and authorization have been validated in the release environment.
- [ ] Error monitoring, log rotation, and restore procedures are operational.

A successful deployment still requires environment-specific validation. Do not mark a release production-ready solely because code has been merged.
