<?php

namespace App\Services\Finance;

use App\Models\Finance\AccountBalance;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\FiscalPeriod;
use Illuminate\Support\Facades\Schema;

class AccountBalanceService
{
    /**
     * Update account balance
     */
    public function updateBalance(
        int $accountId,
        int $fiscalPeriodId,
        float $debitAmount = 0,
        float $creditAmount = 0
    ): AccountBalance {
        $balance = AccountBalance::getOrCreateBalance($accountId, $fiscalPeriodId);
        $balance->updateFromLine($debitAmount, $creditAmount);

        return $balance;
    }

    /**
     * Recalculate all balances for a period
     */
    public function recalculatePeriodBalances(FiscalPeriod $period): void
    {
        $query = ChartOfAccount::query()->active();
        if (Schema::hasColumn((new ChartOfAccount)->getTable(), 'tenant_id') && $period->tenant_id !== null) {
            $query->where('tenant_id', $period->tenant_id);
        }

        foreach ($query->get() as $account) {
            $balance = AccountBalance::getOrCreateBalance($account->id, $period->id);
            $balance->recalculateFromEntries();
        }
    }

    /**
     * Get balance for account and period
     */
    public function getBalance(int $accountId, ?FiscalPeriod $period = null): float
    {
        $period = $period ?? FiscalPeriod::getCurrentPeriod();

        if (! $period) {
            $account = ChartOfAccount::find($accountId);

            return $account?->current_balance ?? 0;
        }

        $balance = AccountBalance::where('account_id', $accountId)
            ->where('fiscal_period_id', $period->id)
            ->first();

        return $balance?->net_balance ?? 0;
    }
}
