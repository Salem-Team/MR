<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$u = App\Models\User::query()->where('email', 'qa.super@tenant.example.test')->first();
if (! $u) {
    echo "NO_USER\n";
    exit(1);
}
echo 'must_change_password='.((int) ($u->must_change_password ?? 0))."\n";
echo 'status='.($u->status ?? '')."\n";
echo 'role='.($u->role ?? '')."\n";
echo 'is_superadmin='.($u->isSuperAdmin() ? '1' : '0')."\n";
echo 'can_dashboard.view='.($u->can('dashboard.view') ? '1' : '0')."\n";
