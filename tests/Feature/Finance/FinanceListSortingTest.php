<?php

namespace Tests\Feature\Finance;

use Illuminate\Support\Facades\DB;

class FinanceListSortingTest extends FinanceAuditTestCase
{
    public function test_lists_follow_the_requested_sort_and_ignore_unknown_columns(): void
    {
        $base = ['tenant_id' => $this->tenant, 'created_at' => now(), 'updated_at' => now()];
        foreach ([200, 300, 100] as $i => $amount) {
            DB::table('journal_entries')->insert($base + [
                'entry_number' => "SORT-$i", 'entry_date' => now()->toDateString(), 'description' => 'قيد', 'status' => 'draft',
                'total_debit' => $amount, 'total_credit' => $amount, 'created_by' => $this->admin->id,
            ]);
            DB::table('reconciliations')->insert($base + [
                'reconciliation_type' => 'Bank', 'reconciliation_date' => now()->toDateString(), 'status' => 'Pending',
                'system_balance' => $amount, 'actual_balance' => $amount, 'difference' => 0,
            ]);
        }
        $this->period(now()->addYear(), 'Open');
        $this->period(now()->subYear(), 'Open');

        foreach ([
            ['journal-entries', 'entries', 'total_debit'],
            ['chart-of-accounts', 'accounts', 'account_name'],
            ['reconciliations', 'reconciliations', 'system_balance'],
            ['fiscal-periods', 'periods', 'start_date'],
        ] as [$url, $prop, $column]) {
            $values = fn (string $query) => array_column(
                $this->get("/finance/$url?per_page=100&$query")->assertOk()->viewData('page')['props'][$prop]['data'],
                $column,
            );
            $asc = $values("sort=$column&direction=asc");
            $sorted = $asc;
            sort($sorted);

            $this->assertGreaterThan(1, count(array_unique($asc)), $url);
            $this->assertSame($sorted, $asc, $url);
            $this->assertSame(array_reverse($sorted), $values("sort=$column&direction=desc"), $url);
            $this->assertSame($values(''), $values('sort=no_such_column&direction=asc'), $url);
        }
    }
}
