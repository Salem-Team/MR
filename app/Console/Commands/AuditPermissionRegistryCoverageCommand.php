<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PermissionRegistryService;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds permission-like slugs referenced in PHP (authorize / can / Gate) vs config/permissions_modules.php.
 */
class AuditPermissionRegistryCoverageCommand extends Command
{
    protected $signature = 'permissions:audit-code {--fix-suggest : Print PHP array snippets for missing slugs (manual merge)}';

    protected $description = 'List permission slugs used in code but missing from permissions_modules.php registry';

    /**
     * Gates مركّبة (ليست صف صلاحية في الـ registry) — تُستثنى من تقرير النواقص.
     *
     * @var list<string>
     */
    private const GATE_ONLY_SLUGS = [
        'landing.content.hub',
    ];

    public function handle(): int
    {
        $roots = array_filter([
            app_path('Http'),
            app_path('Policies'),
            app_path('Services'),
            is_dir(base_path('routes')) ? base_path('routes') : null,
            is_dir(resource_path('js')) ? resource_path('js') : null,
        ]);

        $slugs = [];
        foreach ($roots as $root) {
            $this->collectFromDirectory($root, $slugs);
        }

        $this->mergeConfigReferencedPermissionSlugs($slugs);

        ksort($slugs);
        $registry = array_fill_keys(PermissionRegistryService::allRegistrySlugs(), true);
        $gateOnly = array_fill_keys(self::GATE_ONLY_SLUGS, true);
        $missing = array_values(array_filter(
            array_keys($slugs),
            static fn (string $s) => ! isset($registry[$s]) && ! isset($gateOnly[$s])
        ));

        $this->info('Registry slugs: '.count($registry));
        $this->info('Code-referenced dotted slugs: '.count($slugs));
        if ($missing === []) {
            $this->info('No missing slugs — code matches registry.');

            return self::SUCCESS;
        }

        $this->warn('Missing from registry ('.count($missing).'):');
        foreach ($missing as $slug) {
            $this->line('  - '.$slug);
        }

        if ($this->option('fix-suggest')) {
            $this->newLine();
            $this->info('Suggested keys (merge into permissions_modules.php by module):');
            $byModule = [];
            foreach ($missing as $slug) {
                $parts = explode('.', $slug, 2);
                if (count($parts) < 2) {
                    continue;
                }
                [$mod, $rest] = $parts;
                $byModule[$mod][] = $rest;
            }
            ksort($byModule);
            foreach ($byModule as $mod => $actions) {
                sort($actions);
                $this->line("'{$mod}' => [");
                foreach ($actions as $a) {
                    $en = str_replace('_', ' ', ucwords(str_replace('.', ' ', $a)));
                    $this->line("    '{$a}' => ['{$en}', '{$en}'],");
                }
                $this->line('],');
            }
        }

        return self::FAILURE;
    }

    /**
     * Slugs referenced only in config files (not picked up by directory scan).
     *
     * @param  array<string, true>  $slugs
     */
    private function mergeConfigReferencedPermissionSlugs(array &$slugs): void
    {
        foreach ([config('api_security.sensitive_health_permission'), config('erp_brain.alert_permission')] as $slug) {
            if (is_string($slug) && str_contains($slug, '.')) {
                $slugs[$slug] = true;
            }
        }

        $modules = config('dashboard.modules', []);
        if (is_array($modules)) {
            foreach ($modules as $module) {
                $perms = is_array($module) ? ($module['permissions'] ?? []) : [];
                foreach ($perms as $p) {
                    if (is_string($p) && str_contains($p, '.')) {
                        $slugs[$p] = true;
                    }
                }
            }
        }

        $roleBoost = config('adaptive_ux.role_path_boost', []);
        if (is_array($roleBoost)) {
            foreach ($roleBoost as $entries) {
                if (! is_array($entries)) {
                    continue;
                }
                foreach ($entries as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $p = $entry['permission'] ?? null;
                    if (is_string($p) && str_contains($p, '.')) {
                        $slugs[$p] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, true>  $slugs
     */
    private function collectFromDirectory(string $dir, array &$slugs): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, ['php', 'vue', 'ts', 'tsx', 'js', 'jsx'], true)) {
                continue;
            }
            $content = @file_get_contents($file->getPathname());
            if ($content === false || $content === '') {
                continue;
            }
            if ($ext === 'php') {
                $content = $this->stripPhpComments($content);
            }
            $this->extractSlugsFromContent($content, $slugs, $ext);
        }
    }

    /**
     * @param  array<string, true>  $slugs
     */
    private function extractSlugsFromContent(string $content, array &$slugs, string $ext): void
    {
        $patterns = [
            '/\$this->authorize\(\s*[\'"]([a-z][a-z0-9_.]+)[\'"]\s*\)/',
            '/Gate::authorize\(\s*[\'"]([a-z][a-z0-9_.]+)[\'"]\s*\)/',
            '/->can\(\s*[\'"]([a-z][a-z0-9_.]+)[\'"]\s*\)/',
            "/middleware\\(\\s*['\"]permission:([a-z][a-z0-9_.]+)['\"]\\s*\\)/",
        ];

        foreach ($patterns as $re) {
            if (preg_match_all($re, $content, $m)) {
                foreach ($m[1] as $slug) {
                    $this->rememberSlug($slug, $slugs);
                }
            }
        }

        if (in_array($ext, ['vue', 'ts', 'tsx', 'js', 'jsx'], true)) {
            if (preg_match_all('/hasPermission\(\s*[\'"]([a-z][a-z0-9_.]+)[\'"]\s*\)/', $content, $m)) {
                foreach ($m[1] as $slug) {
                    $this->rememberSlug($slug, $slugs);
                }
            }
            foreach (['/hasAnyPermission\(\s*\[([^\]]+)\]\s*\)/', '/hasAllPermissions\(\s*\[([^\]]+)\]\s*\)/'] as $re) {
                if (! preg_match_all($re, $content, $m)) {
                    continue;
                }
                foreach ($m[1] as $group) {
                    if (preg_match_all('/[\'"]([a-z][a-z0-9_.]+)[\'"]/', $group, $inner)) {
                        foreach ($inner[1] as $slug) {
                            $this->rememberSlug($slug, $slugs);
                        }
                    }
                }
            }
        }
    }

    private function stripPhpComments(string $php): string
    {
        $php = preg_replace('#/\*[\s\S]*?\*/#', '', $php) ?? $php;

        return preg_replace('/^[ \t]*\/\/.*$/m', '', $php) ?? $php;
    }

    /**
     * @param  array<string, true>  $slugs
     */
    private function rememberSlug(string $slug, array &$slugs): void
    {
        if (! str_contains($slug, '.')) {
            return;
        }
        if (preg_match('/^\d/', $slug)) {
            return;
        }
        $slugs[$slug] = true;
    }
}
