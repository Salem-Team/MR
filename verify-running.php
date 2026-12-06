<?php

/**
 * تحقق سريع: أن الباك اند يستجيب على المنفذ 8000
 * التشغيل: php verify-running.php
 */
$base = 'http://127.0.0.1:8000';
$checks = [
    '/' => 'الرئيسية (لاندينج)',
    '/login' => 'تسجيل الدخول',
];

echo "التحقق من استجابة المشروع على {$base}\n";
echo str_repeat('-', 50)."\n";

$ok = 0;
foreach ($checks as $path => $label) {
    $url = $base.$path;
    $ctx = stream_context_create(['http' => ['timeout' => 5]]);
    $headers = @get_headers($url, 1, $ctx);
    $status = $headers ? (string) $headers[0] : 'لا استجابة';
    $code = preg_match('/\d{3}/', $status, $m) ? $m[0] : '?';
    $success = ($code === '200' || $code === '302');
    if ($success) {
        $ok++;
    }
    echo sprintf("[%s] %s => %s (%s)\n", $success ? '✓' : '✗', $label, $code, $status);
}

echo str_repeat('-', 50)."\n";
echo $ok === count($checks) ? "النتيجة: كل الفحوصات نجحت.\n" : 'النتيجة: فشل '.(count($checks) - $ok)." فحص.\n";
exit($ok === count($checks) ? 0 : 1);
