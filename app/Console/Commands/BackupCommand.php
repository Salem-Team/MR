<?php

namespace App\Console\Commands;

use App\Support\PgDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Production readiness: automated backup of database, config, and media.
 * Run daily/weekly via scheduler. Backups stored in storage/app/backups (or BACKUP_PATH).
 */
class BackupCommand extends Command
{
    protected $signature = 'backup:run
                            {--db : Backup database only}
                            {--config : Backup .env and config only}
                            {--media : Backup storage/app (media) only}
                            {--all : Backup all (default)}
                            {--retain-days= : Keep backups for N days (default from config)}';

    protected $description = 'Create backup of database, config, and/or media files';

    public function handle(): int
    {
        $backupDb = $this->option('db') || $this->option('all');
        $backupConfig = $this->option('config') || $this->option('all');
        $backupMedia = $this->option('media') || $this->option('all');

        if (! $backupDb && ! $backupConfig && ! $backupMedia) {
            $backupDb = $backupConfig = $backupMedia = true;
        }

        $basePath = config('backup.path', storage_path('app/backups'));
        $date = now()->format('Y-m-d_H-i-s');
        $dir = $basePath.DIRECTORY_SEPARATOR.$date;
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $ok = true;

        if ($backupDb) {
            $this->info('Backing up database...');
            if (! $this->backupDatabase($dir)) {
                $this->error('Database backup failed.');
                $ok = false;
            }
        }

        if ($backupConfig) {
            $this->info('Backing up config...');
            if (! $this->backupConfig($dir)) {
                $this->warn('Config backup skipped or failed.');
            }
        }

        if ($backupMedia) {
            $this->info('Backing up media (storage/app)...');
            if (! $this->backupMedia($dir)) {
                $this->warn('Media backup skipped or failed.');
            }
        }

        $retainDays = (int) ($this->option('retain-days') ?: config('backup.retain_days', 14));
        if ($retainDays > 0) {
            $this->pruneOldBackups($basePath, $retainDays);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function backupDatabase(string $dir): bool
    {
        $connection = config('database.default');

        if ($connection === 'sqlite') {
            $path = config('database.connections.sqlite.database');
            if ($path === ':memory:') {
                $this->warn('SQLite in-memory cannot be backed up.');

                return false;
            }
            if (! file_exists($path)) {
                return false;
            }
            $dest = $dir.DIRECTORY_SEPARATOR.'database.sqlite';

            return @copy($path, $dest);
        }

        if (in_array($connection, ['mysql', 'mariadb'], true)) {
            $db = config('database.connections.'.$connection.'.database');
            $user = config('database.connections.'.$connection.'.username');
            $pass = config('database.connections.'.$connection.'.password');
            $host = config('database.connections.'.$connection.'.host', '127.0.0.1');
            $port = config('database.connections.'.$connection.'.port', 3306);
            $dumpPath = $dir.DIRECTORY_SEPARATOR.'database.sql';
            $passArg = $pass ? ' -p'.escapeshellarg($pass) : '';
            $cmd = sprintf(
                'mysqldump -h %s -P %s -u %s%s %s > %s',
                escapeshellarg($host),
                $port,
                escapeshellarg($user),
                $passArg,
                escapeshellarg($db),
                escapeshellarg($dumpPath)
            );
            exec($cmd, $out, $code);

            return $code === 0 && file_exists($dumpPath);
        }

        if ($connection === 'pgsql') {
            if ($error = PgDump::run(config('database.connections.pgsql'), $dir.DIRECTORY_SEPARATOR.'database.sql')) {
                $this->error($error);

                return false;
            }

            return true;
        }

        $this->warn('Unsupported database driver for backup: '.$connection);

        return false;
    }

    private function backupConfig(string $dir): bool
    {
        $envPath = base_path('.env');
        if (file_exists($envPath)) {
            @copy($envPath, $dir.DIRECTORY_SEPARATOR.'.env');
        }
        $configDir = $dir.DIRECTORY_SEPARATOR.'config';
        if (! File::isDirectory($configDir)) {
            File::makeDirectory($configDir, 0755, true);
        }
        $src = config_path();
        foreach (File::files($src) as $file) {
            @copy($file->getPathname(), $configDir.DIRECTORY_SEPARATOR.$file->getFilename());
        }

        return true;
    }

    private function backupMedia(string $dir): bool
    {
        $appPath = storage_path('app');
        if (! File::isDirectory($appPath)) {
            return true;
        }
        $dest = $dir.DIRECTORY_SEPARATOR.'storage_app';
        // The backups live inside storage/app: copying them too would copy the backup into itself.
        $backups = realpath((string) config('backup.path', storage_path('app/backups')));
        File::ensureDirectoryExists($dest);
        foreach (File::directories($appPath) as $source) {
            if (realpath($source) !== $backups) {
                File::copyDirectory($source, $dest.DIRECTORY_SEPARATOR.basename($source));
            }
        }
        foreach (File::files($appPath, true) as $file) {
            File::copy($file->getPathname(), $dest.DIRECTORY_SEPARATOR.$file->getFilename());
        }

        return true;
    }

    private function pruneOldBackups(string $basePath, int $retainDays): void
    {
        if (! File::isDirectory($basePath)) {
            return;
        }
        $cutoff = now()->subDays($retainDays);
        foreach (File::directories($basePath) as $subdir) {
            $name = basename($subdir);
            if (preg_match('/^\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}$/', $name)) {
                $dt = \DateTime::createFromFormat('Y-m-d_H-i-s', $name);
                if ($dt && $dt < $cutoff) {
                    File::deleteDirectory($subdir);
                    $this->info('Pruned old backup: '.$name);
                }
            }
        }
    }
}
