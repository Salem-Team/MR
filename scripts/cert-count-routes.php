<?php

declare(strict_types=1);

/**
 * One-off / CI helper: count Laravel routes from route:list --json.
 * Usage: php artisan route:list --json | php scripts/cert-count-routes.php
 */
$raw = stream_get_contents(STDIN);
$data = json_decode($raw, true);
if (! is_array($data)) {
    fwrite(STDERR, "Invalid JSON from stdin\n");
    exit(1);
}

$apiRows = 0;
$apiUnique = [];
foreach ($data as $row) {
    $uri = ltrim((string) ($row['uri'] ?? ''), '/');
    if (! str_starts_with($uri, 'api/')) {
        continue;
    }
    $apiRows++;
    $methodField = $row['method'] ?? $row['methods'] ?? '';
    if (is_array($methodField)) {
        foreach ($methodField as $m) {
            $apiUnique[strtoupper((string) $m).' '.$uri] = true;
        }
    } else {
        foreach (preg_split('/\|/', (string) $methodField, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $m) {
            $m = strtoupper(trim($m));
            if ($m === 'HEAD') {
                continue;
            }
            $apiUnique[$m.' '.$uri] = true;
        }
    }
}

echo 'api_route_rows: '.$apiRows.PHP_EOL;
echo 'api_method_uri_pairs: '.count($apiUnique).PHP_EOL;
echo 'total_route_rows: '.count($data).PHP_EOL;
