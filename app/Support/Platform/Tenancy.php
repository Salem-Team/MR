<?php

declare(strict_types=1);

namespace App\Support\Platform;

use App\Models\Platform\PlatformTenant;
use App\Services\Branding\BrandingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Which company this process is serving.
 * shortcut: state is per process (PHP-FPM / artisan); under Octane it would have to be reset on every request.
 */
final class Tenancy
{
    public const HOST_DEFAULT = 'default';

    public const HOST_PLATFORM = 'platform';

    public const HOST_TENANT = 'tenant';

    public const HOST_UNKNOWN = 'unknown';

    /** Config keys that activate() overrides, so deactivate() can restore them. */
    private const SCOPED = [
        'app.url', 'app.name', 'mail.from.name', 'session.files', 'session.domain', 'cache.prefix', 'cache.stores.file.path', 'cache.stores.file.lock_path',
        'filesystems.disks.local.root', 'filesystems.disks.public.root', 'backup.path', 'sanctum.stateful', 'broadcasting.default',
        'export', 'seo', 'module_settings',
    ];

    private static ?PlatformTenant $current = null;

    private static string $hostType = self::HOST_DEFAULT;

    /** @var array<string, mixed>|null */
    private static ?array $original = null;

    public static function enabled(): bool
    {
        return config('platform.admin_domain') !== '' && config('platform.apex') !== '';
    }

    public static function current(): ?PlatformTenant
    {
        return self::$current;
    }

    public static function hostType(): string
    {
        return self::$hostType;
    }

    /** @return array<string, mixed>|null brand that replaces this install's own files and env */
    public static function brand(): ?array
    {
        return in_array(self::$hostType, [self::HOST_PLATFORM, self::HOST_UNKNOWN], true) ? config('platform.brand') : self::$current?->brand();
    }

    /** Resolve the host and switch to its tenant. A blocked tenant is remembered but its database is not opened. */
    public static function bootForHost(string $host): void
    {
        $host = rtrim(strtolower($host), '.');
        self::$hostType = self::HOST_DEFAULT;

        if ($host === config('platform.admin_domain')) {
            self::$hostType = self::HOST_PLATFORM;
            self::scopeRuntimeFiles('platform');

            return;
        }

        $own = [parse_url((string) config('app.url'), PHP_URL_HOST), 'localhost', '127.0.0.1', '::1', '[::1]', ...config('platform.default_hosts')];
        if (in_array($host, $own, true)) {
            return;
        }

        $tenant = self::findByHost($host);
        if ($tenant === null) {
            self::$hostType = self::HOST_UNKNOWN;

            return;
        }

        self::$hostType = self::HOST_TENANT;
        self::isOpen($tenant) ? self::activate($tenant) : self::$current = $tenant;
    }

    public static function findByHost(string $host): ?PlatformTenant
    {
        $bare = preg_replace('/^www\./', '', $host);
        $suffix = '.'.config('platform.apex');
        $slug = str_ends_with($host, $suffix) ? substr($host, 0, -strlen($suffix)) : null;

        return PlatformTenant::query()
            ->where('domain', $bare)
            ->when($slug, fn ($q) => $q->orWhere('slug', $slug))
            ->first();
    }

    public static function isOpen(PlatformTenant $tenant): bool
    {
        return $tenant->status === 'active' && ! $tenant->expired();
    }

    public static function activate(PlatformTenant $tenant): void
    {
        if (self::$current?->is($tenant) && self::$original !== null) {
            return;
        }
        self::deactivate();

        $connection = (string) config('database.default');
        self::$original = ['database.connections.'.$connection.'.database' => config("database.connections.$connection.database")];
        foreach (self::SCOPED as $key) {
            self::$original[$key] = config($key);
        }

        self::$current = $tenant;
        config([
            "database.connections.$connection.database" => $tenant->database,
            'app.url' => $tenant->url(),
            'app.name' => $tenant->name,
            'mail.from.name' => $tenant->name,
            'filesystems.disks.local.root' => storage_path("app/tenants/{$tenant->slug}/private"),
            'filesystems.disks.public.root' => storage_path("app/tenants/{$tenant->slug}/public"),
            'backup.path' => storage_path("app/backups/tenants/{$tenant->slug}"),
            'sanctum.stateful' => [...(array) config('sanctum.stateful'), $tenant->host(), $tenant->host().':'.config('platform.url_port')],
            // shortcut: channel names carry user ids only, so tenants would share channels; prefix them before enabling Reverb for tenants
            'broadcasting.default' => 'null',
        ]);
        config(self::companyDetails($tenant));
        DB::purge($connection);
        self::scopeRuntimeFiles('tenants/'.$tenant->slug);
        self::forgetResolved();
    }

    public static function deactivate(): void
    {
        if (self::$original !== null) {
            config(self::$original);
            self::$original = null;
            DB::purge((string) config('database.default'));
            self::forgetResolved();
        }
        self::$current = null;
    }

    /**
     * This install's env and defaults describe its original company; a tenant's documents and pages must not.
     *
     * @return array<string, mixed>
     */
    private static function companyDetails(PlatformTenant $tenant): array
    {
        $settings = config('module_settings');
        foreach ($settings as &$module) {
            foreach ($module['fields'] as &$field) {
                if (in_array($field['key'], config('platform.company_fields.name'), true)) {
                    $field['default'] = $tenant->name;
                } elseif (in_array($field['key'], config('platform.company_fields.blank'), true)) {
                    $field['default'] = '';
                } elseif (is_string($field['default'] ?? null)) {
                    $field['default'] = str_replace(config('platform.company_fields.strip'), '', $field['default']);
                }
            }
            unset($field);
        }
        unset($module);

        return [
            'module_settings' => $settings,
            'export.company_name' => $tenant->name,
            'export.export_prefix' => strtoupper($tenant->slug),
            'export.primary_hex' => $tenant->primary_color,
            'export.company_tagline' => '',
            'export.footer_note' => '',
            'seo.site_name' => $tenant->name,
            'seo.branches' => [],
            'seo.organization' => [
                'name' => $tenant->name, 'alternate_names' => [], 'url' => $tenant->url(), 'logo' => null, 'description' => '',
                'address' => ['@type' => 'PostalAddress', 'addressLocality' => '', 'addressRegion' => '', 'addressCountry' => 'EG'],
                'telephone' => '', 'email' => '', 'same_as' => [],
            ] + ['contact_point' => ['telephone' => '', 'email' => ''] + (array) config('seo.organization.contact_point')] + (array) config('seo.organization'),
        ];
    }

    /** Sessions and cache must never be shared: user ids repeat across companies. */
    private static function scopeRuntimeFiles(string $scope): void
    {
        $paths = [
            'session.files' => storage_path("framework/sessions/$scope"),
            'cache.stores.file.path' => storage_path("framework/cache/$scope"),
        ];
        foreach ($paths as $path) {
            File::ensureDirectoryExists($path, 0775);
        }
        config($paths + [
            'session.domain' => null, // a parent-domain cookie would reach every company
            'cache.stores.file.lock_path' => $paths['cache.stores.file.path'],
            'cache.prefix' => config('cache.prefix').$scope.':',
        ]);
    }

    private static function forgetResolved(): void
    {
        Storage::forgetDisk(['local', 'public']);
        foreach (['file', 'redis', 'database', 'array'] as $store) {
            Cache::forgetDriver($store);
        }
        if (app()->resolved(BrandingService::class)) {
            app(BrandingService::class)->bustCache();
        }
    }

    // ——— Modules ———

    /**
     * @param  list<string>  $modules
     * @return list<string> with everything they require, in catalogue order
     */
    public static function withRequired(array $modules): array
    {
        $catalogue = config('platform.modules');
        foreach ($modules as $key) {
            array_push($modules, ...($catalogue[$key]['requires'] ?? []));
        }

        return array_values(array_intersect(array_keys($catalogue), $modules));
    }

    public static function hasModule(string $key): bool
    {
        return self::$current === null || in_array($key, self::$current->modules, true);
    }

    public static function deniesPermission(string $slug): bool
    {
        if (self::$current === null) {
            return false;
        }
        $under = static fn (array $prefixes) => Str::startsWith($slug, array_map(static fn (string $prefix) => $prefix.'.', $prefixes));
        if ($under(config('platform.core_permissions'))) {
            return false;
        }
        if ($under(config('platform.server_permissions'))) {
            return true;
        }
        $owners = array_keys(array_filter(config('platform.modules'), static fn (array $m) => $under($m['permissions'])));

        return $owners !== [] && array_intersect($owners, self::$current->modules) === [];
    }

    public static function deniesPath(string $path): bool
    {
        if (self::$current === null) {
            return false;
        }
        $path = trim($path, '/');
        $allowed = true;
        $longest = 0;
        foreach (self::pathRules() as $prefix => $on) {
            if (strlen($prefix) > $longest && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                $longest = strlen($prefix);
                $allowed = $on;
            }
        }

        return ! $allowed;
    }

    /** @return array<string, bool> URL prefix => available to this tenant */
    public static function pathRules(): array
    {
        $rules = [];
        foreach (config('platform.modules') as $key => $module) {
            $rules += array_fill_keys($module['paths'], self::hasModule($key));
        }

        return array_fill_keys(config('platform.core_paths'), true)
            + array_fill_keys(config('platform.server_paths'), self::$current === null)
            + $rules;
    }
}
