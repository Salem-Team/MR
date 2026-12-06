<?php

namespace App\Services\ErpBrain;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/**
 * Phase 1 — Full Project Intelligence.
 * Builds an internal model of backend, frontend, DB, auth, permissions, and modules.
 */
class ProjectIntelligenceService
{
    public function getSystemModel(): array
    {
        return [
            'backend' => $this->analyzeBackend(),
            'frontend' => $this->analyzeFrontend(),
            'database' => $this->analyzeDatabase(),
            'auth' => $this->analyzeAuth(),
            'permissions' => $this->analyzePermissions(),
            'modules' => $this->getModulesMap(),
            'captured_at' => now()->toIso8601String(),
        ];
    }

    protected function analyzeBackend(): array
    {
        $controllers = File::exists(app_path('Http/Controllers'))
            ? collect(File::allFiles(app_path('Http/Controllers')))->map(fn ($f) => str_replace(
                [app_path('Http/Controllers').DIRECTORY_SEPARATOR, '.php'],
                ['', ''],
                $f->getPathname()
            ))->values()->all()
            : [];

        $services = File::exists(app_path('Services'))
            ? collect(File::allFiles(app_path('Services')))->map(fn ($f) => str_replace(
                [app_path('Services').DIRECTORY_SEPARATOR, '.php'],
                ['', ''],
                $f->getPathname()
            ))->values()->all()
            : [];

        return [
            'framework' => 'Laravel',
            'controllers_count' => count($controllers),
            'services_count' => count($services),
            'middleware_aliases' => array_keys(app('router')->getMiddleware()),
        ];
    }

    protected function analyzeFrontend(): array
    {
        $pagesPath = resource_path('js/Pages');
        $pages = File::exists($pagesPath)
            ? count(File::allFiles($pagesPath))
            : 0;

        return [
            'stack' => 'Vue 3 + Inertia + Vite',
            'pages_count' => $pages,
        ];
    }

    protected function analyzeDatabase(): array
    {
        $migrationsPath = database_path('migrations');
        $migrations = File::exists($migrationsPath)
            ? collect(File::files($migrationsPath))->map(fn ($f) => $f->getFilename())->values()->all()
            : [];

        return [
            'migrations_count' => count($migrations),
            'driver' => config('database.default'),
        ];
    }

    protected function analyzeAuth(): array
    {
        return [
            'guard' => config('auth.defaults.guard'),
            'provider' => config('auth.defaults.passwords'),
            'fortify' => class_exists(\Laravel\Fortify\Fortify::class),
            'sanctum' => class_exists(\Laravel\Sanctum\Sanctum::class),
        ];
    }

    protected function analyzePermissions(): array
    {
        $roles = \App\Models\Role::count();
        $permissions = \App\Models\Permission::count();

        return [
            'roles_count' => $roles,
            'permissions_count' => $permissions,
        ];
    }

    protected function getModulesMap(): array
    {
        $routes = Route::getRoutes();
        $byPrefix = [];
        foreach ($routes as $route) {
            $name = $route->getName();
            if (! $name) {
                continue;
            }
            $prefix = explode('.', $name)[0] ?? 'other';
            if (! isset($byPrefix[$prefix])) {
                $byPrefix[$prefix] = 0;
            }
            $byPrefix[$prefix]++;
        }

        return [
            'route_prefixes' => $byPrefix,
            'modules' => [
                'clients', 'work', 'hr', 'finance', 'calendar', 'tickets', 'qr', 'custodies',
                'reports', 'transport', 'inventory', 'roles', 'permissions', 'audit_logs',
                'notifications', 'branches', 'dashboard', 'erp-brain',
            ],
        ];
    }
}
