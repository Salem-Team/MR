<?php

namespace Tests\Unit\Models;

use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserSuperAdminNormalizationTest extends TestCase
{
    #[Test]
    public function normalized_superadmin_accepts_spaced_and_separated_variants(): void
    {
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('superadmin'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('super_admin'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('super-admin'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('Super Admin'));
        $this->assertTrue(User::normalizedRoleIndicatesSuperAdmin('  super  admin  '));
        $this->assertFalse(User::normalizedRoleIndicatesSuperAdmin('admin'));
        $this->assertFalse(User::normalizedRoleIndicatesSuperAdmin(''));
        $this->assertFalse(User::normalizedRoleIndicatesSuperAdmin(null));
    }
}
