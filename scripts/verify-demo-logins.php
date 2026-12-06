<?php

/**
 * CLI: يتحقق من وجود حسابات الـ demo ونشاطها وكلمة المرور وربط user_role (للبيئات غير الإنتاج).
 * تشغيل: php scripts/verify-demo-logins.php
 */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (app()->environment('production')) {
    echo "Skipped: production\n";
    exit(0);
}

$expected = [
    'superadmin@admin.com' => 'admin123',
    'admin@demo.com' => 'admin',
    'client@demo.com' => 'client',
    'staff@demo.com' => 'staff',
    'employee@demo.com' => 'employee',
    'partner@demo.com' => 'partner',
];

$errors = [];
foreach ($expected as $email => $plain) {
    $u = \App\Models\User::query()->where('email', $email)->first();
    if (! $u) {
        $errors[] = "missing user: {$email}";

        continue;
    }
    if (! \Illuminate\Support\Facades\Hash::check($plain, $u->password)) {
        $errors[] = "wrong password hash: {$email}";
    }
    if (! $u->isActive()) {
        $errors[] = "inactive: {$email}";
    }
    $pivotCount = $u->roles()->count();
    if ($pivotCount < 1) {
        $errors[] = "no user_role pivot: {$email}";
    }
}

if ($errors === []) {
    echo 'OK: all '.count($expected)." accounts password+active+pivot\n";
    exit(0);
}

foreach ($errors as $e) {
    echo "FAIL: {$e}\n";
}
exit(1);
