<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntryLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'description',
        'debit_amount',
        'credit_amount',
        'notes',
        'line_order',
        'cost_center_id',
        'branch_id',
        'analysis_id',
        'supplier_id',
        'client_id',
        'tax_rate',
        'tax_amount',
        'is_tax_line',
    ];

    protected $casts = [
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'line_order' => 'integer',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'is_tax_line' => 'boolean',
    ];

    /**
     * Get the journal entry
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * Get the account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(AccountAnalysis::class);
    }

    /**
     * Get the net amount (debit - credit)
     */
    public function getNetAmountAttribute(): float
    {
        return $this->debit_amount - $this->credit_amount;
    }

    /**
     * Check if this is a debit line
     */
    public function isDebit(): bool
    {
        return $this->debit_amount > 0;
    }

    /**
     * Check if this is a credit line
     */
    public function isCredit(): bool
    {
        return $this->credit_amount > 0;
    }

    /** سياسة مركز التكلفة للحساب. قيود العكس والإقفال تتبع الأرصدة كما هي فلا تُفحص. */
    private function assertCostCenterPolicy(): void
    {
        if ($this->exists && ! $this->isDirty(['account_id', 'cost_center_id'])) {
            return;
        }
        $account = ChartOfAccount::find($this->account_id);
        if (! $account || $this->journalEntry?->reference_type === 'journal_entry_reversal' || $this->journalEntry?->entry_type === 'Closing') {
            return;
        }
        $error = match (true) {
            $account->cost_center_policy === 'required' && ! $this->cost_center_id => 'مركز التكلفة إلزامي',
            $account->cost_center_policy === 'not_accepted' && (bool) $this->cost_center_id => 'لا يقبل مركز تكلفة',
            default => null,
        };
        if ($error) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lines' => "الحساب {$account->account_code} - {$account->account_name}: {$error}",
            ]);
        }
    }

    private function assertAnalysisBelongsToAccount(): void
    {
        if (! $this->analysis_id || ($this->exists && ! $this->isDirty(['account_id', 'analysis_id']))) {
            return;
        }
        if (! AccountAnalysis::whereKey($this->analysis_id)->where('account_id', $this->account_id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['lines' => 'التحليل المختار لا يتبع الحساب']);
        }
    }

    /**
     * Boot method to handle model events
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $line) {
            // العكس يحمل فرع الأصل كما هو، ولو كان بلا فرع
            if (! array_key_exists('branch_id', $line->getAttributes())) {
                $line->branch_id = \App\Support\FinanceBranch::forLine($line->account_id, $line->cost_center_id, $line->journalEntry?->branch_id);
            }
        });

        static::saving(function (self $line) {
            $line->assertCostCenterPolicy();
            $line->assertAnalysisBelongsToAccount();
        });

        static::saved(function ($line) {
            // Recalculate journal entry totals when line is saved
            $line->journalEntry->recalculateTotals();
        });

        static::deleted(function ($line) {
            // Recalculate journal entry totals when line is deleted
            if ($line->journalEntry) {
                $line->journalEntry->recalculateTotals();
            }
        });
    }
}
