<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (\App\Models\User::query()->orderBy('email')->get(['id', 'email', 'role']) as $u) {
    echo $u->email."\t".$u->role."\troles_pivot=".$u->roles()->count()."\n";
}
