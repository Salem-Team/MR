<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Client;
use App\Models\User;
use App\Support\Security\TenantResourceAccess;
use Tests\TestCase;

class TenantResourceAccessTest extends TestCase
{
    public function test_matching_non_null_tenants_allowed(): void
    {
        $user = User::factory()->make(['tenant_id' => 5]);
        $client = new Client(['tenant_id' => 5]);

        $this->assertTrue(TenantResourceAccess::userMayAccessClient($user, $client));
    }

    public function test_mismatching_non_null_tenants_denied(): void
    {
        $user = User::factory()->make(['tenant_id' => 5]);
        $client = new Client(['tenant_id' => 9]);

        $this->assertFalse(TenantResourceAccess::userMayAccessClient($user, $client));
    }

    public function test_both_null_allowed(): void
    {
        $user = User::factory()->make(['tenant_id' => null]);
        $client = new Client(['tenant_id' => null]);

        $this->assertTrue(TenantResourceAccess::userMayAccessClient($user, $client));
    }

    public function test_user_without_tenant_cannot_access_tenant_client(): void
    {
        $user = User::factory()->make(['tenant_id' => null]);
        $client = new Client(['tenant_id' => 3]);

        $this->assertFalse(TenantResourceAccess::userMayAccessClient($user, $client));
    }
}
