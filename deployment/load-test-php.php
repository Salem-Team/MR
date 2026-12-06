<?php

/**
 * Phase 4: Concurrent load test when wrk is not available (e.g. Windows).
 * Hits /ping with many concurrent connections. Run against a live server (PHP-FPM + Nginx).
 *
 * Usage (from repo root):
 *   php deployment/load-test-php.php [BASE_URL] [CONCURRENCY] [DURATION_SEC]
 * Examples:
 *   php deployment/load-test-php.php http://127.0.0.1:8000 200 30
 *   php deployment/load-test-php.php https://your-domain.com 400 30
 *
 * Requires: ext-curl. For best results run against production URL from a machine with good network.
 * Target: 400+ req/s, ideally 600–800; 0% errors.
 */
$baseUrl = $argv[1] ?? 'http://127.0.0.1:8000';
$concurrency = (int) ($argv[2] ?? 200);
$durationSec = (int) ($argv[3] ?? 30);

$url = rtrim($baseUrl, '/').'/ping';

if (! extension_loaded('curl')) {
    fwrite(STDERR, "ext-curl required.\n");
    exit(1);
}

echo "Load test: $url\n";
echo "Concurrency: $concurrency, Duration: {$durationSec}s\n\n";

$start = microtime(true);
$totalRequests = 0;
$errors = 0;
$running = 0;
$mh = curl_multi_init();

$handles = [];
for ($i = 0; $i < $concurrency; $i++) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_NOBODY => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HEADER => false,
    ]);
    $handles[] = $ch;
    curl_multi_add_handle($mh, $ch);
}

$deadline = $start + $durationSec;
$latencies = [];

do {
    do {
        $status = curl_multi_exec($mh, $running);
    } while ($status === CURLM_CALL_MULTI_PERFORM);

    if ($status !== CURLM_OK) {
        break;
    }

    while ($done = curl_multi_info_read($mh)) {
        $ch = $done['handle'];
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $totalTime = curl_getinfo($ch, defined('CURLINFO_TOTAL_T') ? CURLINFO_TOTAL_T : CURLINFO_TOTAL_TIME);
        if ($code >= 200 && $code < 400) {
            $latencies[] = $totalTime;
        } else {
            $errors++;
        }
        $totalRequests++;

        // Re-add for next round (keep constant concurrency until deadline)
        if (microtime(true) < $deadline) {
            curl_multi_remove_handle($mh, $ch);
            curl_reset($ch);
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            curl_multi_add_handle($mh, $ch);
        } else {
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
    }

    if ($running === 0 && microtime(true) < $deadline) {
        usleep(5000);
    }
    curl_multi_select($mh, 0.1);
} while (microtime(true) < $deadline || $running > 0);

// Cleanup remaining
foreach ($handles as $ch) {
    if (is_resource($ch)) {
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
}
curl_multi_close($mh);

$elapsed = round(microtime(true) - $start, 2);
$rps = $elapsed > 0 ? round($totalRequests / $elapsed, 1) : 0;
$errRate = $totalRequests > 0 ? round(100 * $errors / $totalRequests, 2) : 0;

sort($latencies);
$n = count($latencies);
$p50 = $n ? round($latencies[(int) floor($n * 0.5)] * 1000, 0) : 0;
$p95 = $n ? round($latencies[(int) floor($n * 0.95)] * 1000, 0) : 0;
$p99 = $n ? round($latencies[(int) floor($n * 0.99)] * 1000, 0) : 0;

echo "--- Results ---\n";
echo "Total requests: $totalRequests\n";
echo "Time: {$elapsed}s\n";
echo "Requests/sec: $rps\n";
echo "Errors (non-2xx): $errors (".$errRate."%)\n";
echo "Latency ms (approx): p50=$p50 p95=$p95 p99=$p99\n";
echo "\nTarget: 400+ req/s (600–800), 0% errors. ".($rps >= 400 && $errors === 0 ? 'PASS' : 'RE-RUN on production with wrk for full validation.')."\n";

exit($errors > 0 ? 1 : 0);
