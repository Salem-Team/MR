<?php

/**
 * Compare can: slugs in routes/*.php with config/permissions_modules.php (dotted slugs only).
 */
$m = require __DIR__.'/../config/permissions_modules.php';
$registry = [];
foreach ($m as $mod => $actions) {
    foreach (array_keys($actions) as $a) {
        $registry[$mod.'.'.$a] = true;
    }
}

$used = [];
foreach (glob(__DIR__.'/../routes/*.php') ?: [] as $routeFile) {
    $c = file_get_contents($routeFile);
    if (preg_match_all("/['\"]can:([a-z0-9_.]+)['\"]/", $c, $mm)) {
        foreach ($mm[1] as $s) {
            $used[$s] = true;
        }
    }
}

$missing = array_diff(array_keys($used), array_keys($registry));
sort($missing);

echo 'Route can:* slugs not in registry: '.count($missing).PHP_EOL;
foreach ($missing as $x) {
    echo '  '.$x.PHP_EOL;
}
