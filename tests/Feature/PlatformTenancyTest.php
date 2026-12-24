<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ForceRequestHostForUrls;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Platform\GuardTenantHost;
use App\Models\Permission;
use App\Models\Platform\PlatformAdmin;
use App\Models\Platform\PlatformTenant;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionRegistryService;
use App\Services\Platform\TenantProvisioner;
use App\Support\Documents\BoqContractTemplate;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Platform\PlatformSettings;
use App\Support\Platform\Tenancy;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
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
        $this->assertSame(['crm', 'finance', 'inventory', 'technical_office'], Tenancy::withRequired(['technical_office']));
    }

    public function test_every_permission_belongs_to_a_module_and_follows_it(): void
    {
        $slugs = collect(PermissionRegistryService::allRegistrySlugs());
        $always = ['branches', 'users', 'settings', 'audit_logs', 'dashboard', 'notifications'];
        $modules = config('platform.modules');
        $tenant = $this->tenant(['modules' => []]);
        Tenancy::bootForHost('acme.rootk.test');

        // with nothing bought, only the shared parts are left; a new permission nobody assigned to a module fails here
        $left = $slugs->reject(Tenancy::deniesPermission(...))->map(fn (string $s) => strtok($s, '.'))->unique()->values()->all();
        $this->assertEqualsCanonicalizing([...$always, 'hr'], $left);

        foreach (array_keys($modules) as $key) {
            $tenant->modules = [$key];
            Tenancy::current()->modules = [$key];
            foreach ($slugs as $slug) {
                $own = Str::startsWith($slug, array_map(fn ($p) => "$p.", $modules[$key]['permissions']));
                $core = Str::startsWith($slug, ['hr.employees.', 'hr.departments.', 'hr.designations.'])
                    || (in_array(strtok($slug, '.'), $always, true) && $slug !== 'settings.ai_brain.view');
                $this->assertSame(! $own && ! $core, Tenancy::deniesPermission($slug), "$key: $slug");
            }
            foreach ($modules as $other => $module) {
                foreach ($module['paths'] as $path) {
                    $this->assertSame($other !== $key, Tenancy::deniesPath($path), "$key: $path");
                }
            }
        }
        foreach ($modules as $key => $module) {
            $needs = Tenancy::withRequired([$key]);
            $this->assertSame($needs, Tenancy::withRequired($needs), "$key lists everything its own requirements need");
        }
    }

    public function test_role_screens_offer_only_the_subscription_and_keep_the_rest(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $id = fn (string $slug) => Permission::query()->where('slug', $slug)->value('id');
        $role = Role::query()->create(['name' => 'Desk', 'name_ar' => 'مكتب', 'slug' => 'desk', 'is_active' => true]);
        $role->assignPermissions([$id('leads.view'), $id('finance.invoices.view')]);
        $user = User::factory()->create(['role' => 'desk']);
        $user->syncPermissionOverrides([['permission_id' => $id('finance.payments.view'), 'granted' => true], ['permission_id' => $id('clients.view'), 'granted' => true]]);
        $total = Permission::query()->count();
        $this->assertSame($total, Permission::inSubscription()->count(), 'the original company sees everything');

        $this->tenant(['modules' => ['crm']]);
        $tenant = PlatformTenant::query()->sole();
        (new \ReflectionProperty(Tenancy::class, 'current'))->setValue(null, $tenant); // same database, tenant rules

        $offered = Permission::inSubscription()->pluck('slug');
        $this->assertTrue($offered->contains('leads.view') && $offered->contains('settings.roles.view') && $offered->contains('hr.employees.view'));
        $this->assertSame([], $offered->filter(fn ($s) => Str::startsWith($s, ['finance.', 'inventory.', 'hr.leaves.', 'api.', 'transport.', 'settings.ai_brain']))->values()->all());

        $role->assignPermissions([$id('clients.view')]);
        $user->syncPermissionOverrides([]);
        $this->assertEqualsCanonicalizing(['clients.view', 'finance.invoices.view'], $role->permissions()->pluck('slug')->all());
        $this->assertSame([$id('finance.payments.view')], $user->permissionOverrides()->pluck('permission_id')->all());
        $this->assertFalse($user->fresh()->hasPermission('finance.payments.view'));

        $tenant->modules = ['crm', 'finance'];
        $this->assertTrue($user->fresh()->hasPermission('finance.payments.view'), 'back with the module');
        $role->assignPermissions([]);
        $this->assertSame(0, $role->permissions()->count(), 'what is offered can be removed');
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

        $this->assertSame([], array_values(array_diff($all, $open, $covered, ['tenants', 'password', 'settings'])));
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

    /** @return array<string, mixed> */
    private function settingsForm(): array
    {
        return ['grace_days' => 5, 'warn_days' => 30, 'notify_tenants' => true, 'support_phone' => '+20 100-000-0000', 'support_email' => 'help@rootk.test',
            'expired_message' => 'جدد <b>اشتراكك</b>', 'suspended_message' => null, 'default_plan' => 'custom', 'default_months' => 6, 'default_modules' => ['technical_office']];
    }

    public function test_settings_are_validated_saved_and_used_as_defaults(): void
    {
        $this->get(self::ADMIN.'/settings')->assertRedirect('/login');
        $this->put(self::ADMIN.'/settings', $this->settingsForm())->assertRedirect('/login');
        $this->assertSame(PlatformSettings::defaults(), app(PlatformSettings::class)->all(), 'a guest changes nothing');

        $this->actingAs($this->admin(), 'platform');
        foreach (['grace_days' => [-1, 61, 'x', null, 1.5], 'warn_days' => [0, 91, null], 'notify_tenants' => ['maybe', null], 'support_phone' => ['abc', '12', "+201000000\nx"],
            'support_email' => ['nope'], 'expired_message' => [str_repeat('ا', 301)], 'suspended_message' => [str_repeat('ا', 301)], 'default_plan' => ['weekly', null],
            'default_months' => [null, 0, 121], 'default_modules' => [[], ['nope'], null]] as $field => $values) {
            foreach ($values as $value) {
                $errors = $this->put(self::ADMIN.'/settings', [$field => $value] + $this->settingsForm())->getSession()->get('errors')?->getBag('default');
                $this->assertNotNull($errors, $field.' '.json_encode($value));
                $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $errors->first(), $field);
                $this->app['session']->flush();
                $this->actingAs(PlatformAdmin::query()->sole(), 'platform');
            }
        }
        $this->assertSame(PlatformSettings::defaults(), app(PlatformSettings::class)->all(), 'a refused form changes nothing');

        $this->put(self::ADMIN.'/settings', $this->settingsForm() + ['hack' => 1])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $saved = app(PlatformSettings::class)->all();
        $this->assertSame([5, 30, true, 6, ['crm', 'finance', 'inventory', 'technical_office']], [$saved['grace_days'], $saved['warn_days'], $saved['notify_tenants'], $saved['default_months'], $saved['default_modules']]);
        $this->assertArrayNotHasKey('hack', $saved);
        $this->get(self::ADMIN.'/tenants/create')->assertInertia(fn ($page) => $page->where('defaults.default_plan', 'custom')->where('defaults.default_months', 6));

        $this->put(self::ADMIN.'/settings', ['default_plan' => 'lifetime', 'default_months' => 999] + $this->settingsForm())->assertSessionHasNoErrors();
        $this->assertNull(app(PlatformSettings::class)->get('default_months'), 'months belong to the custom plan only');
    }

    public function test_grace_days_keep_a_finished_subscription_open(): void
    {
        $this->travelTo('2026-06-10 23:00');
        $tenant = $this->tenant(['status' => 'active', 'plan' => 'monthly', 'months' => 1, 'ends_at' => '2026-06-09']);
        $this->assertSame([0, true], [$tenant->daysLeft(), $tenant->expired()]);

        app(PlatformSettings::class)->save(['grace_days' => 3]);
        foreach (['2026-06-09' => false, '2026-06-10' => false, '2026-06-12' => false, '2026-06-13' => true] as $day => $closed) {
            $this->travelTo("$day 12:00");
            $this->assertSame($closed, $tenant->expired(), $day);
        }
        $this->assertFalse($this->tenant(['slug' => 'life', 'database' => 'life', 'ends_at' => null])->expired());
        $tenant->status = 'suspended';
        $this->travelTo('2026-06-10');
        $this->assertFalse(Tenancy::isOpen($tenant), 'grace never reopens a suspended company');

        // the days used in the grace period are part of the new month
        $tenant->renew('monthly', null);
        $this->assertSame('2026-07-09', $tenant->ends_at->toDateString());

        // a grace period longer than the month bought must not leave the company closed after paying
        app(PlatformSettings::class)->save(['grace_days' => 60]);
        $tenant->update(['ends_at' => '2026-04-20']);
        $tenant->renew('monthly', null);
        $this->assertSame('2026-07-09', $tenant->ends_at->toDateString());

        $this->actingAs($this->admin(), 'platform');
        $tenant->update(['status' => 'active', 'ends_at' => '2026-06-08']);
        $this->get(self::ADMIN.'/tenants')->assertInertia(fn ($page) => $page->where('graceDays', 60)->where('tenants.1.state', 'grace')->where('tenants.0.state', 'suspended'));
    }

    public function test_closed_pages_show_the_operators_message_and_contact(): void
    {
        $page = function (array $tenant): string {
            Tenancy::bootForHost($this->tenant($tenant + ['database' => $tenant['slug']])->slug.'.rootk.test');
            $body = (new GuardTenantHost)->handle(Request::create('http://x.rootk.test/'), fn () => response('open'))->getContent();
            Tenancy::deactivate();

            return $body;
        };
        $suspended = $page(['slug' => 'a1']);
        $this->assertStringContainsString('تواصل مع روتك سيستمز', $suspended);
        $this->assertStringNotContainsString('class="btn', $suspended, 'no buttons that lead back to the same page');

        app(PlatformSettings::class)->save(['support_phone' => '01000000000', 'support_email' => 'help@rootk.test', 'expired_message' => 'جدد <b>الآن</b>']);
        $expired = $page(['slug' => 'a2', 'status' => 'active', 'ends_at' => '2026-01-02']);
        $this->assertStringContainsString('جدد &lt;b&gt;الآن&lt;/b&gt;', $expired);
        $this->assertStringContainsString('للتواصل: 01000000000 أو help@rootk.test', $expired);
        $this->assertStringContainsString('تم إيقاف هذا الحساب', $page(['slug' => 'a3']));

        Tenancy::bootForHost('a2.rootk.test');
        $request = Request::create('http://a2.rootk.test/leads', 'POST', server: ['HTTP_X_INERTIA' => 'true']);
        $response = (new GuardTenantHost)->handle($request, fn () => response('open'));
        $this->assertSame([409, 'https://a2.rootk.test'], [$response->getStatusCode(), $response->headers->get('X-Inertia-Location')], 'an open screen moves to the closed page');
    }

    public function test_only_managers_of_a_tenant_see_the_subscription_notice(): void
    {
        $this->travelTo('2026-06-10 12:00');
        $this->tenant(['status' => 'suspended', 'ends_at' => '2026-06-12']);
        Tenancy::bootForHost('acme.rootk.test');
        $notice = function (?User $user): ?array {
            $request = Request::create('http://acme.rootk.test/dashboard');
            $request->setUserResolver(fn () => $user);

            return (new \ReflectionMethod(HandleInertiaRequests::class, 'subscriptionNotice'))->invoke(app(HandleInertiaRequests::class), $request);
        };
        $manager = User::factory()->create(['role' => 'superadmin']);
        $settings = app(PlatformSettings::class);

        $this->assertNull($notice($manager), 'off until the operator turns it on');
        $settings->save(['notify_tenants' => true, 'grace_days' => 2, 'support_phone' => '0100000000']);
        $this->assertSame(['ends_at' => '2026-06-12', 'days_left' => 3, 'grace_left' => 5, 'contact' => 'للتواصل: 0100000000'], $notice($manager));
        $this->assertNull($notice(User::factory()->create(['role' => 'employee'])));
        $this->assertNull($notice(null));
        $settings->save(['warn_days' => 2]);
        $this->assertNull($notice($manager), 'too early');
        Tenancy::deactivate();
        $this->assertNull($notice($manager), 'never in the original company');
    }

    public function test_tenants_stay_up_while_the_settings_table_is_missing(): void
    {
        Schema::connection('platform')->drop('platform_settings');

        $this->assertSame(PlatformSettings::defaults(), app(PlatformSettings::class)->all());
        $this->assertFalse($this->tenant(['ends_at' => now()->addDay()])->expired());
    }

    public function test_every_migrate_on_the_server_reaches_the_tenants(): void
    {
        $ran = 0;
        Artisan::partialMock()->shouldReceive('call')->withArgs(fn (string $command) => $command === 'tenants:update')->andReturnUsing(function () use (&$ran): int {
            return $ran++ * 0;
        });
        $finish = fn (string $command, array $input, int $code = 0) => event(new CommandFinished($command, new ArrayInput($input), new NullOutput, $code));

        $finish('migrate', ['--force' => true]);
        $this->assertSame(1, $ran);
        $finish('migrate', ['--force' => true], 1);
        $finish('migrate', ['--database' => 'platform']);
        $finish('migrate', ['--pretend' => true]);
        $finish('migrate:status', []);
        $this->tenant();
        Tenancy::bootForHost('acme.rootk.test');
        $finish('migrate', ['--force' => true]);
        $this->assertSame(1, $ran, 'failed, registry, pretend, other commands and a tenant\'s own migrate do not repeat it');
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

            $this->tenant(['status' => 'active', 'ends_at' => '2020-01-01']);
            Tenancy::bootForHost('acme.rootk.test');
            $this->assertSame(200, $status('/storage/tenant-brands/acme/logo.png'), 'a closed company still shows its logo');
            $this->assertSame(402, $status('/storage/private.png'), 'and nothing else');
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
