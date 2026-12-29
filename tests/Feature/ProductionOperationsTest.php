<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProductionOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_fails_on_unsafe_configuration(): void
    {
        config([
            'app.env' => 'local',
            'app.debug' => true,
            'app.key' => '',
            'app.url' => 'http://localhost',
            'mail.default' => 'log',
            'queue.default' => 'sync',
            'services.midtrans.server_key' => 'test-sandbox-key',
            'services.midtrans.is_production' => false,
        ]);

        $this->artisan('stockpilot:preflight')
            ->expectsOutputToContain('FAIL')
            ->assertExitCode(1);
    }

    public function test_preflight_passes_with_complete_production_configuration(): void
    {
        SubscriptionPlan::create([
            'name' => 'Free', 'slug' => 'free', 'currency' => 'IDR',
            'monthly_price' => 0, 'is_active' => true,
        ]);
        SubscriptionPlan::create([
            'name' => 'Pro', 'slug' => 'pro', 'currency' => 'IDR',
            'monthly_price' => 49000, 'is_active' => true,
        ]);
        User::factory()->create([
            'is_platform_admin' => true,
            'email_verified_at' => now(),
        ]);

        // The test database is SQLite; keep the resolved connection but
        // present production-shaped configuration values to the checks.
        DB::connection();
        foreach ([storage_path(), storage_path('logs'), storage_path('framework/views'), base_path('bootstrap/cache')] as $directory) {
            File::ensureDirectoryExists($directory);
        }
        $backupPath = storage_path('framework/testing/preflight-backups');
        File::ensureDirectoryExists($backupPath);
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:test-only-key',
            'app.url' => 'https://stockpilot.example.test',
            'app.timezone' => 'UTC',
            'app.business_timezone' => 'Asia/Jakarta',
            'stockpilot.backup_path' => $backupPath,
            'database.connections.'.config('database.default').'.driver' => 'mysql',
            'database.connections.'.config('database.default').'.timezone' => '+00:00',
            'session.driver' => 'database',
            'session.secure' => true,
            'session.encrypt' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'cache.default' => 'database',
            'queue.default' => 'database',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.from.address' => 'no-reply@stockpilot.example.test',
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.signature_key' => 'test-signature-key',
            'services.midtrans.is_production' => true,
        ]);

        $exitCode = Artisan::call('stockpilot:preflight');
        $this->assertSame(0, $exitCode, Artisan::output());
    }

    public function test_scheduler_registers_expiry_and_reconcile_jobs(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('subscriptions:expire')
            ->expectsOutputToContain('inventory:reconcile')
            ->assertExitCode(0);
    }

    public function test_health_endpoint_responds_and_checks_database(): void
    {
        $this->get('/up')->assertOk();

        config(['database.default' => 'missing-connection']);

        try {
            Event::dispatch(new DiagnosingHealth);
            $this->fail('Health check should fail when the database is unreachable.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }

    public function test_sqlite_backup_and_restore_drill(): void
    {
        $directory = storage_path('framework/testing/backup-drill-'.uniqid());
        File::ensureDirectoryExists($directory);
        $databaseFile = $directory.'/drill.sqlite';
        File::put($databaseFile, '');

        config(['database.connections.drill' => [
            'driver' => 'sqlite',
            'database' => $databaseFile,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        try {
            DB::connection('drill')->statement(
                'CREATE TABLE stock_movements (id INTEGER PRIMARY KEY, quantity INTEGER)'
            );
            DB::connection('drill')->table('stock_movements')
                ->insert([['quantity' => 10], ['quantity' => 5], ['quantity' => -3]]);

            while (DB::connection('drill')->transactionLevel() > 0) {
                DB::connection('drill')->commit();
            }

            $this->artisan('stockpilot:backup', [
                '--connection' => 'drill',
                '--path' => $directory.'/backups',
            ])->assertExitCode(0);

            $backups = File::glob($directory.'/backups/stockpilot-*.sqlite');
            $this->assertCount(1, $backups);

            // Simulate data loss after the backup.
            DB::connection('drill')->table('stock_movements')->delete();
            $this->assertSame(0, DB::connection('drill')->table('stock_movements')->count());

            // Restore refuses to run without --force.
            $this->artisan('stockpilot:restore', [
                'file' => $backups[0],
                '--connection' => 'drill',
            ])->assertExitCode(1);

            $this->artisan('stockpilot:restore', [
                'file' => $backups[0],
                '--connection' => 'drill',
                '--force' => true,
            ])->assertExitCode(0);

            $this->assertSame(3, DB::connection('drill')->table('stock_movements')->count());
            $this->assertSame(
                12,
                (int) DB::connection('drill')->table('stock_movements')->sum('quantity')
            );
        } finally {
            DB::purge('drill');
            File::deleteDirectory($directory);
        }
    }
}
