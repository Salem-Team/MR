<?php

namespace App\Console\Commands;

use App\Support\PgDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Called from deploy-atomic.sh before migrate — uses Laravel DB config (no shell .env parsing).
 */
class DeployBackupDatabaseCommand extends Command
{
    protected $signature = 'deploy:backup-database
                            {--output= : Absolute path to .sql.gz file (optional; default under storage/app/backups)}';

    protected $description = 'Create a gzipped SQL dump before migrations (MySQL/MariaDB/PostgreSQL) or copy SQLite file';

    public function handle(): int
    {
        $connection = Config::get('database.default');
        $driver = (string) Config::get("database.connections.{$connection}.driver");

        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $out = $this->option('output');
        if (! $out) {
            $out = $dir.'/pre-migrate-'.now()->format('Ymd-His').'.sql.gz';
        }

        if ($driver === 'sqlite') {
            $database = (string) Config::get("database.connections.{$connection}.database");
            if ($database === '' || ! is_file($database)) {
                $this->warn('SQLite database file not found; skip backup');

                return self::SUCCESS;
            }
            // Honor --output so deploy scripts can verify a single path (.sql.gz → .sqlite).
            $dest = $out !== '' ? $out : $dir.'/pre-migrate-'.now()->format('Ymd-His').'.sqlite';
            if ($out !== '' && str_ends_with(strtolower($out), '.sql.gz')) {
                $dest = substr($out, 0, -strlen('.sql.gz')).'.sqlite';
            } elseif ($out !== '' && ! str_ends_with(strtolower($out), '.sqlite')) {
                $dest = rtrim($out, '.').'.sqlite';
            }
            if (! @copy($database, $dest)) {
                $this->error('Failed to copy SQLite database');

                return self::FAILURE;
            }
            $this->info("SQLite backup: {$dest}");

            return self::SUCCESS;
        }

        if ($driver === 'pgsql') {
            if ($error = PgDump::run(Config::get("database.connections.{$connection}"), $out, gzip: true)) {
                $this->error('Backup failed: '.$error);

                return self::FAILURE;
            }
            $this->info('Backup OK: '.$out.' ('.filesize($out).' bytes)');

            return self::SUCCESS;
        }

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            $this->warn("Driver {$driver}: skip deploy backup");

            return self::SUCCESS;
        }

        $host = (string) Config::get("database.connections.{$connection}.host");
        $port = (string) Config::get("database.connections.{$connection}.port", '3306');
        $database = (string) Config::get("database.connections.{$connection}.database");
        $username = (string) Config::get("database.connections.{$connection}.username");
        $password = (string) Config::get("database.connections.{$connection}.password");

        $dump = 'mysqldump';
        if ($this->which('mariadb-dump')) {
            $dump = 'mariadb-dump';
        } elseif (! $this->which('mysqldump')) {
            $this->error('mysqldump/mariadb-dump not found in PATH');

            return self::FAILURE;
        }

        if (! $this->which('gzip')) {
            $this->error('gzip not found');

            return self::FAILURE;
        }

        $args = [
            $dump,
            '--single-transaction',
            '--quick',
            '--lock-tables=false',
            '-h', $host,
            '-P', $port,
            '-u', $username,
            $database,
        ];

        $line = implode(' ', array_map('escapeshellarg', $args)).' | gzip -c > '.escapeshellarg($out);

        $env = $_SERVER;
        $env['MYSQL_PWD'] = $password;

        $process = Process::fromShellCommandline($line, null, $env, null, 600);
        try {
            $process->mustRun();
        } catch (ProcessFailedException $e) {
            $this->error('Backup failed: '.$process->getErrorOutput().$e->getMessage());

            return self::FAILURE;
        }

        if (! is_file($out) || filesize($out) <= 0) {
            $this->error('Backup file missing or empty: '.$out);

            return self::FAILURE;
        }

        $this->info('Backup OK: '.$out.' ('.filesize($out).' bytes)');

        return self::SUCCESS;
    }

    private function which(string $bin): ?string
    {
        $paths = explode(PATH_SEPARATOR, (string) getenv('PATH'));
        foreach ($paths as $dir) {
            $full = $dir.DIRECTORY_SEPARATOR.$bin;
            if ($full !== '' && @is_executable($full)) {
                return $full;
            }
            if (PHP_OS_FAMILY === 'Windows') {
                foreach (['.exe', '.bat', ''] as $ext) {
                    $f = $full.$ext;
                    if ($f !== '' && @is_executable($f)) {
                        return $f;
                    }
                }
            }
        }

        return null;
    }
}
