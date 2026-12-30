<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Salary extends Model
{
    use \App\Models\Concerns\SavesWithLedger;
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'payment_method',
        'bank_account_id',
        'tenant_id',
        'user_id',
        'year',
        'month',
        'base_salary',
        'bonuses',
        'deductions',
        'overtime',
        'net_salary',
        'status',
        'payment_date',
        'notes',
        'breakdown',
        'processed_by',
        'fiscal_period_id',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'base_salary' => 'decimal:2',
        'bonuses' => 'decimal:2',
        'deductions' => 'decimal:2',
        'overtime' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'payment_date' => 'date',
        'breakdown' => 'array',
    ];

    /**
     * Get the user that owns the salary
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who processed this salary
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Get the fiscal period
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\FiscalPeriod::class);
    }

    /**
     * Get journal entries linked to this salary (for payroll posting)
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\JournalEntry::class, 'reference_id')
            ->where('reference_type', 'salary');
    }

    /**
     * Scope for paid salaries
     */
    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    /**
     * Scope for pending salaries
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for user salaries
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for period
     */
    public function scopeForPeriod($query, $year, $month)
    {
        return $query->where('year', $year)->where('month', $month);
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'approved' => 'معتمدة',
            'paid' => 'مدفوعة',
            'cancelled' => 'ملغية',
            default => 'غير محدد',
        };
    }

    /**
     * Get salary breakdown with all components
     */
    public function getBreakdown(): array
    {
        $breakdown = [
            'base_salary' => [
                'label' => 'الراتب الأساسي',
                'value' => (float) $this->base_salary,
                'type' => 'income',
            ],
        ];

        // Add bonuses
        if ($this->bonuses > 0) {
            $breakdown['bonuses'] = [
                'label' => 'المكافآت',
                'value' => (float) $this->bonuses,
                'type' => 'income',
            ];
        }

        // Add overtime
        if ($this->overtime > 0) {
            $breakdown['overtime'] = [
                'label' => 'ساعات إضافية',
                'value' => (float) $this->overtime,
                'type' => 'income',
            ];
        }

        // Add standard/custom breakdown items (بدل نقل، خصم تأخير، خصم سلف، خصم إجازة، خصم سوء سلوك، إلخ)
        if ($this->breakdown && is_array($this->breakdown)) {
            foreach ($this->breakdown as $item) {
                $key = $item['key'] ?? '';
                $value = (float) ($item['value'] ?? 0);
                $type = $item['type'] ?? 'income';
                $label = $item['label'] ?? $key;
                if ($key && $value != 0) {
                    $breakdown['item_'.$key] = [
                        'label' => $label,
                        'value' => $value,
                        'type' => $type,
                    ];
                }
            }
        }

        // إجمالي الخصومات إذا لم تكن مفتّتة في البند أعلاه (توافق مع سجلات قديمة)
        $breakdownDeductions = collect($breakdown)->where('type', 'deduction')->sum('value');
        $remainingDeductions = (float) $this->deductions - $breakdownDeductions;
        if ($remainingDeductions > 0.01) {
            $breakdown['deductions_other'] = [
                'label' => 'خصومات أخرى',
                'value' => round($remainingDeductions, 2),
                'type' => 'deduction',
            ];
        }

        // Calculate totals
        $totalIncome = collect($breakdown)
            ->where('type', 'income')
            ->sum('value');

        $totalDeductions = collect($breakdown)
            ->where('type', 'deduction')
            ->sum('value');

        $breakdown['_totals'] = [
            'total_income' => $totalIncome,
            'total_deductions' => $totalDeductions,
            'net_salary' => $totalIncome - $totalDeductions,
        ];

        return $breakdown;
    }

    /**
     * عمود deductions هو إجمالي الخصومات شاملاً بنود الخصم في breakdown (كما في getBreakdown) فلا تُجمع مرتين.
     */
    public function computeNet(): float
    {
        [$income, $deductions] = collect($this->breakdown ?? [])
            ->partition(fn ($i) => ($i['type'] ?? 'income') === 'income');
        $gross = (float) $this->base_salary + (float) $this->bonuses + (float) $this->overtime + (float) $income->sum('value');

        return max(0, round($gross - max((float) $this->deductions, (float) $deductions->sum('value')), 2));
    }

    /**
     * Boot method to handle model events
     */
    protected static function boot(): void
    {
        parent::boot();

        // حصة صاحب العمل تأتي مع بند التأمينات من الحساب؛ التعديل اليدوي (بلا employer) يبقيها
        static::saving(function ($salary) {
            $item = collect($salary->breakdown ?? [])->firstWhere('key', 'deduction_insurance');
            if ($salary->isDirty('breakdown') && (isset($item['employer']) || (! $item && $salary->employer_insurance > 0))) {
                $salary->employer_insurance = $item['employer'] ?? 0;
            }
        });

        static::creating(function ($salary) {
            if (empty($salary->net_salary)) {
                $salary->net_salary = $salary->computeNet();
            }
        });

        static::created(function ($salary) {
            // Fire event when salary is created and paid
            if ($salary->status === 'paid') {
                event(new \App\Events\Finance\PayrollCreated($salary));
            }
        });

        static::updating(function ($salary) {
            // Recalculate net salary if breakdown or other fields changed
            if ($salary->isDirty(['base_salary', 'bonuses', 'deductions', 'overtime', 'breakdown'])) {
                $salary->net_salary = $salary->computeNet();
            }
        });

        static::updated(function ($salary) {
            // Fire event when salary is marked as paid
            if ($salary->isDirty('status') && $salary->status === 'paid') {
                event(new \App\Events\Finance\PayrollCreated($salary));
            }
        });
    }
}
