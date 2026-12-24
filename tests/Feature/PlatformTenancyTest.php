<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ForceRequestHostForUrls;
use App\Http\Middleware\Platform\GuardTenantHost;
use App\Models\Platform\PlatformAdmin;
use App\Models\Platform\PlatformTenant;
use App\Models\User;
use App\Services\Platform\TenantProvisioner;
use App\Support\Documents\BoqContractTemplate;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Platform\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * A closed tenant is resolved without switching the database, which is what lets these run on the shared in-memory one.
 */
class PlatformTenancyTest extends TestCase
{
    private const ADMIN = 'http://admin.rootk.test';

    private string $registry;

    protected function setUp(): void
    {
        $this->registry = tempnam(sys_get_temp_dir(), 'platform');
        foreach ($this->env() as $key => $value) {
            $_SERVER[$key] = $value;
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        Tenancy::bootForHost('localhost');
        Tenancy::deactivate();
        parent::tearDown();
        foreach (array_keys($this->env()) as $key) {
            unset($_SERVER[$key]);
        }
        unlink($this->registry);
    }

    /** @return array<string, string> */
    private function env(): array
    {
        return ['PLATFORM_ADMIN_DOMAIN' => 'admin.rootk.test', 'PLATFORM_APEX' => 'rootk.test', 'PLATFORM_DB_DATABASE' => $this->registry];
    }

    /** @param  array<string, mixed>  $attributes */
    private function tenant(array $attributes = []): PlatformTenant
    {
        return PlatformTenant::query()->create($attributes + [
            'name' => 'Acme', 'slug' => 'acme', 'database' => 'unused', 'modules' => ['crm', 'work'], 'plan' => 'lifetime',
            'starts_at' => '2026-01-01', 'status' => 'suspended', 'primary_color' => '#112233', 'secondary_color' => '#FFEE00', 'accent_color' => '#445566', 'owner_name' => 'O', 'owner_email' => 'o@x.test',
        ]);
    }

    private function admin(bool $mustChange = false): PlatformAdmin
    {
        return PlatformAdmin::query()->create(['name' => 'A', 'email' => 'admin@crm.com', 'password' => 'password', 'must_change_password' => $mustChange]);
    }

    public function test_host_decides_the_company(): void
    {
        $this->tenant(['domain' => 'acme.com']);

        foreach (['acme.rootk.test', 'ACME.com', 'www.acme.com'] as $host) {
            Tenancy::bootForHost($host);
            $this->assertSame('acme', Tenancy::current()?->slug, $host);
            Tenancy::deactivate();
        }
        foreach (['other.rootk.test' => 'unknown', 'evil-acme.com' => 'unknown', 'x.acme.rootk.test' => 'unknown', 'localhost' => 'default', 'admin.rootk.test' => 'platform'] as $host => $type) {
            Tenancy::bootForHost($host);
            $this->assertSame([$type, null], [Tenancy::hostType(), Tenancy::current()], $host);
        }
    }

    public function test_modules_outside_the_subscription_are_denied_even_to_a_superadmin(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $this->assertTrue($superadmin->hasPermission('finance.invoices.view'));

        $this->tenant();
        Tenancy::bootForHost('acme.rootk.test');

        $this->assertFalse($superadmin->hasPermission('finance.invoices.view'));
        $this->assertFalse($superadmin->can('finance.invoices.view'));
        $this->assertTrue($superadmin->hasPermission('leads.view'));
        $this->assertTrue($superadmin->hasPermission('hr.employees.view'), 'users are managed even without the HR module');

        foreach (['finance/invoices' => true, 'hr/attendance' => true, 'autonomous-system' => true, 'api/internal/sync' => true,
            'work/projects' => false, 'hr/employees/5' => false, 'dashboard' => false, 'financeX' => false] as $path => $denied) {
            $this->assertSame($denied, Tenancy::deniesPath($path), $path);
        }
        $this->assertSame(['crm', 'inventory', 'technical_office'], Tenancy::withRequired(['technical_office']));
    }

    public function test_a_tenant_never_inherits_the_original_company_details(): void
    {
        $original = [config('module_settings'), config('seo'), config('export')];
        $this->tenant(['name' => 'Acme Co', 'status' => 'active', 'database' => config('database.connections.'.config('database.default').'.database')]);
        Tenancy::bootForHost('acme.rootk.test');

        $seen = json_encode([config('module_settings'), config('seo'), branding()->get(), BoqContractTemplate::defaults(), config('export.company_name'), config('export.export_prefix')], JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/\bMR\b|mr-arch|ام ار|إم آر|0227252720|المقطم|رفعت|التجمع الخامس/u', $seen);
        $this->assertStringContainsString('Acme Co', BoqContractTemplate::defaults()['fields']['company_name']);
        $this->assertStringStartsWith('data:image/svg+xml', (string) PdfExportHelper::logoDataUri());
        $this->assertTrue(Tenancy::deniesPath('projects/5') === false && Tenancy::deniesPath('finance') === true);

        Tenancy::deactivate();
        $this->assertSame($original, [config('module_settings'), config('seo'), config('export')]);
        $this->assertStringContainsString('MR', BoqContractTemplate::defaults()['fields']['company_name']);
    }

    /** A new top-level page must be assigned to a module (or listed here as open to everyone) before tenants can reach it. */
    public function test_every_page_is_assigned_to_a_module(): void
    {
        $open = ['', '_boost', 'account', 'api', 'audit-logs', 'branches', 'branding', 'broadcasting', 'dashboard', 'dev', 'errors', 'exports', 'forgot-password', 'frontend-test',
            'health', 'login', 'logout', 'notifications', 'observability', 'ok', 'pages', 'permissions', 'ping', 'register', 'reset-password', 'robots.txt', 'roles', 'sanctum', 'signed',
            'sitemap.xml', 'storage', 'system', 'system-log', 'test-admin', 'two-factor-challenge', 'unauthorized', 'up', 'user', 'user-access', 'user-invites', 'user-profile', '{fallbackPlaceholder}', '{any}'];
        $covered = array_map(fn (string $p) => strtok($p, '/'), array_keys(Tenancy::pathRules()));
        $all = array_unique(array_map(fn ($r) => explode('/', trim($r->uri(), '/'))[0], Route::getRoutes()->getRoutes()));

        $this->assertSame([], array_values(array_diff($all, $open, $covered, ['tenants', 'password'])));
    }

    public function test_subscription_dates(): void
    {
        $this->travelTo('2026-02-10');
        $this->assertSame('2026-02-27', PlatformTenant::endDate(CarbonImmutable::parse('2026-01-31'), 1)->toDateString());

        $tenant = $this->tenant(['status' => 'active', 'plan' => 'monthly', 'months' => 1, 'ends_at' => '2026-02-10']);
        $this->assertTrue(Tenancy::isOpen($tenant), 'the last paid day is still open');

        $tenant->renew('custom', 5);
        $this->assertSame('2026-07-10', $tenant->ends_at->toDateString(), 'an early renewal keeps the paid days');

        $this->travelTo('2026-08-01');
        $this->assertFalse(Tenancy::isOpen($tenant));
        $tenant->renew('yearly', null);
        $this->assertSame('2027-07-31', $tenant->ends_at->toDateString());
        $tenant->renew('lifetime', null);
        $this->assertNull($tenant->ends_at);
    }

    public function test_closed_and_unknown_hosts_never_reach_the_app(): void
    {
        $this->tenant();
        $this->tenant(['slug' => 'late', 'database' => 'unused2', 'status' => 'active', 'plan' => 'monthly', 'ends_at' => '2026-01-31']);

        foreach (['acme' => 403, 'late' => 402, 'nobody' => 404] as $slug => $status) {
            Tenancy::bootForHost("$slug.rootk.test");
            $this->get('/login')->assertStatus($status);
            Tenancy::deactivate();
        }
    }

    public function test_an_interrupted_setup_is_finished_later(): void
    {
        $this->tenant(['slug' => 'running', 'database' => 'running', 'status' => 'provisioning']);
        $this->tenant(['slug' => 'stuck', 'status' => 'provisioning'])->forceFill(['updated_at' => now()->subMinutes(11)])->saveQuietly();
        $this->mock(TenantProvisioner::class, function (MockInterface $mock): void {
            $mock->shouldReceive('provision')->once()->withArgs(fn (PlatformTenant $tenant) => $tenant->slug === 'stuck')->andReturnTrue();
        });

        $this->artisan('tenants:schedule')->assertSuccessful();
    }

    public function test_panel_shows_logos_but_no_other_upload(): void
    {
        $storage = sys_get_temp_dir().'/panel-logo-'.uniqid();
        File::ensureDirectoryExists("$storage/app/public/tenant-brands/acme");
        File::put("$storage/app/public/tenant-brands/acme/logo.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        File::put("$storage/app/public/private.png", 'x');
        $original = $this->app->storagePath();
        $this->app->useStoragePath($storage);

        try {
            Tenancy::bootForHost('admin.rootk.test');
            $status = function (string $path): int {
                try {
                    return (new GuardTenantHost)->handle(Request::create(self::ADMIN.$path), fn () => response('', 418))->getStatusCode();
                } catch (HttpException $e) {
                    return $e->getStatusCode();
                }
            };
            $this->assertSame(200, $status('/storage/tenant-brands/acme/logo.png'));
            $this->assertSame('image/png', (new GuardTenantHost)->handle(Request::create(self::ADMIN.'/storage/tenant-brands/acme/logo.png'), fn () => response(''))->headers->get('Content-Type'));
            $this->assertSame(404, $status('/storage/tenant-brands/../private.png'));
            $this->assertSame(418, $status('/storage/private.png'), 'left to the panel routes, which answer 404');
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($storage);
        }
    }

    /** The browser refuses scripts from the original company's domain, which left the live panel blank. */
    public function test_pages_load_their_files_from_their_own_host(): void
    {
        $this->tenant();
        foreach (['admin.rootk.test', 'acme.rootk.test'] as $host) {
            Tenancy::bootForHost($host);
            (new ForceRequestHostForUrls)->handle(Request::create("https://$host/login"), fn () => response(''));
            $this->assertSame("https://$host/build/a.js", asset('build/a.js'));
            Tenancy::deactivate();
        }
        URL::forceRootUrl(null);
        URL::forceScheme(null);
    }

    public function test_panel_needs_its_own_login_and_a_new_password(): void
    {
        $this->admin(mustChange: true);
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))->get(self::ADMIN.'/')->assertRedirect('/login');

        $this->post(self::ADMIN.'/login', ['email' => 'admin@crm.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post(self::ADMIN.'/login', ['email' => 'admin@crm.com', 'password' => 'password'])->assertRedirect('/');
        $this->get(self::ADMIN.'/tenants')->assertRedirect('/password');
        $this->put(self::ADMIN.'/password', ['current_password' => 'password', 'password' => 'Longer-pass-1', 'password_confirmation' => 'Longer-pass-1'])->assertRedirect('/tenants');
        $this->get(self::ADMIN.'/tenants')->assertOk();
        $this->get(self::ADMIN.'/dashboard')->assertNotFound();
        $this->get('http://localhost/tenants/create')->assertNotFound();
    }

    public function test_panel_creates_a_tenant(): void
    {
        Storage::fake('public');
        $this->partialMock(TenantProvisioner::class, fn (MockInterface $m) => $m->shouldReceive('startAfterResponse')->once());
        $this->actingAs($this->admin(), 'platform');
        $form = [
            'name' => 'Nile', 'slug' => 'nile', 'domain' => 'https://www.Nile.com/', 'primary_color' => '#112233', 'secondary_color' => '#FFEE00', 'accent_color' => '#445566', 'modules' => ['work'],
            'plan' => 'custom', 'months' => 5, 'starts_at' => '2026-01-31', 'logo' => UploadedFile::fake()->image('logo.png'),
            'owner_name' => 'Owner', 'owner_email' => 'owner@nile.com', 'owner_password' => 'secret-pass',
        ];

        foreach ([['slug' => 'admin'], ['slug' => 'a`b'], ['slug' => '../x'], ['domain' => 'x.rootk.test'], ['domain' => 'a.com;rm'], ['accent_color' => 'red;}'], ['months' => null], ['modules' => ['nope']],
            ['logo' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')]] as $bad) {
            $this->post(self::ADMIN.'/tenants', $bad + $form)->assertSessionHasErrors();
        }

        $this->post(self::ADMIN.'/tenants', $form)->assertSessionHasNoErrors()->assertRedirect('/tenants');
        $tenant = PlatformTenant::query()->sole();
        $this->assertSame(['nile.com', ['crm', 'work'], '2026-06-29'], [$tenant->domain, $tenant->modules, $tenant->ends_at->toDateString()]);
        $this->assertNotSame('secret-pass', $tenant->owner_password);
        Storage::disk('public')->assertExists($tenant->logo_path);

        $this->post(self::ADMIN.'/tenants/'.$tenant->id, ['name' => 'Nile', 'primary_color' => '#0F766E', 'secondary_color' => '#FFEE00', 'accent_color' => '#F59E0B', 'modules' => ['crm']])
            ->assertSessionHasNoErrors();
        $colors = $tenant->refresh()->brand()['colors'];
        $this->assertSame(['#0F766E', PlatformTenant::panelColor('#FFEE00'), '#F59E0B'], [$colors['primary_color'], $colors['secondary_color'], $colors['accent_color']]);
        $this->assertSame('#001A5C', PlatformTenant::panelColor('#001A5C'), 'a dark choice is used as is');
        $this->assertNotSame('#FFEE00', $colors['panel_color'], 'white text must stay readable on a light choice');
    }
}
