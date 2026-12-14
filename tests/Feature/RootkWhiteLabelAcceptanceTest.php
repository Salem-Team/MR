<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Branding\BrandingService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RootkWhiteLabelAcceptanceTest extends TestCase
{
    private string $brandingJsonPath;

    private string $tenantEnvPath;

    private string $runtimeConfigPath;

    /** @var array<string, string> محتوى ملفات .rootk الحقيقية قبل التيست */
    private array $originals = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->brandingJsonPath = base_path('.rootk/branding.json');
        $this->tenantEnvPath = base_path('.rootk/tenant.env');
        $this->runtimeConfigPath = base_path('.rootk/runtime-config.json');
        foreach ([$this->brandingJsonPath, $this->tenantEnvPath, $this->runtimeConfigPath] as $path) {
            if (is_file($path)) {
                $this->originals[$path] = (string) file_get_contents($path);
            }
        }
    }

    protected function tearDown(): void
    {
        foreach ([$this->brandingJsonPath, $this->tenantEnvPath, $this->runtimeConfigPath] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
            if (isset($this->originals[$path])) {
                file_put_contents($path, $this->originals[$path]);
            }
        }
        // Clear injected env leftovers from hydrate
        foreach ([
            'ROOTK_TENANT_DISPLAY_NAME',
            'ROOTK_TENANT_DISPLAY_NAME_AR',
            'ROOTK_TENANT_LOGO_URL',
            'ROOTK_TENANT_PRIMARY_COLOR',
            'ROOTK_TENANT_BRAND_COLORS',
            'BRAND_EXPORT_PREFIX',
            'BRAND_WEBSITE_TITLE',
            'APP_NAME',
        ] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
        parent::tearDown();
    }

    public function test_manifest_exists_and_runtime_type_is_laravel(): void
    {
        $path = base_path('.rootk/manifest.json');
        $this->assertFileExists($path);
        $data = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($data);
        $this->assertSame('laravel', $data['runtimeType'] ?? null);
        $this->assertIsArray($data['branding']['variables'] ?? null);
        $this->assertNotEmpty($data['branding']['variables']);
        foreach ($data['branding']['variables'] as $var) {
            $this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', (string) ($var['default'] ?? ''));
        }
    }

    public function test_app_blade_contains_rootk_branding_markers(): void
    {
        $blade = file_get_contents(resource_path('views/app.blade.php'));
        $this->assertStringContainsString('ROOTK_TENANT_BRANDING_START', $blade);
        $this->assertStringContainsString('ROOTK_TENANT_BRANDING_END', $blade);
    }

    public function test_rootk_branding_json_is_read_at_boot(): void
    {
        foreach ([
            'ROOTK_TENANT_DISPLAY_NAME', 'ROOTK_TENANT_DISPLAY_NAME_AR',
            'ROOTK_TENANT_LOGO_URL', 'ROOTK_TENANT_PRIMARY_COLOR',
            'BRAND_WEBSITE_TITLE', 'APP_NAME', 'BRAND_LOGO_LIGHT',
            'BRAND_PRIMARY_COLOR',
        ] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        File::ensureDirectoryExists(dirname($this->brandingJsonPath));
        File::put($this->brandingJsonPath, json_encode([
            'company' => ['name' => 'Acme Corp', 'nameAr' => 'شركة أكمي'],
            'logos' => ['light' => 'https://cdn.example.com/acme.png', 'dark' => 'https://cdn.example.com/acme-dark.png', 'favicon' => '/favicon.ico'],
            'colors' => ['primary' => '#e11d48', 'secondary' => '#111827', 'accent' => '#f59e0b'],
            'seo' => ['title' => 'Acme Portal', 'description' => 'Acme description'],
            'domain' => 'acme.example.com',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $service = new BrandingService;
        $b = $service->get();

        $this->assertSame('Acme Corp', $b['displayName']);
        $this->assertSame('شركة أكمي', $b['displayNameAr']);
        $this->assertSame('https://cdn.example.com/acme.png', $b['logoLightUrl']);
        $this->assertSame('#e11d48', strtolower($b['colors']['primary_color']));
        $this->assertSame('acme.example.com', $b['domain']);
        $this->assertSame('Acme Portal', $b['websiteTitle']);
    }

    public function test_rootk_json_is_not_masked_by_stale_generic_app_name(): void
    {
        File::ensureDirectoryExists(dirname($this->brandingJsonPath));
        File::put($this->brandingJsonPath, json_encode([
            'company' => ['name' => 'Runtime Tenant'],
            'logos' => ['light' => 'https://cdn.example.com/runtime.png'],
        ], JSON_UNESCAPED_SLASHES));

        putenv('APP_NAME=Stale Local Name');
        $_ENV['APP_NAME'] = 'Stale Local Name';
        $_SERVER['APP_NAME'] = 'Stale Local Name';
        // .env المحلي للمطوّر يحدد لوجو/عنوان وله أولوية على branding.json
        foreach (['ROOTK_TENANT_DISPLAY_NAME', 'BRAND_WEBSITE_TITLE', 'BRAND_LOGO_LIGHT', 'BRAND_LOGO_DARK'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        $branding = (new BrandingService)->get();

        $this->assertSame('Runtime Tenant', $branding['displayName']);
        $this->assertSame('Runtime Tenant', $branding['displayNameAr']);
        $this->assertSame('https://cdn.example.com/runtime.png', $branding['logoDarkUrl']);
    }

    public function test_runtime_config_variables_are_read(): void
    {
        File::ensureDirectoryExists(dirname($this->runtimeConfigPath));
        File::put($this->runtimeConfigPath, json_encode([
            'domain' => 'runtime.example.com',
            'runtimeVariables' => [
                ['name' => 'ROOTK_TENANT_DISPLAY_NAME', 'value' => 'Runtime Config Tenant'],
                ['name' => 'ROOTK_TENANT_PRIMARY_COLOR', 'value' => '#123456'],
            ],
        ], JSON_UNESCAPED_SLASHES));
        foreach (['ROOTK_TENANT_DISPLAY_NAME', 'ROOTK_TENANT_PRIMARY_COLOR', 'BRAND_WEBSITE_TITLE'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        $branding = (new BrandingService)->get();

        $this->assertSame('Runtime Config Tenant', $branding['displayName']);
        $this->assertSame('#123456', $branding['colors']['primary_color']);
        $this->assertSame('runtime.example.com', $branding['domain']);
    }

    public function test_tenant_env_overrides_display_name_and_colors(): void
    {
        File::ensureDirectoryExists(dirname($this->tenantEnvPath));
        File::put($this->tenantEnvPath, implode("\n", [
            'ROOTK_TENANT_DISPLAY_NAME="Env Tenant"',
            'ROOTK_TENANT_DISPLAY_NAME_AR="مستأجر البيئة"',
            'ROOTK_TENANT_LOGO_URL=https://cdn.example.com/env-logo.png',
            'ROOTK_TENANT_PRIMARY_COLOR=#22c55e',
            'ROOTK_TENANT_BRAND_COLORS=[{"name":"accent_color","value":"#a855f7"}]',
            'BRAND_EXPORT_PREFIX=ENVX',
        ])."\n");

        // Ensure process env does not already set these so hydrate can apply
        foreach ([
            'ROOTK_TENANT_DISPLAY_NAME',
            'ROOTK_TENANT_DISPLAY_NAME_AR',
            'ROOTK_TENANT_LOGO_URL',
            'ROOTK_TENANT_PRIMARY_COLOR',
            'ROOTK_TENANT_BRAND_COLORS',
            'BRAND_EXPORT_PREFIX',
            'APP_NAME',
            'BRAND_WEBSITE_TITLE',
        ] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        $service = new BrandingService;
        $b = $service->get();

        $this->assertSame('Env Tenant', $b['displayName']);
        $this->assertSame('مستأجر البيئة', $b['displayNameAr']);
        $this->assertSame('https://cdn.example.com/env-logo.png', $b['logoLightUrl']);
        $this->assertSame('#22c55e', strtolower($b['colors']['primary_color']));
        $this->assertSame('#a855f7', strtolower($b['colors']['accent_color']));
        $this->assertSame('ENVX', $b['exportPrefix']);
        $this->assertStringContainsString('ENVX_', $service->exportFilename('report', 'pdf'));
    }

    public function test_tenant_env_wins_over_stale_process_branding_after_sync(): void
    {
        putenv('ROOTK_TENANT_DISPLAY_NAME=Stale Process Tenant');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Stale Process Tenant';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Stale Process Tenant';
        File::ensureDirectoryExists(dirname($this->tenantEnvPath));
        File::put($this->tenantEnvPath, "ROOTK_TENANT_DISPLAY_NAME=Fresh Synced Tenant\n");

        $this->assertSame('Fresh Synced Tenant', (new BrandingService)->get()['displayName']);
    }

    public function test_same_service_refreshes_when_rootk_runtime_file_changes(): void
    {
        foreach (['ROOTK_TENANT_DISPLAY_NAME', 'APP_NAME', 'BRAND_WEBSITE_TITLE'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
        File::ensureDirectoryExists(dirname($this->tenantEnvPath));
        File::put($this->tenantEnvPath, "ROOTK_TENANT_DISPLAY_NAME=First Tenant\n");

        $service = new BrandingService;
        $this->assertSame('First Tenant', $service->get()['displayName']);

        File::put($this->tenantEnvPath, "ROOTK_TENANT_DISPLAY_NAME=Second Tenant\n");

        $this->assertSame('Second Tenant', $service->get()['displayName']);
    }

    public function test_web_manifest_uses_branding(): void
    {
        putenv('ROOTK_TENANT_DISPLAY_NAME=Manifest Tenant');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Manifest Tenant';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Manifest Tenant';
        putenv('ROOTK_TENANT_DISPLAY_NAME_AR=مانيفست');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'مانيفست';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'مانيفست';

        app(BrandingService::class)->bustCache();

        $response = $this->get('/branding/manifest.webmanifest');
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/manifest+json; charset=UTF-8');
        $json = $response->json();
        $this->assertNotEmpty($json['name'] ?? null);
        $this->assertArrayHasKey('theme_color', $json);
        $this->assertArrayHasKey('icons', $json);
    }

    public function test_css_variables_block_contains_brand_tokens(): void
    {
        $css = (new BrandingService)->cssVariablesBlock();
        $this->assertStringContainsString('--brand-primary:', $css);
        $this->assertStringContainsString('--ds-brand-primary:', $css);
    }

    public function test_dynamic_lang_branding_keys(): void
    {
        putenv('ROOTK_TENANT_DISPLAY_NAME=Lang Tenant');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Lang Tenant';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Lang Tenant';
        putenv('ROOTK_TENANT_DISPLAY_NAME_AR=مستأجر الترجمة');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'مستأجر الترجمة';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'مستأجر الترجمة';
        foreach (['APP_NAME', 'BRAND_WEBSITE_TITLE'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        $service = new BrandingService;
        $resolved = $service->get();
        $this->assertSame('Lang Tenant', $resolved['displayName']);

        \Illuminate\Support\Facades\Lang::addLines([
            'branding.company_name' => $resolved['displayName'],
        ], 'en');
        \Illuminate\Support\Facades\Lang::addLines([
            'branding.company_name' => $resolved['displayNameAr'],
        ], 'ar');

        $this->assertSame('Lang Tenant', __('branding.company_name', [], 'en'));
        $this->assertSame('مستأجر الترجمة', __('branding.company_name', [], 'ar'));
    }

    public function test_login_page_reflects_rootk_display_name(): void
    {
        putenv('ROOTK_TENANT_DISPLAY_NAME=Login Brand Co');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Login Brand Co';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Login Brand Co';
        putenv('ROOTK_TENANT_DISPLAY_NAME_AR=شركة تسجيل الدخول');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'شركة تسجيل الدخول';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME_AR'] = 'شركة تسجيل الدخول';
        foreach (['APP_NAME', 'BRAND_WEBSITE_TITLE'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        app(BrandingService::class)->bustCache();

        $response = $this->get('/login');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Auth/Login')
            ->where('branding.displayName', 'Login Brand Co')
            ->where('branding.displayNameAr', 'شركة تسجيل الدخول')
        );
    }

    public function test_error_page_uses_branding_props(): void
    {
        putenv('ROOTK_TENANT_DISPLAY_NAME=Error Brand');
        $_ENV['ROOTK_TENANT_DISPLAY_NAME'] = 'Error Brand';
        $_SERVER['ROOTK_TENANT_DISPLAY_NAME'] = 'Error Brand';
        app(BrandingService::class)->bustCache();

        $response = $this->get('/errors/unified?type=resource_not_found');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('errors/UnifiedErrorPage')
            ->where('branding.displayName', 'Error Brand')
        );
    }

    public function test_vue_surfaces_have_no_hardcoded_dar_elkhebra_product_name(): void
    {
        $roots = [
            resource_path('js/Pages'),
            resource_path('js/layouts'),
            resource_path('js/composables'),
            resource_path('js/components'),
            resource_path('js/views'),
            resource_path('views'),
            database_path('seeders'),
        ];
        $hits = [];
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $name = $file->getFilename();
                if (! preg_match('/\.(vue|php|ts|js|blade\.php)$/', $name) && ! str_ends_with($name, '.blade.php')) {
                    continue;
                }
                $contents = (string) file_get_contents($file->getPathname());
                // منتج المستأجر ممنوع تثبيته؛ رصيد المطوّر ROOTK في الفوتر مسموح (white-label للمنتج وليس للمطوّر).
                if (preg_match('/دار الخبرة|dar[ -]?elkhebra|vuexy|pixinvent|envato|theme.?selection/i', $contents)) {
                    $hits[] = $file->getPathname();
                }
                if (preg_match('/themeConfig\.app\.(title|logo)/', $contents) && ! str_contains($file->getPathname(), '/app.js')) {
                    $hits[] = $file->getPathname().' [themeConfig.app.*]';
                }
            }
        }
        $this->assertSame([], $hits, 'Hardcoded product/developer brand or themeConfig brand chrome found in user-facing surfaces');
    }

    public function test_frontend_boot_prefers_runtime_branding_for_title_and_colors(): void
    {
        $source = (string) file_get_contents(resource_path('js/main.js'));

        $this->assertStringContainsString('window.__crmAppName = brandName', $source);
        $this->assertStringContainsString('applyBrandingToDom(tenantBranding.colors)', $source);
        $this->assertStringContainsString('syncBrandingDom(pageProps)', $source);
        $this->assertStringContainsString('syncVuetifyBranding(pageProps)', $source);
        $this->assertStringNotContainsString('import.meta.env.VITE_APP_NAME', $source,
            'Build-time tenant names must never be embedded in the production bundle.');
    }

    public function test_installer_never_builds_config_cache(): void
    {
        $source = (string) file_get_contents(app_path('Console/Commands/RootkInstallCommand.php'));

        $this->assertStringNotContainsString("Artisan::call('config:cache'", $source);
        $this->assertStringContainsString("'config:clear'", $source);
    }

    public function test_export_templates_do_not_read_cached_brand_color_config(): void
    {
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $contents = (string) file_get_contents($file->getPathname());
                if (str_contains($contents, "config('export.primary_hex")) {
                    $hits[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $hits, 'Export templates must resolve tenant colors through BrandingService.');
    }

    public function test_no_accounting_schema_lock_in_default_config(): void
    {
        $types = config('seo.organization_schema_types', []);
        $this->assertIsArray($types);
        $this->assertNotContains('AccountingService', $types);
        $this->assertContains('Organization', $types);
    }
}
