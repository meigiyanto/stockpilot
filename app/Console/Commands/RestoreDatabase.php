<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'stockpilot:restore
        {file : Backup file written by stockpilot:backup}
        {--connection= : Database connection to restore into (default: configured default)}
        {--force : Required; restoring replaces current database contents}';

    protected $description = 'Restore a local database backup file, replacing current contents';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $this->error('Restoring replaces current database contents. Re-run with --force after taking a fresh backup.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('file');

        if (! File::isFile($file)) {
            $this->error("Backup file [{$file}] does not exist.");

            return self::FAILURE;
        }

        $connection = (string) ($this->option('connection') ?: config('database.default'));
        $config = config('database.connections.'.$connection);

        if (! is_array($config)) {
            $this->error("Database connection [{$connection}] is not configured.");

            return self::FAILURE;
        }

        try {
            match ($config['driver'] ?? null) {
                'sqlite' => $this->restoreSqlite($connection, $config, $file),
                'mysql', 'mariadb' => $this->restoreMysql($config, $file),
                default => throw new \RuntimeException(
                    'Restore is not supported for the ['.($config['driver'] ?? '').'] driver.'
                ),
            };
        } catch (Throwable $exception) {
            $this->error('Restore failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Database restored from {$file}.");
        $this->warn('Run php artisan migrate --force and php artisan inventory:reconcile to verify the restored data.');

        return self::SUCCESS;
    }

    private function restoreSqlite(string $connection, array $config, string $file): void
    {
        $target = (string) ($config['database'] ?? '');

        if ($target === '' || $target === ':memory:') {
            throw new \RuntimeException('Cannot restore into an in-memory SQLite database.');
        }

        $handle = fopen($file, 'rb');
        $header = $handle === false ? '' : (string) fread($handle, 16);

        if ($handle !== false) {
            fclose($handle);
        }

        if (! str_starts_with((string) $header, 'SQLite format 3')) {
            throw new \RuntimeException('The file is not a SQLite database backup.');
        }

        DB::purge($connection);
        File::ensureDirectoryExists(dirname($target));
        File::copy($file, $target);
        DB::reconnect($connection);
    }

    private function restoreMysql(array $config, string $file): void
    {
        $result = Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])
            ->timeout(3600)
            ->input(File::get($file))
            ->run([
                'mysql',
                '--host='.($config['host'] ?? '127.0.0.1'),
                '--port='.($config['port'] ?? '3306'),
                '--user='.($config['username'] ?? ''),
                (string) ($config['database'] ?? ''),
            ]);

        if (! $result->successful()) {
            throw new \RuntimeException('mysql import failed: '.trim($result->errorOutput()));
        }
    }
}
