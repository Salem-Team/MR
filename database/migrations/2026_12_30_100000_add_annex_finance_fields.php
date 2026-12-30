<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'cheques' => ['project_id', 'cost_center_id'],
        'cash_transfers' => ['project_id', 'cost_center_id'],
        'supplier_invoices' => ['cost_center_id'],
        'petty_cashes' => ['cost_center_id'],
        'payments' => ['counter_account_id'],
        'journal_entry_lines' => ['client_id'],
        'bank_instruments' => ['bank_contact'],
        'bank_instrument_movements' => ['account_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $t) use ($column) {
                    $column === 'bank_contact' ? $t->string($column)->nullable() : $t->unsignedBigInteger($column)->nullable()->index();
                });
            }
        }

        // سندات الشيكات العامة وحركات التسهيلات التي سبقت هذا التعديل
        \App\Services\Finance\VoucherService::backfill();
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach (array_diff($columns, ['bank_contact']) as $column) {
                    $t->dropIndex("{$table}_{$column}_index");
                }
                $t->dropColumn($columns);
            });
        }
    }
};
