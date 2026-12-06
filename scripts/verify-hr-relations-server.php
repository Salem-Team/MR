<?php

/** One-shot: php scripts/verify-hr-relations-server.php — أو من السيرفر بعد cd للمشروع */
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$u = \App\Models\User::whereHrEmployeesRoster()
    ->whereNotNull('department_id')
    ->with(['department', 'designation'])
    ->first();
if (! $u) {
    $u = \App\Models\User::whereHrEmployeesRoster()->with(['department', 'designation'])->first();
}
if (! $u) {
    echo "no user\n";
    exit(1);
}
echo 'user_id='.$u->id.' department_id='.($u->department_id ?? 'null');
echo ' dept='.($u->department?->name ?? 'null');
echo ' designation_id='.($u->designation_id ?? 'null');
echo ' desig='.($u->designation?->name_ar ?? $u->designation?->name ?? 'null')."\n";
