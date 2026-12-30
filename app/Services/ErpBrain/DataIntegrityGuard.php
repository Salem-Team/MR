<?php

namespace App\Services\ErpBrain;

use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntryLine;

/**
 * Phase 9 — Data Integrity Protection.
 * Prevents/Detects duplicate records, invalid relations, broken references.
 */
class DataIntegrityGuard
{
    public function __construct(
        private SmartAlertService $alerts
    ) {}

    public function run(): array
    {
        $results = [
            'orphan_invoice_clients' => $this->checkOrphanInvoiceClients(),
            'orphan_journal_lines' => $this->checkOrphanJournalLines(),
            'duplicate_invoice_numbers' => $this->checkDuplicateInvoiceNumbers(),
        ];

        $issues = 0;
        foreach ($results as $r) {
            if (isset($r['issues_count']) && $r['issues_count'] > 0) {
                $issues += $r['issues_count'];
            }
        }
        if ($issues > 0) {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_WARNING,
                SmartAlertService::CATEGORY_DATA_INTEGRITY,
                'مخالفات سلامة البيانات',
                "تم اكتشاف {$issues} مشكلة محتملة في سلامة البيانات.",
                'DataIntegrityGuard',
                $results,
                url('/ai-erp-brain')
            );
        }

        return $results;
    }

    protected function checkOrphanInvoiceClients(): array
    {
        $count = Invoice::whereNotNull('client_id')->whereDoesntHave('client')->count();

        return ['ok' => $count === 0, 'issues_count' => $count];
    }

    protected function checkOrphanJournalLines(): array
    {
        $count = JournalEntryLine::whereDoesntHave('journalEntry')->count();

        return ['ok' => $count === 0, 'issues_count' => $count];
    }

    protected function checkDuplicateInvoiceNumbers(): array
    {
        $duplicates = Invoice::select('invoice_number')
            ->selectRaw('COUNT(*) as c')
            ->groupBy('invoice_number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('c', 'invoice_number')
            ->toArray();
        $issuesCount = array_sum($duplicates) - count($duplicates); // extra occurrences

        return ['ok' => $issuesCount === 0, 'issues_count' => $issuesCount, 'duplicate_numbers' => array_keys($duplicates)];
    }
}
