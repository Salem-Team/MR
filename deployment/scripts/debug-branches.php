<?php

require '/var/www/dar-elkhebra/vendor/autoload.php';
$app = require '/var/www/dar-elkhebra/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$branches = app(\App\Services\Seo\SeoService::class)->branches();
$json = json_encode($branches, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    echo 'JSON_ENCODE_FAIL: '.json_last_error_msg()."\n";
    foreach ($branches as $i => $branch) {
        foreach ($branch as $k => $v) {
            if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                echo "bad utf8 branch[$i][$k]\n";
            }
        }
    }
    exit(1);
}

echo "OK branches=".count($branches)." bytes=".strlen($json)."\n";
echo substr($json, 0, 400)."\n";
