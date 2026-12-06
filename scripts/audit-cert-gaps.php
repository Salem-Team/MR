<?php

declare(strict_types=1);

/**
 * Certification gap summary: Vue pages vs E2E paths vs API rows.
 * Usage: php scripts/audit-cert-gaps.php
 */
$root = dirname(__DIR__);

$vueCount = 0;
$pagesDir = $root.'/resources/js/Pages';
if (is_dir($pagesDir)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($pagesDir, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($it as $f) {
        if (str_ends_with(strtolower($f->getPathname()), '.vue')) {
            $vueCount++;
        }
    }
}

$e2eStatic = 0;
$e2ePath = $root.'/tests/e2e/data/superadmin-module-paths.json';
if (is_readable($e2ePath)) {
    $j = json_decode((string) file_get_contents($e2ePath), true);
    $e2eStatic = is_array($j) ? count($j) : 0;
}

$e2eParam = 0;
$paramPath = $root.'/tests/e2e/data/superadmin-parameterized-paths.json';
if (is_readable($paramPath)) {
    $j = json_decode((string) file_get_contents($paramPath), true);
    if (is_array($j)) {
        $e2eParam = count($j);
    }
}

$apiRows = 0;
$apiPairs = 0;
$artisan = $root.DIRECTORY_SEPARATOR.'artisan';
if (is_readable($artisan)) {
    $php = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';
    $cmd = escapeshellarg($php).' '.escapeshellarg($artisan).' route:list --json 2>&1';
    $raw = shell_exec($cmd);
    if (is_string($raw) && str_starts_with(trim($raw), '[')) {
        $list = json_decode($raw, true);
        if (is_array($list)) {
            foreach ($list as $row) {
                $uri = ltrim((string) ($row['uri'] ?? ''), '/');
                if (! str_starts_with($uri, 'api/')) {
                    continue;
                }
                $apiRows++;
                $methodField = $row['method'] ?? $row['methods'] ?? '';
                if (is_array($methodField)) {
                    foreach ($methodField as $m) {
                        if (strtoupper((string) $m) !== 'HEAD') {
                            $apiPairs++;
                        }
                    }
                } else {
                    foreach (preg_split('/\|/', (string) $methodField, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $m) {
                        if (strtoupper(trim($m)) !== 'HEAD') {
                            $apiPairs++;
                        }
                    }
                }
            }
        }
    }
}

echo json_encode([
    'vue_pages' => $vueCount,
    'e2e_superadmin_static_paths' => $e2eStatic,
    'e2e_parameterized_paths' => $e2eParam,
    'e2e_static_gap_vs_vue' => max(0, $vueCount - $e2eStatic),
    'api_route_rows' => $apiRows,
    'api_method_rows_excluding_head' => $apiPairs,
    'notes' => [
        'UI 100% requires E2E paths + parameterized export + PLAYWRIGHT_FAIL_ON_CONSOLE=1 run.',
        'API contract beyond JSON decode requires OpenAPI or per-route assertions.',
        'k6 10/50/100 with p95<500 and 100% business OK: run on php-fpm with K6_MULTI_USER=1.',
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
