<?php

namespace App\Services\ErpBrain;

use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Services\Finance\ReportService;

/**
 * Phase 4 — Accounting Intelligence.
 * Verifies financial calculations, journal entries, custody, expenses, report accuracy.
 */
class AccountingIntelligence
{
    public function __construct(
        private SmartAlertService $alerts,
        private ReportService $reportService
    ) {}

    public function run(): array
    {
        $results = [
            'posted_balanced' => $this->checkPostedEntriesBalanced(),
            'trial_balance' => $this->checkTrialBalance(),
            'journal_lines_consistency' => $this->checkJournalLinesConsistency(),
            'fiscal_period' => $this->checkFiscalPeriod(),
        ];
        $failed = 0;
        foreach ($results as $r) {
            if (isset($r['ok']) && $r['ok'] === false) {
                $failed++;
            }
        }
        if ($failed > 0) {
            $this->alerts->raise(
                SmartAlertService::SEVERITY_ERROR,
                SmartAlertService::CATEGORY_FINANCIAL,
                'عدم اتساق محاسبي',
                'فشل فحوصات الذكاء المحاسبي. راجع التقارير المالية وقم بتشغيل finance:audit.',
                'AccountingIntelligence',
                $results,
                url('/finance/reports')
            );
        }

        return $results;
    }

    protected function checkPostedEntriesBalanced(): array
    {
        $entries = JournalEntry::where('status', 'posted')->get();
        $unbalanced = [];
        foreach ($entries as $entry) {
            $debit = (float) $entry->total_debit;
            $credit = (float) $entry->total_credit;
            if (abs($debit - $credit) >= 0.01) {
                $unbalanced[] = ['id' => $entry->id, 'entry_number' => $entry->entry_number];
            }
        }

        return [
            'ok' => count($unbalanced) === 0,
            'total_posted' => $entries->count(),
            'unbalanced' => $unbalanced,
        ];
    }

    protected function checkTrialBalance(): array
    {
        $period = FiscalPeriod::getCurrentPeriod();
        if (! $period) {
            return ['ok' => true, 'message' => 'no_current_period'];
        }
        try {
            $data = $this->reportService->getTrialBalance($period, null, null);
            $isBalanced = $data['is_balanced'] ?? false;

            return [
                'ok' => $isBalanced,
                'total_debit' => $data['total_debit'] ?? 0,
                'total_credit' => $data['total_credit'] ?? 0,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function checkJournalLinesConsistency(): array
    {
        $entries = JournalEntry::where('status', 'posted')->with('lines')->get();
        $mismatches = [];
        foreach ($entries as $entry) {
            $sumDebit = $entry->lines->sum('debit_amount');
            $sumCredit = $entry->lines->sum('credit_amount');
            if (abs($sumDebit - (float) $entry->total_debit) >= 0.01 || abs($sumCredit - (float) $entry->total_credit) >= 0.01) {
                $mismatches[] = $entry->id;
            }
        }

        return ['ok' => count($mismatches) === 0, 'mismatch_entry_ids' => $mismatches];
    }

    protected function checkFiscalPeriod(): array
    {
        $period = FiscalPeriod::getCurrentPeriod();

        return ['ok' => true, 'current_period_id' => $period?->id];
    }
}
