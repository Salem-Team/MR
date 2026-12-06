<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo 'roles count='.\App\Models\Role::query()->count()."\n";
echo 'user_role count='.\Illuminate\Support\Facades\DB::table('user_role')->count()."\n";
