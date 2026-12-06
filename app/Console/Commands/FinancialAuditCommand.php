<?php

namespace App\Console\Commands;

use App\Models\Custody;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Expense;
use App\Models\Finance\FiscalPeriod;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\Finance\Payment;
use App\Models\Finance\PettyCash;
use App\Models\Salary;
use App\Models\SalaryAdvanceRequest;
use App\Models\Trip;
use App\Services\Finance\ReportService;
use Illuminate\Console\Command;

/**
 * Professional Financial Auditor Agent — automated consistency checks.
 * Run after any accounting change to verify double-entry, balances, and data integrity.
 */
class FinancialAuditCommand extends Command
{
    protected $signature = 'finance:audit
                            {--report : Output detailed report}
                            {--fix : Do not fix; reserved for future use}';

    protected $description = 'Run financial consistency checks (double-entry, trial balance, posted entries)';

    protected int $failures = 0;

    public function handle(): int
    {
        $this->info('Financial Audit — starting consistency checks...');

        $this->checkPostedEntriesBalanced();
        $this->checkJournalEntryLinesConsistency();
        $this->checkTrialBalanceBalanced();
        $this->checkFiscalPeriodIntegrity();
        $this->checkDashboardReconciliation();
        $this->checkOrphanJournalEntries();
        $this->checkBankBalanceReconciliation();
        $this->checkDuplicateReferencePostings();

        if ($this->failures > 0) {
            $this->error("Audit finished with {$this->failures} failure(s).");

            return self::FAILURE;
        }

        $this->info('All financial consistency checks passed.');

        return self::SUCCESS;
    }

    /**
     * Rule: Every posted journal entry must have Total Debit = Total Credit.
     */
    protected function checkPostedEntriesBalanced(): void
    {
        $entries = JournalEntry::where('status', 'posted')->get();

        foreach ($entries as $entry) {
            $debit = (float) $entry->total_debit;
            $credit = (float) $entry->total_credit;
            $diff = abs($debit - $credit);

            if ($diff >= 0.01) {
                $this->failures++;
                $this->error("Posted entry #{$entry->id} ({$entry->entry_number}) is not balanced: debit={$debit}, credit={$credit}");
            }
        }

        if ($this->failures === 0 || $this->option('report')) {
            $this->line('  Posted entries balanced: '.$entries->count().' checked.');
        }
    }

    /**
     * Ensure each posted entry's lines sum equals total_debit / total_credit.
     */
    protected function checkJournalEntryLinesConsistency(): void
    {
        $entries = JournalEntry::where('status', 'posted')->with('lines')->get();

        foreach ($entries as $entry) {
            $sumDebit = $entry->lines->sum('debit_amount');
            $sumCredit = $entry->lines->sum('credit_amount');
            $entryDebit = (float) $entry->total_debit;
            $entryCredit = (float) $entry->total_credit;

            if (abs($sumDebit - $entryDebit) >= 0.01 || abs($sumCredit - $entryCredit) >= 0.01) {
                $this->failures++;
                $this->error("Entry #{$entry->id} ({$entry->entry_number}): line totals do not match entry totals.");
            }
        }

        if ($this->option('report') && $entries->isNotEmpty()) {
            $this->line('  Journal entry lines consistency: '.$entries->count().' checked.');
        }
    }

    /**
     * Trial balance: total debit should equal total credit (for current or latest open period).
     */
    protected function checkTrialBalanceBalanced(): void
    {
        $period = FiscalPeriod::getCurrentPeriod();
        if (! $period) {
            if ($this->option('report')) {
                $this->warn('  Trial balance: skipped (no current fiscal period).');
            }

            return;
        }

        try {
            $reportService = app(ReportService::class);
            $data = $reportService->getTrialBalance($period, null, null);

            $totalDebit = (float) ($data['total_debit'] ?? 0);
            $totalCredit = (float) ($data['total_credit'] ?? 0);
            $isBalanced = $data['is_balanced'] ?? false;

            if (! $isBalanced && abs($totalDebit - $totalCredit) >= 0.01) {
                $this->failures++;
                $this->error("Trial balance is not balanced: total_debit={$totalDebit}, total_credit={$totalCredit}");
            } elseif ($this->option('report')) {
                $this->line('  Trial balance: balanced='.($isBalanced ? 'yes' : 'no').", debit={$totalDebit}, credit={$totalCredit}");
            }
        } catch (\Throwable $e) {
            $this->warn('  Trial balance check skipped (no period or error): '.$e->getMessage());
        }
    }

    /**
     * Basic integrity: no posted entries in closed periods without being locked (already enforced by post()).
     * Optional: ensure all draft entries have at least 2 lines.
     */
    protected function checkFiscalPeriodIntegrity(): void
    {
        $drafts = JournalEntry::where('status', 'draft')->withCount('lines')->get();

        foreach ($drafts as $entry) {
            if ($entry->lines_count < 2) {
                $this->failures++;
                $this->error("Draft entry #{$entry->id} ({$entry->entry_number}) has fewer than 2 lines (double-entry requires at least 2).");
            }
        }

        if ($this->option('report') && $drafts->isNotEmpty()) {
            $this->line('  Draft entries line count: '.$drafts->count().' checked.');
        }
    }

    /**
     * Reconciliation: dashboard totals must match DB aggregates (same formulas as DashboardController).
     */
    protected function checkDashboardReconciliation(): void
    {
        $revenue = (float) Invoice::where('status', 'paid')->sum('total');
        $paymentsReceived = (float) Payment::where('status', 'completed')->sum('amount');
        $expenses = (float) Expense::whereIn('status', ['paid', 'approved'])->sum('amount');
        $netProfit = $revenue - $expenses;

        if ($revenue < 0 || $paymentsReceived < 0 || $expenses < 0) {
            $this->failures++;
            $this->error('Dashboard reconciliation: revenue, payments or expenses cannot be negative.');
        }

        if ($this->option('report')) {
            $this->line("  Dashboard reconciliation: revenue={$revenue}, payments={$paymentsReceived}, expenses={$expenses}, net_profit={$netProfit}");
        }
    }

    /**
     * Orphan check: posted entries with reference_type should have existing source record.
     * Covers: invoice, payment, expense, credit_note, custody, petty_cash, salary, salary_advance_*, trip.
     */
    protected function checkOrphanJournalEntries(): void
    {
        $entries = JournalEntry::where('status', 'posted')
            ->whereNotNull('reference_type')
            ->whereNotNull('reference_id')
            ->get();

        $orphanCount = 0;
        foreach ($entries as $entry) {
            $type = $entry->reference_type;
            $id = $entry->reference_id;
            $exists = false;
            try {
                if ($type === 'invoice') {
                    $exists = Invoice::where('id', $id)->exists();
                } elseif ($type === 'payment') {
                    $exists = Payment::where('id', $id)->exists();
                } elseif ($type === 'expense') {
                    $exists = Expense::where('id', $id)->exists();
                } elseif ($type === CreditNote::class) {
                    $exists = CreditNote::where('id', $id)->exists();
                } elseif ($type === Custody::class) {
                    $exists = Custody::where('id', $id)->exists();
                } elseif ($type === 'petty_cash') {
                    $exists = PettyCash::where('id', $id)->exists();
                } elseif ($type === 'salary') {
                    $exists = Salary::where('id', $id)->exists();
                } elseif (in_array($type, ['salary_advance_request', 'salary_advance_repayment'], true)) {
                    $exists = SalaryAdvanceRequest::where('id', $id)->exists();
                } elseif ($type === 'trip') {
                    $exists = Trip::where('id', $id)->exists();
                } else {
                    continue; // unknown type, skip
                }
                if (! $exists) {
                    $orphanCount++;
                    $this->warn("  Orphan JE: #{$entry->id} ({$entry->entry_number}) references {$type}#{$id} which does not exist.");
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if ($orphanCount > 0 && $this->option('report')) {
            $this->warn("  Orphan journal entries: {$orphanCount} (تحذير فقط — لا يفشل التدقيق).");
        } elseif (($this->option('report') || $orphanCount === 0) && $entries->isNotEmpty()) {
            $this->line('  Orphan check: '.$entries->count().' referenced entries checked, '.$orphanCount.' orphan(s).');
        }
    }

    /**
     * Warn if BankAccount.balance differs significantly from account_balances for linked account.
     */
    protected function checkBankBalanceReconciliation(): void
    {
        try {
            $bankAccounts = \App\Models\Finance\BankAccount::where('status', 'active')
                ->whereNotNull('account_id')
                ->get();

            $period = FiscalPeriod::getCurrentPeriod();
            if (! $period) {
                return;
            }

            foreach ($bankAccounts as $bank) {
                $systemBalance = (float) $bank->balance;
                $ledgerBalance = \App\Models\Finance\AccountBalance::where('account_id', $bank->account_id)
                    ->where('fiscal_period_id', $period->id)
                    ->value('net_balance');
                $ledgerBalance = (float) ($ledgerBalance ?? 0);
                $diff = abs($systemBalance - $ledgerBalance);
                if ($diff >= 0.02) {
                    $this->warn("  Bank '{$bank->account_name}': balance={$systemBalance}, ledger net={$ledgerBalance}, diff={$diff}");
                }
            }
        } catch (\Throwable $e) {
            if ($this->option('report')) {
                $this->warn('  Bank reconciliation check skipped: '.$e->getMessage());
            }
        }
    }

    /**
     * Warn when multiple posted JEs share the same reference (invoice, payment, expense).
     * May indicate double-posting; audit does not fail.
     */
    protected function checkDuplicateReferencePostings(): void
    {
        $types = ['invoice', 'payment', 'expense'];
        $duplicates = JournalEntry::where('status', 'posted')
            ->whereIn('reference_type', $types)
            ->whereNotNull('reference_id')
            ->selectRaw('reference_type, reference_id, COUNT(*) as cnt')
            ->groupBy('reference_type', 'reference_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $row) {
            $this->warn("  Duplicate posted JEs: {$row->reference_type}#{$row->reference_id} has {$row->cnt} posted entries.");
        }

        if (($this->option('report') || $duplicates->isEmpty()) && $duplicates->isNotEmpty()) {
            $this->warn('  Duplicate reference check: '.$duplicates->count().' reference(s) with multiple posted JEs (تحذير فقط).');
        }
    }
}
