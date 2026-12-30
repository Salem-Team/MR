<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Custody extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const STATUS_PENDING_ACCOUNTANT_APPROVAL = 'pending_accountant_approval';

    public const STATUS_PENDING_ADMIN_APPROVAL = 'pending_admin_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'payment_method',
        'bank_account_id',
        'tenant_id',
        'code',
        'amount',
        'employee_id',
        'branch_id',
        'client_id',
        'client_file_id',
        'purpose',
        'notes',
        'status',
        'accountant_approved_by',
        'accountant_approved_at',
        'accountant_rejection_reason',
        'admin_approved_by',
        'admin_approved_at',
        'admin_rejection_reason',
        'settled_by_accountant',
        'settled_by_manager',
        'settled_at',
        'total_expenses',
        'remaining_amount',
        'settlement_notes',
        'deduct_from_project',
        // حقول نسبة الشركة والديون الجديدة
        'company_percentage',
        'total_projects_amount',
        'total_deducted_amount',
        'client_debt_amount',
        'client_debt_due_date',
        'client_notified',
        'client_notified_at',
        'invoice_id',
        'created_by',
        'given_at',
        'renewed_at',
        'assigned_approver_id',
        'cost_center_id',
        'collected_amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'total_expenses' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'collected_amount' => 'decimal:2',
        'deduct_from_project' => 'boolean',
        'company_percentage' => 'decimal:2',
        'total_projects_amount' => 'decimal:2',
        'total_deducted_amount' => 'decimal:2',
        'client_debt_amount' => 'decimal:2',
        'client_debt_due_date' => 'date',
        'client_notified' => 'boolean',
        'client_notified_at' => 'datetime',
        'accountant_approved_at' => 'datetime',
        'admin_approved_at' => 'datetime',
        'settled_at' => 'datetime',
        'given_at' => 'datetime',
        'renewed_at' => 'datetime',
    ];

    protected $appends = ['total_fees', 'total_expenses_operating', 'status_label'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($custody) {
            if (! $custody->code) {
                $custody->code = static::allocateNextCode($custody);
            }
            // حساب المبلغ المتبقي
            $custody->remaining_amount = $custody->amount;
        });

        static::saving(function ($custody) {
            // تحديث المبلغ المتبقي
            $custody->remaining_amount = $custody->amount + $custody->collected_amount - $custody->total_expenses;
        });
    }

    /**
     * رمز فريد لكل مستأجر وسنة: CUST-YYYY-#### — يشمل السجلات المحذوفة ناعماً (لا يُعاد نفس الرقم)،
     * ويُقفل الصفوف أثناء الحساب لتقليل التصادم عند الطلبات المتوازية.
     */
    public static function allocateNextCode(self $custody): string
    {
        $year = (int) now()->year;
        $prefix = sprintf('CUST-%d-', $year);
        $tenantId = static::resolveTenantIdForCode($custody);

        $compute = static function () use ($prefix, $tenantId): string {
            $q = static::query()
                ->withTrashed()
                ->withoutGlobalScope('tenant')
                ->where('code', 'like', $prefix.'%');

            if ($tenantId !== null) {
                $q->where('tenant_id', $tenantId);
            } else {
                $q->whereNull('tenant_id');
            }

            $driver = $q->getConnection()->getDriverName();
            if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
                $q->lockForUpdate();
            }

            $max = 0;
            foreach ($q->pluck('code') as $code) {
                if (! str_starts_with((string) $code, $prefix)) {
                    continue;
                }
                $suffix = (int) substr((string) $code, strlen($prefix));
                $max = max($max, $suffix);
            }

            $next = $max + 1;
            if ($next > 9999) {
                throw new \RuntimeException('نفاد تسلسل أرقام العهد لهذا العام.');
            }

            return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        };

        if (DB::transactionLevel() > 0) {
            return $compute();
        }

        return (string) DB::transaction($compute);
    }

    /**
     * @deprecated استخدم {@see allocateNextCode()}
     */
    public static function generateCode(): string
    {
        $placeholder = new static;

        return static::allocateNextCode($placeholder);
    }

    private static function resolveTenantIdForCode(self $custody): ?int
    {
        if (Schema::hasColumn($custody->getTable(), 'tenant_id') && $custody->tenant_id !== null) {
            return (int) $custody->tenant_id;
        }
        $tid = request()->attributes->get('tenant_id');
        if ($tid !== null && $tid !== '') {
            return (int) $tid;
        }
        $user = auth()->user();
        if ($user && isset($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        return null;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Get the client file this custody is linked to
     */
    public function clientFile(): BelongsTo
    {
        return $this->belongsTo(ClientFile::class);
    }

    /**
     * Get the employee
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    /**
     * Get the branch
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * الفاتورة المُنشأة عند خصم العهدة من ميزانية المشروع (رسوم وأتعاب)
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\Invoice::class);
    }

    /**
     * Get accountant who approved
     */
    public function accountantApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_approved_by');
    }

    /**
     * Get admin who approved
     */
    public function adminApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_approved_by');
    }

    /**
     * Get creator
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * المعتمد المعيّن للعهدة (من يوافق عليها — اختياري)
     */
    public function assignedApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_approver_id');
    }

    /**
     * سجل تجديدات العهدة
     */
    public function renewals(): HasMany
    {
        return $this->hasMany(CustodyRenewal::class)->orderByDesc('renewed_at');
    }

    /**
     * Get expenses
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(CustodyExpense::class);
    }

    /** المصروفات التي تخصم من العهدة: المعلّقة والمرفوضة لا تُحسب. */
    public function approvedExpenses(): HasMany
    {
        return $this->expenses()->where('status', 'approved');
    }

    /**
     * Get documents
     */
    public function documents(): HasMany
    {
        return $this->hasMany(CustodyDocument::class);
    }

    /**
     * Journal entries created from this custody (e.g. disbursement when approved)
     */
    public function journalEntries(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\Finance\JournalEntry::class, 'reference');
    }

    /**
     * Update total expenses (إجمالي المصروف = رسوم + أتعاب)
     */
    public function updateTotalExpenses(): void
    {
        $this->total_expenses = $this->approvedExpenses()->sum('amount');
        $this->remaining_amount = $this->amount + $this->collected_amount - $this->total_expenses;
        $this->save();
    }

    /** العهدة المسواة رُدّ متبقيها: لا متبقي مع الموظف. */
    public function getRemainingAmountAttribute($value): string
    {
        return number_format($this->status === self::STATUS_SETTLED ? 0 : (float) $value, 2, '.', '');
    }

    /** المتاح للصرف: المصروف بالعهدة + ما حصّله الموظف من العملاء. */
    public function availableAmount(): float
    {
        return (float) $this->amount + (float) $this->collected_amount;
    }

    /** تحصيلات العملاء المستلمة على هذه العهدة (دفعات مالية مكتملة ودفعات ملفات العملاء). */
    public function collectedPayments(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\Payment::class)->where('status', 'completed');
    }

    public function collectedFilePayments(): HasMany
    {
        return $this->hasMany(ClientFileInvoicePayment::class);
    }

    /** يعيد حساب المحصّل (والرصيد المتبقي) من الدفعات الفعلية للعُهد المذكورة. */
    public static function syncCollected(?int ...$ids): void
    {
        foreach (array_unique(array_filter($ids)) as $id) {
            $custody = static::withoutGlobalScopes()->find($id);
            if ($custody) {
                $custody->collected_amount = $custody->collectedPayments()->withoutGlobalScopes()->whereNull('deleted_at')->sum(DB::raw('amount * exchange_rate'))
                    + $custody->collectedFilePayments()->withoutGlobalScopes()->whereNull('deleted_at')->sum('amount');
                $custody->save();
            }
        }
    }

    /** العهد المفتوحة للتحصيل عليها (لقائمة الاختيار)؛ التقييد بالمستأجر عبر النطاق العام وبالفرع هنا. */
    public static function collectableOptions(): \Illuminate\Support\Collection
    {
        $user = auth()->user();

        return static::where('status', self::STATUS_APPROVED)
            ->when($user && $user->shouldScopeQueriesToBranch(), fn ($q) => $q->whereIn('employee_id', User::where('branch_id', (int) $user->branch_id)->select('id')))
            ->with('employee:id,name')->orderBy('code')->get()
            ->map(fn ($c) => ['value' => $c->id, 'title' => $c->code.' — '.($c->employee?->name ?? '—')]);
    }

    /** قاعدة تحقق: عهدة معتمدة (غير مغلقة/مسواة/معلّقة) في نفس المستأجر، وفرع المستخدم إن كان مقيداً بفرع. */
    public static function collectableRule(): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('custodies', 'id')->where(function ($query) {
            $query->where('status', self::STATUS_APPROVED)->whereNull('deleted_at');
            if (($tid = static::currentTenantId()) !== null) {
                $query->where('tenant_id', $tid);
            }
            $user = auth()->user();
            if ($user && $user->shouldScopeQueriesToBranch()) {
                $query->whereIn('employee_id', User::where('branch_id', (int) $user->branch_id)->select('id'));
            }
        });
    }

    /**
     * حساب إجمالي مبلغ الشركة (نسبة الشركة من المصروفات)
     */
    public function calculateCompanyAmount(): float
    {
        $totalExpenses = $this->total_expenses;
        $percentage = $this->company_percentage ?? 0;

        return round($totalExpenses * ($percentage / 100), 2);
    }

    /**
     * حساب إجمالي المبلغ المستحق على العميل
     * الرسوم + الأتعاب/المصروفات + نسبة الشركة
     */
    public function calculateClientTotal(): float
    {
        $totalFees = $this->total_fees;
        $totalExpenses = $this->total_expenses_operating;
        $companyAmount = $this->calculateCompanyAmount();

        return $totalFees + $totalExpenses + $companyAmount;
    }

    /**
     * العهدة مرتبطة بالموظف فقط — لا ديون عميل عبر ملفات عمل.
     */
    public function updateClientDebt(): void
    {
        //
    }

    public function notifyClientOfDebt(): void
    {
        //
    }

    /**
     * إجمالي الرسوم (fees) فقط
     */
    public function getTotalFeesAttribute(): float
    {
        return (float) $this->approvedExpenses()->where('type', 'fees')->sum('amount');
    }

    /**
     * إجمالي الأتعاب/المصروفات (expenses) فقط
     */
    public function getTotalExpensesOperatingAttribute(): float
    {
        return (float) $this->approvedExpenses()->where('type', 'expenses')->sum('amount');
    }

    /**
     * Check if can add expenses (must be approved)
     */
    public function canAddExpenses(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if can be closed
     */
    public function canBeClosed(): bool
    {
        return $this->status === self::STATUS_APPROVED; // بلا مصروفات: التسوية ترد المبلغ كله
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending_accountant_approval' => 'في انتظار موافقة المحاسب',
            'pending_admin_approval' => 'في انتظار موافقة الأدمن',
            'approved' => 'معتمدة',
            'closed' => 'مغلقة',
            'settled' => 'مسواة',
            'rejected' => 'مرفوضة',
            default => 'غير محدد',
        };
    }
}
