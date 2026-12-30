<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class JournalEntry extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'entry_number',
        'entry_date',
        'description',
        'narration',
        'status',
        'total_debit',
        'total_credit',
        'created_by',
        'posted_by',
        'posted_at',
        'reference_type',
        'reference_id',
        'fiscal_period_id',
        'entry_type',
        'approved_by',
        'approved_at',
        'branch_id',
    ];

    protected $casts = [
        'entry_date' => 'date:Y-m-d',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'posted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /** يوم بلا وقت دائماً: SQLite يحفظ النص كما هو، فيختل ترتيب قيود اليوم الواحد وفلاترها. */
    public function setEntryDateAttribute(mixed $value): void
    {
        $this->attributes['entry_date'] = $value ? \Carbon\Carbon::parse($value)->toDateString() : null;
    }

    /**
     * Get the user who created this entry
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the user who posted this entry
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'posted_by');
    }

    /**
     * Get the fiscal period
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    /**
     * Get the user who approved this entry
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Branch::class);
    }

    /**
     * Get the source model (polymorphic)
     */
    public function source(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo('reference');
    }

    /**
     * Get journal entry lines
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class)->orderBy('line_order');
    }

    /**
     * Scope for draft entries
     */
    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    /**
     * Scope for posted entries
     */
    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    /**
     * Scope for approved entries
     */
    public function scopeApproved($query)
    {
        return $query->whereNotNull('approved_by');
    }

    /** بلا قيود إقفال السنة: تنقل الأرصدة إلى الأرباح المرحلة وليست إيراداً ولا مصروفاً. */
    public function scopeWithoutClosing($query)
    {
        return $query->where(fn ($q) => $q->whereNull('journal_entries.entry_type')->orWhere('journal_entries.entry_type', '!=', 'Closing'));
    }

    /**
     * Scope by entry type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('entry_type', $type);
    }

    /**
     * Approve the journal entry
     */
    public function approve(int $userId): bool
    {
        if ($this->approved_by) {
            return false; // Already approved
        }

        $this->update([
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        // Log audit trail
        \App\Models\AuditLog::log(
            self::class,
            $this->id,
            'approved',
            $userId,
            ['approved_by' => null],
            ['approved_by' => $userId, 'approved_at' => now()],
            "تمت الموافقة على القيد: {$this->entry_number}"
        );

        return true;
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'posted' => 'مرحل',
            default => $this->status,
        };
    }

    /**
     * Check if entry is balanced
     */
    public function isBalanced(): bool
    {
        return round((float) $this->total_debit - (float) $this->total_credit, 2) == 0;
    }

    /**
     * Post the journal entry
     */
    public function post(int $userId): bool
    {
        if ($this->status === 'posted') {
            return false;
        }

        if (! $this->isBalanced()) {
            return false;
        }

        // القيد بلا فترة كان يسقط 500 عند تحديث الأرصدة
        // التاريخ يحكم: مسودة غُيّر تاريخها لا تُرحّل على فترتها القديمة
        $period = FiscalPeriod::getPeriodForDate($this->entry_date) ?? $this->fiscalPeriod;
        if ($this->entry_type !== 'Closing') { // قيد الإقفال نفسه يقع في آخر فترة ولو كانت مغلقة
            $period = FiscalPeriod::assertOpenFor($this->entry_date, 'error', $period);
        }
        $this->fiscal_period_id = $period->id;

        \Illuminate\Support\Facades\DB::transaction(function () use ($userId) {
            // ضغطتان أو مستخدمان معاً: الثاني ينتظر ثم يجده مرحّلاً، فلا تتضاعف الأرصدة
            if (static::withoutGlobalScopes()->whereKey($this->id)->lockForUpdate()->value('status') === 'posted') {
                throw new \Exception('القيد مرحل بالفعل');
            }

            // Update account balances using AccountBalanceService
            $balanceService = new \App\Services\Finance\AccountBalanceService;
            foreach ($this->lines as $line) {
                $balanceService->updateBalance(
                    $line->account_id,
                    $this->fiscal_period_id,
                    $line->debit_amount,
                    $line->credit_amount
                );
                ChartOfAccount::withoutGlobalScope('tenant')->lockForUpdate()->find($line->account_id)
                    ?->updateBalance((float) $line->debit_amount, (float) $line->credit_amount);
            }

            // Update entry status
            $this->update([
                'status' => 'posted',
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);
        });

        return true;
    }

    /**
     * Reverse the journal entry (create reversing entry)
     */
    public function reverse(int $userId, string $reason = ''): JournalEntry
    {
        // عكس قيد مؤرخ في فترة مغلقة يغيّر أرصدتها؛ قيد الإقفال يُعكس وفتراته مغلقة (YearCloseService::undo)
        $period = FiscalPeriod::getPeriodForDate($this->entry_date);
        if ($this->entry_type !== 'Closing' && $period?->isLocked()) {
            FiscalPeriod::assertOpenFor($this->entry_date, 'error', $period);
        }

        $reversingEntry = static::create([
            'entry_number' => $this->generateEntryNumber(),
            'entry_date' => now()->toDateString(),
            'description' => 'عكس قيد: '.$this->description,
            'narration' => $reason ?: 'عكس القيد رقم: '.$this->entry_number,
            'status' => 'draft',
            'created_by' => $userId,
            'reference_type' => 'journal_entry_reversal',
            'reference_id' => $this->id,
            'fiscal_period_id' => $this->fiscal_period_id,
            'tenant_id' => $this->tenant_id,
            'branch_id' => $this->branch_id,
        ]);

        // Create reversing lines
        foreach ($this->lines as $line) {
            $reversingEntry->lines()->create([
                'account_id' => $line->account_id,
                'description' => $line->description,
                'debit_amount' => $line->credit_amount, // Swap debit and credit
                'credit_amount' => $line->debit_amount,
                'notes' => 'عكس: '.$line->notes,
                'line_order' => $line->line_order,
                'cost_center_id' => $line->cost_center_id,
                'branch_id' => $line->branch_id,
                'analysis_id' => $line->analysis_id,
                'supplier_id' => $line->supplier_id,
                'client_id' => $line->client_id,
            ]);
        }

        // Recalculate totals
        $reversingEntry->recalculateTotals();

        return $reversingEntry;
    }

    /**
     * Recalculate totals from lines
     */
    public function recalculateTotals(): void
    {
        $this->total_debit = $this->lines()->sum('debit_amount');
        $this->total_credit = $this->lines()->sum('credit_amount');
        $this->save();
    }

    /**
     * Boot method to handle model events
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($entry) {
            // إلزامي في MySQL، والقيد اليدوي لا يمرّره
            $entry->created_by ??= auth()->id();
            if (empty($entry->entry_number)) {
                $entry->entry_number = static::generateEntryNumber();
            }
        });

        static::saving(function (JournalEntry $entry) {
            if (filled($entry->tenant_id)) {
                return;
            }
            if (! $entry->fiscal_period_id) {
                return;
            }
            $period = FiscalPeriod::withoutGlobalScope('tenant')->find($entry->fiscal_period_id);
            if ($period?->tenant_id) {
                $entry->tenant_id = (int) $period->tenant_id;
            }
        });

        static::deleting(function ($entry) {
            // Can only delete draft entries
            if ($entry->status === 'posted') {
                throw new \Exception('لا يمكن حذف القيود المرحلة');
            }

            // Check if period is closed
            if ($entry->fiscalPeriod && $entry->fiscalPeriod->isLocked()) {
                throw new \Exception('لا يمكن حذف قيود فترة مغلقة');
            }
        });
    }

    /**
     * Generate entry number
     */
    public static function generateEntryNumber(): string
    {
        $year = date('Y');
        $month = date('m');

        // entry_number is globally unique — never scope by tenant when allocating the next sequence.
        $lastEntry = static::withoutGlobalScope('tenant')
            ->where('entry_number', 'like', "JE-{$year}{$month}-%")
            ->orderByRaw('LENGTH(entry_number) DESC') // 10000 بعد 9999 لا قبلها
            ->orderBy('entry_number', 'desc')
            ->first();

        if ($lastEntry) {
            $lastNumber = (int) substr($lastEntry->entry_number, strlen("JE-{$year}{$month}-"));
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return "JE-{$year}{$month}-".str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * طريقة دفع المستند الذي ولّد كل قيد (القيد العكسي يأخذ طريقة أصله).
     *
     * @return array<int, string> [رقم القيد => اسم الطريقة]
     */
    public static function paymentMethodLabels(iterable $entryIds): array
    {
        $tables = [
            'payment' => 'payments', 'expense' => 'expenses', 'expense_payment' => 'expenses',
            'liability_payment' => 'liability_payments', 'supplier_payment' => 'supplier_payments',
            'client_file_invoice_payment' => 'client_file_invoice_payments', 'salary' => 'salaries', 'petty_cash' => 'petty_cashes',
            'salary_advance_request' => 'salary_advance_requests', 'trip' => 'trips',
            \App\Models\Custody::class => 'custodies', \App\Models\CustodyExpense::class => 'custody_expenses',
        ];
        $fixed = ['cheque' => 'cheque'];
        $default = ['petty_cash' => 'cash']; // نثريات سُجلت قبل عمود الطريقة
        $labels = [
            'cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'instapay' => 'إنستاباي', 'credit_card' => 'بطاقة ائتمانية',
            'cheque' => 'شيك', 'online' => 'دفع إلكتروني', 'custody' => 'على العهدة', 'other' => 'أخرى',
        ];
        $columns = ['id', 'reference_type', 'reference_id', 'narration'];
        $entries = static::whereIn('id', collect($entryIds)->unique()->values())->get($columns)->keyBy('id');
        $originals = static::whereIn('id', $entries->where('reference_type', 'journal_entry_reversal')->pluck('reference_id'))->get($columns)->keyBy('id');
        $sources = $entries->map(fn ($e) => $e->reference_type === 'journal_entry_reversal' ? $originals->get($e->reference_id) : $e)->filter();
        $methods = $sources->toBase()->groupBy('reference_type')->only(array_keys($tables))->map(
            fn ($group, $type) => DB::table($tables[$type])->whereIn('id', $group->pluck('reference_id'))->pluck('payment_method', 'id')
        );

        return $sources->map(function ($e) use ($methods, $fixed, $default, $labels) {
            // تسوية العهدة استهلاك منها، لا دفع جديد
            $method = $e->narration === 'قيد تلقائي من تسوية العهدة' ? 'custody'
                : $fixed[$e->reference_type] ?? $methods[$e->reference_type][$e->reference_id] ?? $default[$e->reference_type] ?? null;

            return $labels[$method] ?? $method;
        })->filter()->all();
    }
}
