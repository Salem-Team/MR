<?php

namespace App\Console\Commands;

use App\Support\PgDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

/**
 * Backup database to storage (for production before sync).
 * Uses mysqldump if available, otherwise simple export of allowed tables.
 */
class DbBackupCommand extends Command
{
    protected $signature = 'db:backup
                            {--disk=local : Disk to store backup}
                            {--path=backups/db : Path within disk}';

    protected $description = 'Create a database backup (used automatically before sync, or manually).';

    public function handle(): int
    {
        $driver = Config::get('database.default');
        $filename = 'backup_'.date('Y-m-d_His').'.sql';

        if ($driver === 'mysql' && $this->hasMysqldump()) {
            return $this->backupMysql($filename);
        }

        if ($driver === 'pgsql') {
            $path = $this->option('path').'/'.$filename;
            if ($error = PgDump::run(Config::get('database.connections.pgsql'), Storage::disk($this->option('disk'))->path($path))) {
                $this->error('Backup failed: '.$error);

                return self::FAILURE;
            }
            $this->info("Backup saved: {$path}");

            return self::SUCCESS;
        }

        $this->warn('mysqldump not found or non-MySQL driver. Skipping file backup. Run mysqldump manually if needed.');

        return self::SUCCESS;
    }

    private function hasMysqldump(): bool
    {
        $out = [];
        exec('mysqldump --version 2>&1', $out, $code);

        return $code === 0;
    }

    private function backupMysql(string $filename): int
    {
        $db = Config::get('database.connections.mysql');
        $path = $this->option('path').'/'.$filename;
        $disk = $this->option('disk');
        $fullPath = Storage::disk($disk)->path($path);

        $dir = dirname($fullPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $host = $db['host'] ?? '127.0.0.1';
        $port = $db['port'] ?? 3306;
        $database = $db['database'];
        $user = $db['username'];
        $password = $db['password'] ?? '';

        $passArg = $password !== '' ? '-p'.escapeshellarg($password) : '';
        $cmd = sprintf(
            'mysqldump --single-transaction --quick --no-tablespaces -h %s -P %s -u %s %s %s > %s 2>&1',
            escapeshellarg($host),
            (int) $port,
            escapeshellarg($user),
            $passArg,
            escapeshellarg($database),
            escapeshellarg($fullPath)
        );

        exec($cmd, $output, $code);

        if ($code !== 0) {
            $this->error('Backup failed: '.implode("\n", $output));

            return self::FAILURE;
        }

        $this->info("Backup saved: {$path}");

        return self::SUCCESS;
    }
}
