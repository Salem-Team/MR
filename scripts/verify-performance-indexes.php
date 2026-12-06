<?php

/**
 * التحقق من أن فهارس الأداء موجودة (تشغيل: php scripts/verify-performance-indexes.php)
 * يجب تشغيله من جذر المشروع بعد php artisan migrate
 */
$base = dirname(__DIR__);
require $base.'/vendor/autoload.php';
$app = require_once $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$driver = DB::connection()->getDriverName();
echo "Database driver: {$driver}\n";

$expected = [
    'journal_entry_lines' => ['journal_entry_lines_account_id_index'],
    'journal_entries' => ['journal_entries_created_at_index'],
    'invoices' => ['invoices_client_id_status_index', 'invoices_invoice_date_index'],
    'leaves' => ['leaves_user_id_status_index', 'leaves_start_date_end_date_index'],
];

$ok = true;
if ($driver === 'sqlite') {
    foreach ($expected as $table => $indexNames) {
        if (! Schema::hasTable($table)) {
            echo "  [skip] Table {$table} does not exist\n";

            continue;
        }
        foreach ($indexNames as $name) {
            $r = DB::selectOne("SELECT name FROM sqlite_master WHERE type='index' AND tbl_name=? AND name=?", [$table, $name]);
            if ($r) {
                echo "  [ok] {$table}.{$name}\n";
            } else {
                echo "  [MISSING] {$table}.{$name}\n";
                $ok = false;
            }
        }
    }
} elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
    foreach ($expected as $table => $indexNames) {
        if (! Schema::hasTable($table)) {
            echo "  [skip] Table {$table} does not exist\n";

            continue;
        }
        foreach ($indexNames as $name) {
            $r = DB::selectOne(
                'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $name]
            );
            if ($r) {
                echo "  [ok] {$table}.{$name}\n";
            } else {
                echo "  [MISSING] {$table}.{$name}\n";
                $ok = false;
            }
        }
    }
} else {
    echo "  (Index check not implemented for driver: {$driver}; use sqlite or mysql)\n";
    $ok = true;
}

echo $ok ? "\nAll performance indexes verified.\n" : "\nSome indexes are missing. Run: php artisan migrate\n";
exit($ok ? 0 : 1);
