<?php

namespace Tests\Feature;

use App\Models\SiteService;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Public /services hub must mirror active admin site_services (slug + icon).
 */
class PublicSiteServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('site_services')) {
            $this->markTestSkipped('site_services table missing');
        }
    }

    #[Test]
    public function public_services_index_lists_active_services_with_slug_and_icon(): void
    {
        SiteService::query()->delete();

        SiteService::create([
            'title' => 'إعداد القوائم المالية',
            'description' => 'وصف تجريبي',
            'icon' => 'tabler-report-money',
            'category' => 'accounting',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        SiteService::create([
            'title' => 'مراجعة الحسابات',
            'description' => 'وصف تجريبي',
            'icon' => 'tabler-search',
            'category' => 'audit',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        SiteService::create([
            'title' => 'خدمة مخفية',
            'description' => 'لا تظهر',
            'icon' => 'tabler-eye-off',
            'sort_order' => 9,
            'is_active' => false,
        ]);

        $response = $this->get('/services');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Public/SiteServicesIndex')
            ->has('services', 2)
            ->where('services.0.slug', 'financial-statements')
            ->where('services.0.icon', 'tabler-report-money')
            ->where('services.1.slug', 'audit')
            ->where('services.1.icon', 'tabler-search')
        );
    }

    #[Test]
    public function public_service_show_page_works_and_missing_slug_404s(): void
    {
        SiteService::query()->delete();

        $service = SiteService::create([
            'title' => 'الإقرارات الضريبية',
            'description' => 'وصف',
            'icon' => 'tabler-file-invoice',
            'category' => 'tax',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $this->assertSame('tax-returns', $service->fresh()->slug);

        $this->get('/services/tax-returns')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/SiteServiceShow')
                ->where('service.slug', 'tax-returns')
                ->where('service.icon', 'tabler-file-invoice')
            );

        $this->get('/services/does-not-exist-xyz')->assertNotFound();
    }

    #[Test]
    public function services_route_is_public_and_not_auth_redirect(): void
    {
        $response = $this->get('/services');

        $response->assertOk();
        $this->assertFalse(
            str_contains((string) $response->headers->get('Location'), '/login'),
            '/services must not redirect guests to login'
        );
    }

    #[Test]
    public function ensure_command_backfills_missing_slugs(): void
    {
        SiteService::query()->delete();

        // Bypass model events to simulate legacy null-slug rows
        $id = SiteService::query()->insertGetId([
            'title' => 'تأسيس الشركات',
            'slug' => null,
            'description' => 'وصف',
            'icon' => 'tabler-building-store',
            'category' => 'incorporation',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('site-services:ensure')->assertSuccessful();

        $this->assertDatabaseHas('site_services', [
            'id' => $id,
            'slug' => 'company-incorporation',
        ]);

        $response = $this->get('/services');
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Public/SiteServicesIndex')
            ->has('services')
            ->where('services', fn ($services) => collect($services)->contains(
                fn ($s) => ($s['slug'] ?? null) === 'company-incorporation'
            ))
        );
    }
}