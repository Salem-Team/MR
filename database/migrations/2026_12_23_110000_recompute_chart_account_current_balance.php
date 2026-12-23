<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** current_balance = الافتتاحي + صافي الأسطر المرحّلة (آمنة للتكرار). */
return new class extends Migration
{
    public function up(): void
    {
        $net = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')
            ->when(DB::getSchemaBuilder()->hasColumn('journal_entries', 'deleted_at'), fn ($q) => $q->whereNull('e.deleted_at'))
            ->when(DB::getSchemaBuilder()->hasColumn('journal_entry_lines', 'deleted_at'), fn ($q) => $q->whereNull('l.deleted_at'))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit_amount - l.credit_amount) as net')
            ->pluck('net', 'account_id');

        foreach (DB::table('chart_of_accounts')->get(['id', 'account_type', 'opening_balance']) as $account) {
            $sign = in_array($account->account_type, ['assets', 'expenses'], true) ? 1 : -1;
            DB::table('chart_of_accounts')->where('id', $account->id)->update([
                'current_balance' => round((float) $account->opening_balance + $sign * (float) ($net[$account->id] ?? 0), 2),
            ]);
        }
    }

    public function down(): void {}
};
