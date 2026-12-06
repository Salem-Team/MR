<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class AccountBalance extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'account_id',
        'fiscal_period_id',
        'debit_balance',
        'credit_balance',
        'net_balance',
    ];

    protected $casts = [
        'debit_balance' => 'decimal:2',
        'credit_balance' => 'decimal:2',
        'net_balance' => 'decimal:2',
    ];

    /**
     * Get the account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /**
     * Get the fiscal period
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    /**
     * Update balance from journal entry line
     */
    public function updateFromLine(float $debitAmount, float $creditAmount): void
    {
        $this->debit_balance += $debitAmount;
        $this->credit_balance += $creditAmount;

        $this->calculateNetBalance();
        $this->save();
    }

    /**
     * Calculate net balance based on account normal balance
     */
    public function calculateNetBalance(): void
    {
        $account = $this->account;

        if (! $account) {
            return;
        }

        if ($account->normal_balance === 'Debit') {
            // For debit accounts: net = debit - credit
            $this->net_balance = $this->debit_balance - $this->credit_balance;
        } else {
            // For credit accounts: net = credit - debit
            $this->net_balance = $this->credit_balance - $this->debit_balance;
        }
    }

    /**
     * Get or create balance for account and period
     */
    public static function getOrCreateBalance(int $accountId, int $fiscalPeriodId): self
    {
        $defaults = [
            'debit_balance' => 0,
            'credit_balance' => 0,
            'net_balance' => 0,
        ];

        $tenantId = null;
        if (Schema::hasColumn((new static)->getTable(), 'tenant_id')) {
            $period = FiscalPeriod::withoutGlobalScope('tenant')->find($fiscalPeriodId);
            if ($period?->tenant_id !== null) {
                $tenantId = (int) $period->tenant_id;
                $defaults['tenant_id'] = $tenantId;
            }
        }

        $balance = static::withoutGlobalScope('tenant')->firstOrCreate(
            [
                'account_id' => $accountId,
                'fiscal_period_id' => $fiscalPeriodId,
            ],
            $defaults
        );

        if ($tenantId !== null && $balance->tenant_id === null) {
            $balance->update(['tenant_id' => $tenantId]);
        }

        return $balance;
    }

    /**
     * Recalculate balance from all journal entries
     */
    public function recalculateFromEntries(): void
    {
        $period = $this->fiscalPeriod;
        if (! $period) {
            return;
        }

        $lines = JournalEntryLine::whereHas('journalEntry', function ($query) use ($period) {
            $query->where('fiscal_period_id', $period->id)
                ->where('status', 'posted');
            if ($this->tenant_id !== null) {
                $query->where('tenant_id', $this->tenant_id);
            }
        })
            ->where('account_id', $this->account_id)
            ->get();

        $this->debit_balance = $lines->sum('debit_amount');
        $this->credit_balance = $lines->sum('credit_amount');
        $this->calculateNetBalance();
        $this->save();
    }
}
