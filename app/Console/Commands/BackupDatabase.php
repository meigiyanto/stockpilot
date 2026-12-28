<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'stockpilot:backup
        {--connection= : Database connection to back up (default: configured default)}
        {--path= : Directory for the backup file (default: STOCKPILOT_BACKUP_PATH)}';

    protected $description = 'Write a local database backup file (SQLite copy or MySQL/MariaDB dump)';

    public function handle(): int
    {
        $connection = (string) ($this->option('connection') ?: config('database.default'));
        $config = config('database.connections.'.$connection);

        if (! is_array($config)) {
            $this->error("Database connection [{$connection}] is not configured.");

            return self::FAILURE;
        }

        $directory = (string) ($this->option('path') ?: config('stockpilot.backup_path'));

        try {
            File::ensureDirectoryExists($directory, 0750);
        } catch (Throwable) {
            $this->error("Backup directory [{$directory}] cannot be created.");

            return self::FAILURE;
        }

        $stamp = now()->format('Ymd-His');
        $driver = $config['driver'] ?? null;

        try {
            $file = match ($driver) {
                'sqlite' => $this->backupSqlite($connection, $config, $directory, $stamp),
                'mysql', 'mariadb' => $this->backupMysql($config, $directory, $stamp),
                default => null,
            };
        } catch (Throwable $exception) {
            $this->error('Backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($file === null) {
            $this->error("Backup is not supported for the [{$driver}] driver.");

            return self::FAILURE;
        }

        $this->info("Backup written: {$file} (".File::size($file).' bytes)');
        $this->warn('Copy this file off-server and test restoring it; a local backup alone is not disaster recovery.');

        return self::SUCCESS;
    }

    private function backupSqlite(string $connection, array $config, string $directory, string $stamp): string
    {
        if (($config['database'] ?? null) === ':memory:') {
            throw new \RuntimeException('Cannot back up an in-memory SQLite database.');
        }

        $file = $directory.'/stockpilot-'.$stamp.'.sqlite';
        DB::connection($connection)->statement('VACUUM INTO ?', [$file]);

        return $file;
    }

    private function backupMysql(array $config, string $directory, string $stamp): string
    {
        $file = $directory.'/stockpilot-'.$stamp.'.sql';
        $handle = fopen($file, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Cannot open [{$file}] for writing.");
        }

        try {
            $result = Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])
                ->timeout(3600)
                ->run([
                    'mysqldump',
                    '--host='.($config['host'] ?? '127.0.0.1'),
                    '--port='.($config['port'] ?? '3306'),
                    '--user='.($config['username'] ?? ''),
                    '--single-transaction',
                    '--routines',
                    '--triggers',
                    (string) ($config['database'] ?? ''),
                ], function (string $type, string $buffer) use ($handle): void {
                    if ($type === 'out') {
                        fwrite($handle, $buffer);
                    }
                });
        } finally {
            fclose($handle);
        }

        if (! $result->successful()) {
            File::delete($file);
            throw new \RuntimeException('mysqldump failed: '.trim($result->errorOutput()));
        }

        return $file;
    }
}
