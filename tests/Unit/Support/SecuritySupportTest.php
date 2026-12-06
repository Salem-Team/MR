<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Security;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class SecuritySupportTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    public function test_allows_public_registration_is_false_in_production_regardless_of_config(): void
    {
        $this->app['env'] = 'production';
        Config::set('security.allow_public_registration', true);

        $this->assertFalse(Security::allowsPublicApiRegistration());
    }

    public function test_allows_public_registration_follows_config_when_not_production(): void
    {
        $this->app['env'] = 'testing';
        Config::set('security.allow_public_registration', true);

        $this->assertTrue(Security::allowsPublicApiRegistration());

        Config::set('security.allow_public_registration', false);
        $this->assertFalse(Security::allowsPublicApiRegistration());
    }

    public function test_force_api_login_rate_limit_always_true_in_production(): void
    {
        $this->app['env'] = 'production';
        Config::set('security.force_api_login_rate_limit', false);

        $this->assertTrue(Security::forceApiLoginRateLimit());
    }
}
