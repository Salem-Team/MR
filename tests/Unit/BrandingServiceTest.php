<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Branding\BrandingService;
use Tests\TestCase;

class BrandingServiceTest extends TestCase
{
    public function test_returns_neutral_defaults_without_rootk(): void
    {
        // Isolate from project .env APP_NAME for this assertion
        foreach (['ROOTK_TENANT_DISPLAY_NAME', 'BRAND_WEBSITE_TITLE', 'APP_NAME'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        $service = new BrandingService;
        $branding = $service->get();

        $this->assertNotSame('', $branding['displayName']);
        $this->assertNotSame('', $branding['displayNameAr']);
        $this->assertArrayHasKey('primary_color', $branding['colors']);
        $this->assertStringStartsWith('#', $branding['colors']['primary_color']);
        $this->assertArrayHasKey('exportPrefix', $branding);
    }

    public function test_env_override_display_name(): void
    {
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Acme Corp';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Acme Corp';
        putenv('ROOTK_TENANT_DISPLAY_NAME=Acme Corp');

        $service = new BrandingService;
        $this->assertSame('Acme Corp', $service->get()['displayName']);

        putenv('ROOTK_TENANT_DISPLAY_NAME');
        unset($_ENV['ROOTK_TENANT_DISPLAY_NAME'], $_SERVER['ROOTK_TENANT_DISPLAY_NAME']);
    }

    public function test_frontend_payload_shape(): void
    {
        $payload = (new BrandingService)->toFrontend();

        foreach ([
            'displayName', 'displayNameAr', 'shortName',
            'logoLightUrl', 'logoDarkUrl', 'faviconUrl',
            'colors', 'websiteTitle', 'websiteDescription',
            'exportPrefix', 'mobileAppName', 'domain', 'releaseVersion',
        ] as $key) {
            $this->assertArrayHasKey($key, $payload);
        }
    }
}
