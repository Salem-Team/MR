#!/usr/bin/env php
<?php

/**
 * تشغيل EXPLAIN (أو EXPLAIN QUERY PLAN لـ SQLite) على استعلامات HR/CRM النموذجية.
 *
 *   php scripts/db-explain-queries.php
 */

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conn = DB::connection();
$driver = $conn->getDriverName();

echo "Driver: {$driver}\n\n";

$q = User::query()->whereHrEmployeesRoster()->where('status', 'active');
$sql = $q->toSql();
$bindings = $q->getBindings();
$explained = $driver === 'sqlite'
    ? $conn->select('EXPLAIN QUERY PLAN '.$sql, $bindings)
    : $conn->select('EXPLAIN '.$sql, $bindings);

foreach ($explained as $row) {
    echo json_encode((array) $row, JSON_UNESCAPED_UNICODE)."\n";
}

echo "\nDone.\n";
