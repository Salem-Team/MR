<?php

namespace App\Services\AiErpBrain;

use App\Models\Custody;
use App\Models\Finance\Expense;
use App\Models\User;

/**
 * Phase 5 — Employee Activity Analysis.
 * Tracks expenses, custody spending, and flags unusual behavior.
 */
class EmployeeActivityService
{
    protected array $findings = [];

    /** Threshold: flag if a single expense is above this amount (configurable via env/cache). */
    protected float $largeExpenseThreshold = 10000;

    /** Flag if custody total exceeds this. */
    protected float $largeCustodyThreshold = 50000;

    public function run(): array
    {
        $this->findings = [];
        $this->checkLargeExpenses();
        $this->checkCustodyTotals();
        $this->checkRecentActivitySpikes();

        return [
            'ok' => empty($this->findings),
            'findings' => $this->findings,
        ];
    }

    protected function checkLargeExpenses(): void
    {
        if (! class_exists(Expense::class)) {
            return;
        }
        try {
            $large = Expense::where('amount', '>=', $this->largeExpenseThreshold)->orderByDesc('amount')->limit(20)->get(['id', 'amount', 'user_id', 'created_at']);
            foreach ($large as $exp) {
                $this->findings[] = [
                    'type' => 'large_expense',
                    'severity' => 'info',
                    'message' => "Large expense: #{$exp->id} amount {$exp->amount}",
                    'meta' => ['expense_id' => $exp->id, 'amount' => $exp->amount, 'user_id' => $exp->user_id],
                ];
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'expense_check_error', 'message' => $e->getMessage()];
        }
    }

    protected function checkCustodyTotals(): void
    {
        if (! class_exists(Custody::class)) {
            return;
        }
        try {
            $custodies = Custody::query()->selectRaw('id, user_id, amount, status')->get();
            foreach ($custodies as $c) {
                $amount = (float) $c->amount;
                if ($amount >= $this->largeCustodyThreshold) {
                    $this->findings[] = [
                        'type' => 'large_custody',
                        'severity' => 'info',
                        'message' => "Large custody #{$c->id} amount {$amount}",
                        'meta' => ['custody_id' => $c->id, 'user_id' => $c->user_id],
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->findings[] = ['type' => 'custody_check_error', 'message' => $e->getMessage()];
        }
    }

    protected function checkRecentActivitySpikes(): void
    {
        // Placeholder: could compare audit_log count per user last 24h vs baseline
    }
}
