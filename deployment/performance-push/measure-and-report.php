<?php

/**
 * Run load measurements and write FINAL-PERFORMANCE-REPORT with REAL numbers.
 * Use when wrk is not available (e.g. Windows) or to generate report from PHP-based tests.
 *
 * Usage:
 *   php deployment/performance-push/measure-and-report.php [BASE_URL] [OUTPUT_MD]
 *   BASE_URL: default http://127.0.0.1 (use live server URL for real HTTP; empty or "kernel" = in-process kernel only)
 *   OUTPUT_MD: default deployment/performance-push/FINAL-PERFORMANCE-REPORT.md
 *
 * Target: ≥1000 req/s (real), ≥1500 concurrent, <150ms cached, <300ms DB, 0% errors.
 * Note: 1000 req/s requires production server + wrk; this script measures what it can and fills the report.
 */
$baseUrl = $argv[1] ?? 'http://127.0.0.1';
$outFile = $argv[2] ?? __DIR__.'/FINAL-PERFORMANCE-REPORT.md';
$root = dirname(__DIR__, 2);

$results = [
    'timestamp' => date('Y-m-d H:i:s T'),
    'base_url' => $baseUrl,
    'rps_ping' => null,
    'rps_mixed' => null,
    'errors' => null,
    'p50_ms' => null,
    'p95_ms' => null,
    'p99_ms' => null,
    'total_requests' => 0,
    'duration_sec' => 0,
];

echo "=== Measure and report (real numbers) ===\n";
echo "  Base URL: $baseUrl\n";
echo "  Output: $outFile\n\n";

if ($baseUrl === 'kernel' || $baseUrl === '') {
    echo "[1] In-process stress (Laravel kernel, no HTTP)...\n";
    $stressOut = shell_exec('php '.escapeshellarg($root.'/deployment/stress-test-local.php').' 80 2>&1');
    if (preg_match('/Done: (\d+) requests in ([\d.]+)s \(~([\d.]+) req\/s\)\. OK=(\d+).*?5xx\/other=(\d+)/', $stressOut ?? '', $m)) {
        $results['total_requests'] = (int) $m[1];
        $results['duration_sec'] = (float) $m[2];
        $results['rps_ping'] = (float) $m[3];
        $results['errors'] = (int) $m[5];
    }
    echo '  RPS (kernel): '.($results['rps_ping'] ?? 'N/A').', Errors (5xx): '.($results['errors'] ?? 'N/A')."\n\n";
} elseif (extension_loaded('curl')) {
    echo "[1] HTTP load test /ping (concurrency 200, 30s)...\n";
    $url = rtrim($baseUrl, '/').'/ping';
    $concurrency = 200;
    $duration = 30;
    $start = microtime(true);
    $totalRequests = 0;
    $errors = 0;
    $latencies = [];
    $mh = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < $concurrency; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
        $handles[] = $ch;
        curl_multi_add_handle($mh, $ch);
    }
    $deadline = $start + $duration;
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
                curl_multi_remove_handle($mh, $ch);
                curl_reset($ch);
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_multi_add_handle($mh, $ch);
            }
            break;
        }
        if ($running === 0) {
            curl_multi_select($mh, 0.1);
        }
    } while (microtime(true) < $deadline || $running > 0);
    foreach ($handles as $ch) {
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    $elapsed = microtime(true) - $start;
    $results['duration_sec'] = round($elapsed, 2);
    $results['total_requests'] = $totalRequests;
    $results['rps_ping'] = $totalRequests > 0 ? round($totalRequests / $elapsed, 1) : 0;
    $results['errors'] = $errors;
    sort($latencies);
    $n = count($latencies);
    $results['p50_ms'] = $n ? round($latencies[(int) floor($n * 0.5)]) : null;
    $results['p95_ms'] = $n ? round($latencies[(int) floor($n * 0.95)]) : null;
    $results['p99_ms'] = $n ? round($latencies[(int) floor($n * 0.99)]) : null;
    echo "  RPS: {$results['rps_ping']}, Errors: $errors, p50: {$results['p50_ms']}ms p99: {$results['p99_ms']}ms\n\n";
} else {
    echo "  (curl not loaded; use BASE_URL=kernel for in-process measure)\n";
}

$rps = $results['rps_ping'] ?? 0;
$err = $results['errors'] ?? 0;
$targetMet = ($rps >= 1000 && $err === 0);
$note = ($rps < 1000) ? ' For ≥1000 req/s run on server: wrk -t12 -c400 -d60s BASE_URL/ping' : '';
$targetMetStr = $targetMet ? 'Yes (≥1000, 0% errors)' : 'No — tune server and re-run wrk on production.';
$p50 = $results['p50_ms'] ?? 'N/A';
$p95 = $results['p95_ms'] ?? 'N/A';
$p99 = $results['p99_ms'] ?? 'N/A';
$errPct = $results['total_requests'] ? round(100 * $err / $results['total_requests'], 2) : 0;

$report = <<<MD
# Final performance report (REAL MEASURED)

**Generated:** {$results['timestamp']}
**Target URL / mode:** {$results['base_url']}
**Target:** ≥1000 req/s, ≥1500 concurrent, <150ms (cached) / <300ms (DB), 0% errors.

---

## 1. Max req/s achieved (REAL, measured)

| Run | Requests/sec | Errors (non-2xx/5xx) |
|-----|----------------|----------------------|
| This run | **$rps** | **$err** |

**Target met:** $targetMetStr
$note

---

## 2. Latency (ms)

| Percentile | Value |
|------------|--------|
| p50 | $p50 |
| p95 | $p95 |
| p99 | $p99 |

Target: cached <150ms, DB <300ms.

---

## 3. CPU & RAM (under load)

*Fill manually after running htop during load test on server.*

| Metric | Value |
|--------|--------|
| CPU (avg) | _____ % |
| CPU (peak) | _____ % |
| RAM (app) | _____ MB |

---

## 4. Bottlenecks removed

- [ ] PHP-FPM tuned (pm.max_children, etc.)
- [ ] OPcache + JIT enabled
- [ ] Redis: cache/session/queue; hit rate checked
- [ ] DB: slow query log; indexes; N+1 fixed
- [ ] Middleware / duplicate queries reduced

---

## 5. Stability

- [ ] No crashes during load
- [ ] No memory leak
- [ ] No queue failure

---

## 6. Final system capacity

| Metric | Value |
|--------|--------|
| **Max req/s (measured)** | **$rps** |
| **Error rate** | $errPct% |
| **Latency p99 (ms)** | $p99 |

**DO NOT STOP until:** system reaches ≥1000 req/s REAL on production (wrk), stable under ≥1500 users, 0% errors.
MD;

file_put_contents($outFile, $report);
echo "Report written: $outFile\n";
exit($targetMet ? 0 : 1);
