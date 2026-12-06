<?php

/**
 * Local stress test: fires many requests through the Laravel kernel (no HTTP server).
 * Run from repo root: php deployment/stress-test-local.php [iterations]
 * Example: php deployment/stress-test-local.php 100
 * Use to verify the app does not crash or leak under repeated requests.
 * 429 responses are expected once web throttle (RESILIENCE_WEB_THROTTLE_PER_MINUTE) is exceeded.
 * Exit code 1 only if any 5xx or exception occurs.
 */
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require_once $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$iterations = (int) ($argv[1] ?? 50);
$paths = ['/', '/login', '/health', '/ping'];
$total = $iterations * count($paths);
$ok = 0;
$rateLimited = 0;  // 429 = expected under throttle
$serverError = 0;   // 5xx = real failure
$other = 0;
$start = microtime(true);

echo "Stress test: {$iterations} iterations x ".count($paths)." paths = {$total} requests\n";

for ($i = 0; $i < $iterations; $i++) {
    foreach ($paths as $path) {
        try {
            $req = Illuminate\Http\Request::create('http://127.0.0.1'.$path, 'GET');
            $res = $kernel->handle($req);
            $code = $res->getStatusCode();
            $kernel->terminate($req, $res);
            if ($code >= 200 && $code < 400) {
                $ok++;
            } elseif ($code === 429) {
                $rateLimited++;
            } elseif ($code >= 500) {
                $serverError++;
            } else {
                $other++;
            }
        } catch (Throwable $e) {
            $serverError++;
            echo "FAIL $path: ".$e->getMessage()."\n";
        }
    }
    if (($i + 1) % 10 === 0) {
        echo '  '.($i + 1)." / $iterations iterations\n";
    }
}

$elapsed = round(microtime(true) - $start, 2);
$rps = $total > 0 ? round($total / $elapsed, 1) : 0;
echo "\nDone: {$total} requests in {$elapsed}s (~{$rps} req/s). OK={$ok}, 429={$rateLimited}, 5xx/other={$serverError}, other={$other}\n";
exit($serverError > 0 ? 1 : 0);
