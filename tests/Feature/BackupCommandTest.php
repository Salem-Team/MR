<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    public function test_media_backup_does_not_copy_the_backups_into_itself(): void
    {
        $original = $this->app->storagePath();
        $storage = sys_get_temp_dir().'/backup-test-'.uniqid();
        File::ensureDirectoryExists("$storage/app/public/logos");
        File::ensureDirectoryExists("$storage/app/backups/older");
        File::put("$storage/app/public/logos/a.png", 'x');
        File::put("$storage/app/backups/older/dump.sql", 'x');

        try {
            $this->app->useStoragePath($storage);
            config(['backup.path' => "$storage/app/backups"]);

            $this->artisan('backup:run --media')->assertSuccessful();

            $copy = collect(File::directories("$storage/app/backups"))->first(fn ($dir) => basename($dir) !== 'older').'/storage_app';
            $this->assertFileExists("$copy/public/logos/a.png");
            $this->assertDirectoryDoesNotExist("$copy/backups");
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($storage);
        }
    }
}
