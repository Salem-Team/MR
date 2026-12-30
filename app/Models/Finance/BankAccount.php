<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BankAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'account_name',
        'bank_name',
        'account_number',
        'iban',
        'swift_code',
        'currency',
        'balance',
        'opening_balance',
        'status',
        'opening_date',
        'closing_date',
        'notes',
        'created_by',
        'account_id',
        'kind',
        'branch_id',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'opening_balance' => 'decimal:2',
            'opening_date' => 'date',
            'closing_date' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        // حسابات الشركة والقديمة بلا tenant_id
        static::addGlobalScope('tenant', function ($query) {
            if (($tid = ChartOfAccount::financeTenantId()) !== null) {
                $query->where(fn ($w) => $w->where('bank_accounts.tenant_id', $tid)->orWhereNull('bank_accounts.tenant_id'));
            }
        });

        static::saving(function ($bankAccount) {
            if ($bankAccount->followsLedger()) {
                $bankAccount->balance = $bankAccount->ledgerBalance();
            }
        });

        // رصيد الخزينة كله لفرعها: تغيير الفرع أو الحساب المربوط ينقل حركتها معه
        static::saved(function ($bankAccount) {
            if ($bankAccount->account_id && ($bankAccount->wasRecentlyCreated ? $bankAccount->branch_id : $bankAccount->wasChanged(['branch_id', 'account_id']))) {
                \Illuminate\Support\Facades\DB::table('journal_entry_lines')->where('account_id', $bankAccount->account_id)
                    ->update(['branch_id' => \App\Support\FinanceBranch::ofMoneyAccount($bankAccount->account_id)]);
            }
        });

        static::creating(function ($bankAccount) {
            $bankAccount->tenant_id ??= ChartOfAccount::financeTenantId();
            if (empty($bankAccount->created_by)) {
                $bankAccount->created_by = auth()->id();
            }
            if (empty($bankAccount->opening_date)) {
                $bankAccount->opening_date = now();
            }
            if (! $bankAccount->followsLedger() && empty($bankAccount->balance) && ! empty($bankAccount->opening_balance)) {
                $bankAccount->balance = $bankAccount->opening_balance;
            }
        });
    }

    /** قاعدة exists لا تمر بنطاق الموديل، فتعيده هنا. */
    public static function existsInFinanceContextRule(): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('bank_accounts', 'id')->where(function ($query) {
            if (($tid = ChartOfAccount::financeTenantId()) !== null) {
                $query->where(fn ($w) => $w->where('tenant_id', $tid)->orWhereNull('tenant_id'));
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the chart of account linked to this bank account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /**
     * Get payments made from this bank account
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get expenses paid from this bank account
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    public function scopeOfCurrency($query, string $currency)
    {
        return $query->where('currency', $currency);
    }

    public function scopeOfStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeSearch($query, ?string $search)
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('account_name', 'like', "%{$search}%")
                ->orWhere('bank_name', 'like', "%{$search}%")
                ->orWhere('account_number', 'like', "%{$search}%")
                ->orWhere('iban', 'like', "%{$search}%");
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'active' => 'نشط',
            'inactive' => 'غير نشط',
            'closed' => 'مغلق',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'active' => 'bg-green-100 text-green-800',
            'inactive' => 'bg-gray-100 text-gray-800',
            'closed' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Branch::class);
    }

    /**
     * البنك المربوط بحساب في الدليل رصيده من القيود المرحّلة عليه.
     * shortcut: حساب يشترك فيه أكثر من بنك لا تُعرف حركة كل بنك منه، فيبقى رصيده المخزّن حتى يُفصل لكل بنك حساب.
     */
    public function followsLedger(): bool
    {
        return $this->account_id && ! static::where('account_id', $this->account_id)->whereKeyNot($this->id)->exists();
    }

    /** مبلغ مستند بعملة هذا البنك: بنك الجنيه يستلم المعادل. */
    public function inOwnCurrency(float $amount, float $rate): float
    {
        return $this->currency === 'EGP' ? round($amount * $rate, 2) : $amount;
    }

    /** الدفاتر بالجنيه، فرصيد البنك المربوط بها بالجنيه مهما كانت عملته. */
    public function balanceCurrency(): string
    {
        return $this->followsLedger() ? 'EGP' : ($this->currency ?: 'EGP');
    }

    /** رصيد حساب الدليل، ومعه افتتاحي البنك إن لم يُسجَّل افتتاحي في الدليل (لا يُجمع الاثنان). */
    public function ledgerBalance(): float
    {
        $account = ChartOfAccount::withoutGlobalScopes()->find($this->account_id);
        $opening = (float) $account?->opening_balance ? 0 : (float) $this->opening_balance;

        return round((float) $account?->current_balance + $opening, 2);
    }

    /** الافتتاحي المكتوب في شاشة البنك هو افتتاحي حسابه في الدليل، وإلا ظهر في الخزينة وغاب عن الميزانية والتدفق النقدي. */
    public function pushOpeningToLedger(): void
    {
        if ($this->followsLedger() && ((float) $this->opening_balance || $this->wasChanged('opening_balance'))) {
            $this->account?->update(['opening_balance' => $this->opening_balance ?? 0]);
        }
    }

    /** الرصيد الدفتري للبنك المربوط في تاريخ معين. */
    public function bookBalance(string $date): float
    {
        $after = \App\Models\Finance\JournalEntryLine::where('account_id', $this->account_id)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')->whereDate('entry_date', '>', $date))
            ->selectRaw('COALESCE(SUM(debit_amount - credit_amount), 0) as net')->value('net');

        return round($this->ledgerBalance() - (float) $after, 2);
    }

    /**
     * Update balance (add or subtract) — للبنك غير المربوط فقط؛ المربوط يتبع القيود
     */
    public function updateBalance(float $amount, string $type = 'add'): bool
    {
        if ($this->followsLedger()) {
            return true;
        }

        if ($type === 'add') {
            $this->balance += $amount;
        } else {
            $this->balance -= $amount;
        }

        return $this->save();
    }
}
