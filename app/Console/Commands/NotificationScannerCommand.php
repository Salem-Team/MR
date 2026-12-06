<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Scans the project for CRUD/admin actions and reports whether they trigger notifications.
 * Use: php artisan notifications:scan
 */
class NotificationScannerCommand extends Command
{
    protected $signature = 'notifications:scan {--fix : Suggest fixes (output only)}';

    protected $description = 'Scan project for notification triggers and report missing ones';

    public function handle(): int
    {
        $this->info('Scanning for NotificationService usage...');

        $paths = [
            app_path('Http/Controllers'),
            app_path('Services'),
            app_path('Actions'),
        ];

        $found = [];
        $controllersWithoutNotify = [];

        foreach ($paths as $path) {
            if (! is_dir($path)) {
                continue;
            }
            $files = File::allFiles($path);
            foreach ($files as $file) {
                $rel = str_replace('\\', '/', $file->getRelativePathname());
                $content = $file->getContents();
                $hasNotify = str_contains($content, 'NotificationService::')
                    || str_contains($content, '->notify(')
                    || str_contains($content, 'SystemNotification');
                if ($hasNotify) {
                    $found[] = $rel;
                }
                if (str_ends_with($file->getFilename(), 'Controller.php') && ! $hasNotify) {
                    if (preg_match('/function\s+(store|update|destroy|approve|reject|create)\s*\(/i', $content)) {
                        $controllersWithoutNotify[] = $rel;
                    }
                }
            }
        }

        $this->table(
            ['File', 'Uses notifications'],
            array_map(fn ($f) => [$f, 'Yes'], $found)
        );
        if ($found === []) {
            $this->warn('No notification usage found in scanned paths.');
        }

        if ($controllersWithoutNotify !== []) {
            $this->newLine();
            $this->warn('Controllers with store/update/destroy/approve/reject but no NotificationService usage:');
            foreach ($controllersWithoutNotify as $c) {
                $this->line('  - '.$c);
            }
        }

        $this->newLine();
        $this->info('Scan complete. Add NotificationService::notify() or notifyUsersWithPermission() where needed.');

        return self::SUCCESS;
    }
}
