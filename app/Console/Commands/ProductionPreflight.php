<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPlan;
use App\Models\User;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ProductionPreflight extends Command
{
    protected $signature = 'stockpilot:preflight';

    protected $description = 'Check production configuration and deployment prerequisites without changing data';

    public function handle(): int
    {
        $checks = [];
        $failed = false;

        $check = function (string $label, bool $passed, string $detail) use (&$checks, &$failed): void {
            $checks[] = [$label, $passed ? 'PASS' : 'FAIL', $detail];
            $failed = $failed || ! $passed;
        };

        $check('PHP runtime', version_compare(PHP_VERSION, '8.4.1', '>='), 'Detected '.PHP_VERSION.'; locked dependencies require PHP 8.4.1 or newer.');
        $check('Application environment', config('app.env') === 'production', 'APP_ENV must be production.');
        $check('Debug mode', config('app.debug') === false, 'APP_DEBUG must be false.');
        $check('Application key', filled(config('app.key')), 'APP_KEY must be configured.');
        $check('HTTPS application URL', parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https', 'APP_URL must use HTTPS.');
        $check('Storage timezone', config('app.timezone') === 'UTC', 'Keep APP_TIMEZONE=UTC for stored timestamps.');

        try {
            new DateTimeZone((string) config('app.business_timezone'));
            $businessTimezoneValid = true;
        } catch (Throwable) {
            $businessTimezoneValid = false;
        }

        $check('Business timezone', $businessTimezoneValid, 'APP_BUSINESS_TIMEZONE must be a valid timezone identifier.');

        $databaseDriver = config('database.default');
        $check('Production database driver', in_array(config('database.connections.'.$databaseDriver.'.driver'), ['mysql', 'mariadb'], true), 'Use MySQL or MariaDB for production.');
        $check('UTC database session timezone', config('database.connections.'.$databaseDriver.'.timezone') === '+00:00', 'DB_TIMEZONE must be +00:00 to keep timestamp storage consistent.');

        try {
            DB::select('SELECT 1');
            $databaseConnected = true;
        } catch (Throwable $exception) {
            $databaseConnected = false;
            $this->warn('Database connection detail: '.$exception->getMessage());
        }

        $check('Database connection', $databaseConnected, 'The configured database must be reachable.');

        $requiredTables = [
            'users', 'tenants', 'tenant_user', 'subscription_plans', 'subscriptions', 'payments',
            'branches', 'warehouses', 'warehouse_locations', 'categories', 'units', 'products', 'inventory_stocks',
            'stock_movements', 'suppliers', 'customers', 'purchase_orders', 'purchase_order_items',
            'sales_orders', 'sales_order_items', 'stock_transfers', 'stock_transfer_items',
            'stock_adjustments', 'stock_adjustment_items', 'audit_logs', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs',
        ];
        $missingTables = $databaseConnected
            ? array_values(array_filter($requiredTables, fn (string $table): bool => ! Schema::hasTable($table)))
            : $requiredTables;
        $check('Required schema', $missingTables === [], $missingTables === [] ? 'Required tables are present.' : 'Missing: '.implode(', ', $missingTables).'.');

        if ($databaseConnected && Schema::hasTable('migrations')) {
            $ran = DB::table('migrations')->pluck('migration')->all();
            $files = array_map(
                fn (string $file): string => pathinfo($file, PATHINFO_FILENAME),
                glob(database_path('migrations/*.php')) ?: [],
            );
            $pending = array_values(array_diff($files, $ran));
            $check('Database migrations', $pending === [], $pending === [] ? 'All migration files have been applied.' : count($pending).' pending migration(s): '.implode(', ', array_slice($pending, 0, 5)).(count($pending) > 5 ? ', …' : ''));
        } else {
            $check('Database migrations', false, $databaseConnected ? 'The migrations table is missing.' : 'Skipped because the database is unreachable.');
        }

        $check('Database-backed sessions', config('session.driver') === 'database', 'SESSION_DRIVER should be database.');
        $check('Secure session cookie', config('session.secure') === true, 'SESSION_SECURE_COOKIE must be true behind HTTPS.');
        $check('Encrypted sessions', config('session.encrypt') === true, 'SESSION_ENCRYPT must be true.');
        $check('HTTP-only session cookie', config('session.http_only') === true, 'SESSION_HTTP_ONLY must be true.');
        $check('SameSite session cookie', in_array(config('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE should be lax or strict.');
        $check('Database cache', config('cache.default') === 'database', 'CACHE_STORE should be database for shared scheduler locks.');
        $check('Database queue', config('queue.default') === 'database', 'QUEUE_CONNECTION should be database for reliable background processing.');
        $check('Writable storage', is_writable(storage_path()) && is_writable(storage_path('logs')) && is_writable(storage_path('framework/views')) && is_writable(base_path('bootstrap/cache')), 'storage/, storage/logs/, storage/framework/views/, and bootstrap/cache/ must be writable by the application user.');

        $scheduled = collect(app(Schedule::class)->events())
            ->map(fn ($event): string => (string) $event->command)
            ->implode(' ');
        $schedulerReady = str_contains($scheduled, 'subscriptions:expire')
            && str_contains($scheduled, 'inventory:reconcile');
        $check('Scheduled jobs registered', $schedulerReady, 'routes/console.php must schedule subscriptions:expire and inventory:reconcile; the system cron entry for schedule:run must still be installed on the server.');

        $backupPath = (string) config('stockpilot.backup_path');
        $backupReady = is_dir($backupPath)
            ? is_writable($backupPath)
            : is_writable(dirname($backupPath));
        $check('Writable backup directory', $backupReady, 'STOCKPILOT_BACKUP_PATH ('.$backupPath.') must be writable so stockpilot:backup can write there.');

        $midtransKeysPresent = filled(config('services.midtrans.server_key'))
            || filled(config('services.midtrans.client_key'))
            || filled(config('services.midtrans.signature_key'));
        $check('Midtrans not in sandbox mode', ! $midtransKeysPresent || config('services.midtrans.is_production') === true, 'Midtrans keys are configured but MIDTRANS_IS_PRODUCTION is not true; sandbox keys must never run in production.');

        $mailDriver = config('mail.default');
        $mailHost = config('mail.mailers.'.$mailDriver.'.host');
        $mailReady = ! in_array($mailDriver, ['log', 'array'], true) && ($mailDriver !== 'smtp' || filled($mailHost) || filled(config('mail.mailers.smtp.url')));
        $check('Production mail transport', $mailReady, 'Configure a real mail transport and valid credentials for verification and password reset emails.');
        $mailFrom = (string) config('mail.from.address');
        $check('Mail from address', filter_var($mailFrom, FILTER_VALIDATE_EMAIL) !== false && ! str_ends_with($mailFrom, '@example.com'), 'MAIL_FROM_ADDRESS must be a real sender address on your domain, not the example placeholder.');

        if ($databaseConnected && Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'slug') && Schema::hasColumn('subscription_plans', 'monthly_price') && Schema::hasColumn('subscription_plans', 'yearly_price')) {
            $hasFreePlan = SubscriptionPlan::query()->where('slug', 'free')->where('is_active', true)->exists();
            $check('Active Free plan', $hasFreePlan, 'Run the SubscriptionPlanSeeder and keep the Free plan active.');

            $hasPaidPlans = SubscriptionPlan::query()
                ->where('is_active', true)
                ->where(fn ($query) => $query->where('monthly_price', '>', 0)->orWhere('yearly_price', '>', 0))
                ->exists();

            $midtransReady = ! $hasPaidPlans || (
                filled(config('services.midtrans.server_key'))
                && filled(config('services.midtrans.client_key'))
                && filled(config('services.midtrans.signature_key'))
                && config('services.midtrans.is_production') === true
            );
            $check('Midtrans live credentials', $midtransReady, $hasPaidPlans ? 'Active paid plans require live Server Key, Client Key, Signature Secret Key, and MIDTRANS_IS_PRODUCTION=true.' : 'No active paid plans; Midtrans credentials are not required yet.');
        }

        if ($databaseConnected && Schema::hasTable('users') && Schema::hasColumn('users', 'is_platform_admin')) {
            $hasPlatformAdmin = User::query()->where('is_platform_admin', true)->whereNotNull('email_verified_at')->exists();
            $check('Platform administrator', $hasPlatformAdmin, 'Register and verify the platform admin account, set STOCKPILOT_ADMIN_EMAIL, refresh config cache, and run PlatformAdminSeeder.');
        } elseif ($databaseConnected) {
            $check('Platform administrator', false, 'The platform administrator database column is missing; apply all migrations.');
        }

        $this->table(['Check', 'Status', 'Details'], $checks);
        $this->warn('This preflight does not verify DNS, TLS certificates, scheduler cron, backup restoration, SMTP delivery, or a real Midtrans transaction. Verify those separately before go-live.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
