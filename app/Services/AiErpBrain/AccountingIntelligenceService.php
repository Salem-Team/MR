<?php

namespace App\Services\AiErpBrain;

use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\JournalEntry;
use App\Services\Finance\ReportService;
use Illuminate\Support\Facades\Artisan;

/**
 * Phase 4 — Accounting Intelligence.
 * Verifies financial calculations, journal entries, custody tracking, expense workflows, report accuracy.
 */
class AccountingIntelligenceService
{
    protected array $findings = [];

    public function run(): array
    {
        $this->findings = [];
        $this->checkPostedEntriesBalanced();
        $this->checkJournalEntryLinesConsistency();
        $this->checkTrialBalance();
        $this->checkDraftEntriesHaveEnoughLines();
        $this->runFinancialAuditCommand();

        return [
            'ok' => empty($this->findings),
            'findings' => $this->findings,
        ];
    }

    protected function checkPostedEntriesBalanced(): void
    {
        $entries = JournalEntry::where('status', 'posted')->get();
        foreach ($entries as $entry) {
            $debit = (float) $entry->total_debit;
            $credit = (float) $entry->total_credit;
            if (abs($debit - $credit) >= 0.01) {
                $this->findings[] = [
                    'type' => 'unbalanced_entry',
                    'message' => "Posted entry #{$entry->id} ({$entry->entry_number}) debit={$debit}, credit={$credit}",
                    'entry_id' => $entry->id,
                ];
            }
        }
    }

    protected function checkJournalEntryLinesConsistency(): void
    {
        $entries = JournalEntry::where('status', 'posted')->with('lines')->get();
        foreach ($entries as $entry) {
            $sumDebit = $entry->lines->sum('debit_amount');
            $sumCredit = $entry->lines->sum('credit_amount');
            $entryDebit = (float) $entry->total_debit;
            $entryCredit = (float) $entry->total_credit;
            if (abs($sumDebit - $entryDebit) >= 0.01 || abs($sumCredit - $entryCredit) >= 0.01) {
                $this->findings[] = [
                    'type' => 'lines_mismatch',
                    'message' => "Entry #{$entry->id} line totals do not match entry totals",
                    'entry_id' => $entry->id,
                ];
            }
        }
    }

    protected function checkTrialBalance(): void
    {
        $period = FiscalPeriod::getCurrentPeriod();
        if (! $period) {
            return;
        }
        try {
            $reportService = app(ReportService::class);
            $data = $reportService->getTrialBalance($period, null, null);
            $isBalanced = $data['is_balanced'] ?? false;
            if (! $isBalanced && isset($data['total_debit'], $data['total_credit'])) {
                $diff = abs((float) $data['total_debit'] - (float) $data['total_credit']);
                if ($diff >= 0.01) {
                    $this->findings[] = [
                        'type' => 'trial_balance_unbalanced',
                        'message' => "Trial balance not balanced: debit={$data['total_debit']}, credit={$data['total_credit']}",
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'trial_balance_error', 'message' => $e->getMessage()];
        }
    }

    protected function checkDraftEntriesHaveEnoughLines(): void
    {
        $drafts = JournalEntry::where('status', 'draft')->withCount('lines')->get();
        foreach ($drafts as $entry) {
            if ($entry->lines_count < 2) {
                $this->findings[] = [
                    'type' => 'draft_insufficient_lines',
                    'message' => "Draft entry #{$entry->id} has fewer than 2 lines",
                    'entry_id' => $entry->id,
                ];
            }
        }
    }

    protected function runFinancialAuditCommand(): void
    {
        try {
            $exitCode = Artisan::call('finance:audit');
            if ($exitCode !== 0) {
                $this->findings[] = [
                    'type' => 'finance_audit_failed',
                    'message' => 'Artisan finance:audit exited with code '.$exitCode,
                ];
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'finance_audit_exception', 'message' => $e->getMessage()];
        }
    }
}
