<?php

/**
 * تشغيل EXPLAIN على استعلامات شائعة (موظفون، فواتير، قيود).
 * الاستخدام: php scripts/explain-heavy-queries.php
 *
 * على MySQL/MariaDB يطبع نوع الجدول والمفاتيح؛ على SQLite يطبع QUERY PLAN.
 */
$base = dirname(__DIR__);
require $base.'/vendor/autoload.php';
$app = require_once $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

try {
    DB::connection()->getPdo();
} catch (Throwable $e) {
    fwrite(STDERR, 'Database unreachable: '.$e->getMessage()."\nRun this script on a machine with DB up (or use sqlite .env for local).\n");
    exit(0);
}

$driver = DB::connection()->getDriverName();

$queries = [
    'users_hr_roster_sample' => function () {
        if (! Schema::hasTable('users')) {
            return null;
        }

        return 'SELECT id, name, email FROM users WHERE deleted_at IS NULL LIMIT 15';
    },
    'invoices_by_client_status' => function () {
        if (! Schema::hasTable('invoices')) {
            return null;
        }

        return 'SELECT id FROM invoices WHERE client_id = 1 AND status = "draft" LIMIT 20';
    },
    'journal_entry_lines_by_account' => function () {
        if (! Schema::hasTable('journal_entry_lines')) {
            return null;
        }

        return 'SELECT id FROM journal_entry_lines WHERE account_id = 1 LIMIT 20';
    },
    'tasks_by_project_status' => function () {
        if (! Schema::hasTable('tasks')) {
            return null;
        }

        return 'SELECT id FROM tasks WHERE project_id = 1 AND status = "todo" LIMIT 25';
    },
    'projects_by_client' => function () {
        if (! Schema::hasTable('projects')) {
            return null;
        }

        return 'SELECT id FROM projects WHERE client_id = 1 LIMIT 25';
    },
    'leaves_by_user_status' => function () {
        if (! Schema::hasTable('leaves')) {
            return null;
        }

        return 'SELECT id FROM leaves WHERE user_id = 1 AND status = "pending" LIMIT 25';
    },
];

foreach ($queries as $label => $builder) {
    $sql = $builder();
    if ($sql === null) {
        echo "[skip] {$label} — table missing\n";

        continue;
    }
    echo "\n=== {$label} ===\n";
    try {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select('EXPLAIN '.$sql);
        } elseif ($driver === 'sqlite') {
            $rows = DB::select('EXPLAIN QUERY PLAN '.$sql);
        } else {
            echo "  (EXPLAIN not run for driver: {$driver})\n";

            continue;
        }
        foreach ($rows as $row) {
            echo '  '.json_encode((array) $row, JSON_UNESCAPED_UNICODE)."\n";
        }
    } catch (Throwable $e) {
        echo '  [error] '.$e->getMessage()."\n";
    }
}

echo "\nDone. Adjust SQL in this script to match hot paths from slow query log.\n";
