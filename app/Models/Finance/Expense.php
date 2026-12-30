<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

class Expense extends Model
{
    use \App\Models\Concerns\HasExchangeRate;
    use \App\Models\Concerns\SavesWithLedger;
    use BelongsToTenant, HasFactory, SoftDeletes;

    /** حالات لها قيد في الدفاتر. */
    public const LEDGER_STATUSES = ['approved', 'paid'];

    protected $fillable = [
        'tenant_id',
        'expense_number',
        'category',
        'description',
        'amount',
        'currency',
        'status',
        'expense_date',
        'receipt_number',
        'receipt_file',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'paid_by',
        'paid_at',
        'fiscal_period_id',
        'account_id', // حساب المصروف من دليل الحسابات
        'analysis_id',
        'bank_account_id', // الحساب البنكي المستخدم للدفع
        'payment_method', // طريقة الدفع (نقد، تحويل بنكي، إلخ)
        'project_id',
        'department_id',
        'cost_center_id',
        'supplier_id', // مصروف على مورد: يسجل ذمة دائنة حتى يُدفع
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Get the user who created the expense
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    /**
     * Get the user who approved the expense
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    /**
     * Get the user who paid the expense
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'paid_by');
    }

    /**
     * Get the journal entries for this expense
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'reference_id')
            ->where('reference_type', 'expense');
    }

    /**
     * Get the fiscal period
     */
    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }

    /**
     * Get the account
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(AccountAnalysis::class);
    }

    /**
     * Get the project
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Project::class);
    }

    /**
     * Get the department
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Department::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Supplier::class)->withTrashed();
    }

    /**
     * Get the bank account used for this expense payment
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * Get payment method label
     */
    public function getPaymentMethodLabelAttribute(): string
    {
        return match ($this->payment_method ?? 'cash') {
            'cash' => 'نقد',
            'bank_transfer' => 'تحويل بنكي',
            'instapay' => 'إنستاباي',
            'credit_card' => 'بطاقة ائتمانية',
            'cheque' => 'شيك',
            'online' => 'دفع إلكتروني',
            'other' => 'أخرى',
            default => 'غير محدد',
        };
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($expense) {
            if (empty($expense->expense_number)) {
                $expense->expense_number = static::generateExpenseNumber();
            }
            if (empty($expense->created_by)) {
                $expense->created_by = auth()->id() ?? null;
            }
            if (empty($expense->expense_date)) {
                $expense->expense_date = now();
            }
        });

        // تاريخ السداد الفعلي لمصروف المورد هو تاريخ قيد السداد
        static::saving(function ($expense) {
            if (! $expense->supplier_id || ($expense->exists && ! $expense->isDirty(['status', 'supplier_id']))) {
                return;
            }
            if ($expense->status !== 'paid') {
                $expense->paid_at = null;
                $expense->paid_by = null;
            } elseif (! $expense->paid_at) {
                // أُدخل مدفوعاً من الأصل: تاريخ المصروف؛ سُدّد الآن: اليوم
                $expense->paid_at = ! $expense->exists || $expense->getOriginal('status') === 'paid'
                    ? ($expense->expense_date ?? now()) : now();
                $expense->paid_by = auth()->id();
            }
        });

        static::updated(function ($expense) {
            // تحديث رصيد الحساب البنكي عند دفع المصروف
            if ($expense->isDirty('status') && $expense->status === 'paid' && $expense->bank_account_id) {
                $expense->updateBankAccountBalance('subtract');
            }
        });

        // العمود لا يقبل NULL: المصروف المعتمد على مورد بلا طريقة دفع يأخذ الافتراضي
        static::saving(function ($expense) {
            $expense->payment_method ??= 'cash';
        });

        // مصروف المشروع تكلفته على مركز المشروع دائماً
        static::saving(function ($expense) {
            if ($center = CostCenter::idForProject($expense->project_id)) {
                $expense->cost_center_id = $center;
            }
        });

        // الدفاتر تتبع المصروف من أي مسار حفظ
        static::saved(function ($expense) {
            if ($expense->ledgerChanged()) {
                app(\App\Services\Finance\AutoEntryService::class)
                    ->createEntryFromExpense($expense, $expense->accrualChanged(), $expense->paymentChanged());
            }
        });

        // المحذوف يُعكس قيده وقيد سداده، ورصيد البنك غير المربوط بالدليل يرجع (والاستعادة تعيد الاثنين)
        static::deleted(function ($expense) {
            app(\App\Services\Finance\AutoEntryService::class)->createEntryFromExpense($expense, true, true);
            $expense->status === 'paid' && $expense->updateBankAccountBalance('add');
        });
        static::restored(fn ($expense) => $expense->status === 'paid' && $expense->updateBankAccountBalance('subtract'));
    }

    /** مصروف المشروع لا يُقيّد على حساب لا يقبل مراكز التكلفة، وإلا سقط من تكلفة المشروع. */
    public static function projectAccountRule(mixed $projectId): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($projectId) {
            if ($projectId && ChartOfAccount::whereKey($value)->value('cost_center_policy') === 'not_accepted') {
                $fail('هذا الحساب لا يقبل مراكز التكلفة؛ اختر حساباً آخر أو أزل المشروع');
            }
        };
    }

    /**
     * قاعدة حقل الحالة: الاعتماد والدفع والرفض وتعديل مصروف معتمد لمن يملك صلاحية الاعتماد فقط.
     */
    public static function approvalRule(?self $current = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($current) {
            $decides = in_array($value, ['approved', 'paid', 'rejected'], true) && $value !== $current?->status;
            if (($decides || in_array($current?->status, self::LEDGER_STATUSES, true)) && ! auth()->user()?->can('finance.expenses.approve')) {
                $fail('لا تملك صلاحية اعتماد المصروفات أو تعديل مصروف معتمد');
            }
        };
    }

    /** طريقة الدفع إلزامية عند خروج المال فعلاً: مدفوع، أو معتمد بلا مورد (يُصرف من النقدية/البنك). */
    public static function paymentMethodRules(?string $status, mixed $supplierId): array
    {
        $moves = $status === 'paid' || ($status === 'approved' && ! $supplierId);

        return [$moves ? 'required' : 'nullable', 'in:cash,bank_transfer,instapay,credit_card,cheque,online,other'];
    }

    /** هل يغيّر هذا الحفظ ما يجب أن يكون في الدفاتر؟ (تُستدعى قبل الحفظ أو داخل حدث saved) */
    public function ledgerChanged(): bool
    {
        return $this->accrualChanged() || $this->paymentChanged();
    }

    /** قيد المصروف نفسه (على المورد، أو على النقدية/البنك إن لم يكن له مورد). */
    public function accrualChanged(): bool
    {
        $live = in_array($this->status, self::LEDGER_STATUSES, true);
        $was = in_array($this->getOriginal('status'), self::LEDGER_STATUSES, true);
        $fields = ['amount', 'exchange_rate', 'expense_date', 'account_id', 'analysis_id', 'cost_center_id', 'project_id', 'supplier_id'];

        return $live !== $was
            || ($live && $this->isDirty($this->supplier_id ? $fields : [...$fields, 'bank_account_id']));
    }

    /** قيد سداد المورد: موجود فقط لمصروف مدفوع له مورد. */
    public function paymentChanged(): bool
    {
        $due = $this->status === 'paid' && $this->supplier_id;
        $was = $this->getOriginal('status') === 'paid' && $this->getOriginal('supplier_id');

        return (bool) $due !== (bool) $was
            || ($due && $this->isDirty(['amount', 'exchange_rate', 'supplier_id', 'bank_account_id', 'payment_method', 'paid_at', 'cost_center_id', 'project_id']));
    }

    public static function generateExpenseNumber(): string
    {
        $year = now()->format('Y');
        $prefix = (string) \App\Models\ModuleSetting::get('accounting.expense_prefix', 'EXP-');
        $lastExpense = static::withTrashed()->whereYear('created_at', $year)->where('expense_number', 'like', $prefix.$year.'-%')->orderBy('id', 'desc')->first();

        if ($lastExpense && preg_match('/'.preg_quote($prefix, '/').'(\d+)-(\d+)/', $lastExpense->expense_number, $matches)) {
            $sequence = (int) $matches[2] + 1;
        } else {
            $sequence = 1;
        }

        return $prefix.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeOfCategory($query, string $category)
    {
        return $query->where('category', $category);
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
            $q->where('expense_number', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%");
        });
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'مسودة',
            'pending' => 'قيد المراجعة',
            'approved' => 'موافق عليه',
            'rejected' => 'مرفوض',
            'paid' => 'مدفوعة',
            default => 'غير محدد',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'bg-gray-100 text-gray-800',
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-green-100 text-green-800',
            'rejected' => 'bg-red-100 text-red-800',
            'paid' => 'bg-blue-100 text-blue-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * Update bank account balance when expense is paid
     * تحديث رصيد الحساب البنكي عند دفع المصروف
     */
    public function updateBankAccountBalance(string $type = 'subtract'): void
    {
        if (! $this->bank_account_id || ! in_array($this->payment_method ?? 'cash', ['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card'])) {
            return; // فقط للمصروفات المدفوعة بنكياً
        }

        $bankAccount = $this->bankAccount;
        if (! $bankAccount) {
            return;
        }

        try {
            $bankAccount->updateBalance($bankAccount->inOwnCurrency((float) $this->amount, $this->rate()), $type);
        } catch (\Exception $e) {
            Log::error('Failed to update bank account balance for expense', [
                'expense_id' => $this->id,
                'bank_account_id' => $this->bank_account_id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
