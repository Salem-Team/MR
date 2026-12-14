<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * غياب public/storage يعيد كل الملفات المرفوعة 404؛ فالأمر يجب أن ينشئ الرابط،
 * ويصلح الرابط المعطوب، ويمرّ بسلام إن كان سليماً، ويفشل في ‎--check‎ إن كان ناقصاً.
 */
final class EnsureStorageLinkCommandTest extends TestCase
{
    private string $link;

    private string $target;

    protected function setUp(): void
    {
        parent::setUp();

        $base = storage_path('framework/testing/storage-link');
        $this->link = $base.'/link';
        $this->target = $base.'/target';

        $this->cleanup();
        config(['filesystems.links' => [$this->link => $this->target]]);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        if (is_link($this->link) || is_file($this->link)) {
            @unlink($this->link);
        }
        File::deleteDirectory(dirname($this->link));
    }

    /** ويندوز بدون Developer Mode يمنع إنشاء الروابط. */
    private function requireSymlinks(): void
    {
        $probe = storage_path('framework/testing/symlink-probe');
        @unlink($probe);

        if (! @symlink(__FILE__, $probe)) {
            $this->markTestSkipped('This machine cannot create symlinks.');
        }

        @unlink($probe);
    }

    public function test_check_fails_when_link_is_missing(): void
    {
        $this->artisan('storage:ensure-link --check')->assertFailed();
        $this->assertFalse(is_link($this->link));
    }

    public function test_it_creates_the_link_and_target_directory(): void
    {
        $this->requireSymlinks();

        $this->artisan('storage:ensure-link')->assertSuccessful();

        $this->assertDirectoryExists($this->target);
        $this->assertTrue(is_link($this->link));
        $this->assertSame(realpath($this->target), readlink($this->link));

        // idempotent: تشغيل ثانٍ لا يفشل ولا يغيّر شيئاً
        $this->artisan('storage:ensure-link')->assertSuccessful();
        $this->artisan('storage:ensure-link --check')->assertSuccessful();
    }

    public function test_it_repairs_a_link_pointing_elsewhere(): void
    {
        $this->requireSymlinks();

        File::ensureDirectoryExists($this->target);
        File::ensureDirectoryExists(dirname($this->link));
        symlink($this->target.'-stale', $this->link);

        $this->artisan('storage:ensure-link --check')->assertFailed();
        $this->artisan('storage:ensure-link')->assertSuccessful();

        $this->assertSame(realpath($this->target), readlink($this->link));
    }
}
