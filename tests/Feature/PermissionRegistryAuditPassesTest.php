<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Fails when any PHP/Vue/config-referenced permission slug is missing from permissions_modules.php.
 * Keeps RBAC drift visible via `php artisan test` (no separate CI step required).
 */
#[Group('rbac')]
class PermissionRegistryAuditPassesTest extends TestCase
{
    #[Test]
    public function permissions_audit_code_exits_zero(): void
    {
        $exit = Artisan::call('permissions:audit-code');
        $this->assertSame(0, $exit, trim(Artisan::output()));
    }
}
