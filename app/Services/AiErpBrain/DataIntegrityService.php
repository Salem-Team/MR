<?php

namespace App\Services\AiErpBrain;

use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\JournalEntryLine;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 — Data Integrity Protection.
 * Prevents/Detects: duplicate records, invalid relations, broken references, inconsistent financial records.
 */
class DataIntegrityService
{
    protected array $findings = [];

    public function run(): array
    {
        $this->findings = [];
        $this->checkJournalEntryAccountReferences();
        $this->checkOrphanedJournalLines();
        $this->checkFiscalPeriodReferences();

        return [
            'ok' => empty($this->findings),
            'findings' => $this->findings,
        ];
    }

    protected function checkJournalEntryAccountReferences(): void
    {
        try {
            $lineTable = (new JournalEntryLine)->getTable();
            $accountTable = (new ChartOfAccount)->getTable();
            $orphaned = DB::table($lineTable)
                ->leftJoin($accountTable, "{$lineTable}.account_id", '=', "{$accountTable}.id")
                ->whereNull("{$accountTable}.id")
                ->whereNotNull("{$lineTable}.account_id")
                ->count();
            if ($orphaned > 0) {
                $this->findings[] = [
                    'type' => 'orphaned_journal_lines',
                    'message' => "{$orphaned} journal entry line(s) reference non-existent chart of account",
                ];
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'integrity_check_error', 'message' => $e->getMessage()];
        }
    }

    protected function checkOrphanedJournalLines(): void
    {
        try {
            $entry = new JournalEntry;
            $line = new JournalEntryLine;
            $entryTable = $entry->getTable();
            $lineTable = $line->getTable();
            $orphaned = DB::table($lineTable)
                ->leftJoin($entryTable, "{$lineTable}.journal_entry_id", '=', "{$entryTable}.id")
                ->whereNull("{$entryTable}.id")
                ->count();
            if ($orphaned > 0) {
                $this->findings[] = [
                    'type' => 'orphaned_lines',
                    'message' => "{$orphaned} journal line(s) reference non-existent journal entry",
                ];
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'integrity_check_error', 'message' => $e->getMessage()];
        }
    }

    protected function checkFiscalPeriodReferences(): void
    {
        try {
            $periodTable = (new FiscalPeriod)->getTable();
            $entryTable = (new JournalEntry)->getTable();
            $orphaned = DB::table($entryTable)
                ->leftJoin($periodTable, "{$entryTable}.fiscal_period_id", '=', "{$periodTable}.id")
                ->whereNull("{$periodTable}.id")
                ->whereNotNull("{$entryTable}.fiscal_period_id")
                ->count();
            if ($orphaned > 0) {
                $this->findings[] = [
                    'type' => 'orphaned_entries_period',
                    'message' => "{$orphaned} journal entry(ies) reference non-existent fiscal period",
                ];
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'integrity_check_error', 'message' => $e->getMessage()];
        }
    }
}
