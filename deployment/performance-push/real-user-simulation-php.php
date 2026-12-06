<?php

/**
 * PHASE 2: Real user simulation when wrk not available (Windows / no wrk).
 * Hits: /ping, /login (GET), /api/health, /health. Measures latency and errors.
 *
 * Usage: php deployment/performance-push/real-user-simulation-php.php [BASE_URL] [CONCURRENCY] [DURATION]
 * Example: php deployment/performance-push/real-user-simulation-php.php http://127.0.0.1 80 20
 */
$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1', '/');
$concurrency = (int) ($argv[2] ?? 80);
$duration = (int) ($argv[3] ?? 20);

$endpoints = ['/ping', '/login', '/api/health', '/health'];
$totalRequests = 0;
$errors = 0;
$latencies = [];
$start = microtime(true);
$deadline = $start + $duration;

echo "Real user simulation: $baseUrl\n";
echo 'Endpoints: '.implode(', ', $endpoints)."\n";
echo "Concurrency: $concurrency, Duration: {$duration}s\n\n";

$mh = curl_multi_init();
$handles = [];
foreach (range(0, $concurrency - 1) as $i) {
    $path = $endpoints[$i % count($endpoints)];
    $ch = curl_init($baseUrl.$path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HEADER => false,
    ]);
    $handles[] = ['ch' => $ch, 'path' => $path];
    curl_multi_add_handle($mh, $ch);
}

$running = 0;
do {
    do {
        $status = curl_multi_exec($mh, $running);
    } while ($status === CURLM_CALL_MULTI_PERFORM);
    if ($status !== CURLM_OK) {
        break;
    }
    while ($done = curl_multi_info_read($mh)) {
        $ch = $done['handle'];
        $totalTime = curl_getinfo($ch, defined('CURLINFO_TOTAL_T') ? CURLINFO_TOTAL_T : CURLINFO_TOTAL_TIME);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $latencies[] = $totalTime * 1000;
        if ($code < 200 || $code >= 400) {
            $errors++;
        }
        $totalRequests++;

        if (microtime(true) < $deadline) {
            foreach ($handles as $h) {
                if ($h['ch'] === $ch) {
                    $path = $h['path'];
                    break;
                }
            }
            curl_multi_remove_handle($mh, $ch);
            curl_reset($ch);
            $path = $endpoints[array_rand($endpoints)];
            curl_setopt($ch, CURLOPT_URL, $baseUrl.$path);
            curl_multi_add_handle($mh, $ch);
            break;
        }
    }
    if ($running === 0) {
        curl_multi_select($mh, 0.1);
    }
} while (microtime(true) < $deadline || $running > 0);

foreach ($handles as $h) {
    curl_multi_remove_handle($mh, $h['ch']);
    curl_close($h['ch']);
}
curl_multi_close($mh);

$elapsed = round(microtime(true) - $start, 2);
$rps = $totalRequests > 0 ? round($totalRequests / $elapsed, 1) : 0;
sort($latencies);
$n = count($latencies);
$p50 = $n ? round($latencies[(int) floor($n * 0.5)] ?? 0, 1) : 0;
$p95 = $n ? round($latencies[(int) floor($n * 0.95)] ?? 0, 1) : 0;
$p99 = $n ? round($latencies[(int) floor($n * 0.99)] ?? 0, 1) : 0;

echo "Done: $totalRequests requests in {$elapsed}s (~{$rps} req/s)\n";
echo "Errors (non-2xx): $errors\n";
echo "Latency ms — p50: $p50, p95: $p95, p99: $p99\n";
echo "Target: cached <150ms, DB <300ms, 0% errors\n";
exit($errors > 0 ? 1 : 0);
