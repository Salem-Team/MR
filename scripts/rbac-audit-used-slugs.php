<?php

$m = require __DIR__.'/../config/permissions_modules.php';
$registry = [];
foreach ($m as $mod => $actions) {
    foreach (array_keys($actions) as $a) {
        $registry[] = $mod.'.'.$a;
    }
}
$registry = array_flip($registry);

$dirs = [__DIR__.'/../app/Http/Controllers', __DIR__.'/../routes'];
$used = [];
foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($it as $f) {
        if (! $f->isFile() || $f->getExtension() !== 'php') {
            continue;
        }
        $c = file_get_contents($f->getPathname());
        if (preg_match_all("/authorize\\('([a-z0-9_.]+)'/", $c, $mm)) {
            foreach ($mm[1] as $s) {
                $used[$s] = true;
            }
        }
        if (preg_match_all("/Gate::authorize\\('([a-z0-9_.]+)'/", $c, $mm2)) {
            foreach ($mm2[1] as $s) {
                $used[$s] = true;
            }
        }
    }
}

$missing = array_diff(array_keys($used), array_keys($registry));
sort($missing);
echo 'Missing from registry: '.count($missing).PHP_EOL;
foreach ($missing as $x) {
    echo $x.PHP_EOL;
}
