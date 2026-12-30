<?php

namespace App\Models\Finance;

use App\Support\AccountLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ChartOfAccount extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'account_code',
        'account_name',
        'account_type',
        'parent_account_id',
        'description',
        'is_active',
        'level',
        'full_path',
        'opening_balance',
        'current_balance',
        'normal_balance',
        'category',
        'accepts_costs',
        'activity_type',
        'activity_type_other',
        'cost_center_policy',
        'analysis_type',
        'statement_impact',
        'branch_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'level' => 'integer',
        'accepts_costs' => 'boolean',
    ];

    public const TYPES = ['assets', 'liabilities', 'equity', 'revenue', 'expenses'];

    /** أكواد تبحث عنها القيود التلقائية: لا تُحذف، ولا تُقترح لحساب جديد فيُرحَّل عليه ما ليس له. */
    private const SYSTEM_CODES = [
        '1000', '1100', '1200', '1250', '1260', '1270', '1300', '1400', '1590', '1700', '2100', '2210', '2220', '2300', '2350', '2500',
        '3200', '4100', '5100', '5200', '5300', '5500', '5600', '5700', '5800', '5850', Budget::TRAINING_ACCOUNT,
    ];

    /** مستندات تشير لحساب: [الجدول، العمود]. */
    private const REFERENCES = [
        ['bank_accounts', 'account_id'], ['budgets', 'account_id'], ['expenses', 'account_id'], ['custody_expenses', 'account_id'],
        ['liabilities', 'account_id'], ['liabilities', 'offset_account_id'], ['supplier_invoices', 'account_id'], ['cheques', 'account_id'],
        ['payments', 'counter_account_id'], ['reconciliations', 'account_id'], ['bank_instrument_movements', 'account_id'],
    ];

    /** قواعد خصائص الترحيل المشتركة بين الإنشاء والتعديل. */
    public const ATTRIBUTE_RULES = [
        'accepts_costs' => 'sometimes|boolean',
        'activity_type' => 'sometimes|required|in:operating,investing,financing,other',
        'activity_type_other' => 'nullable|required_if:activity_type,other|string|max:100',
        'cost_center_policy' => 'sometimes|required|in:required,not_accepted,optional',
        'analysis_type' => 'sometimes|required|in:general,special',
        'statement_impact' => 'sometimes|required|in:balance_sheet,income_statement,cash_flow,equity_changes',
    ];

    /** مسميات القيم الثابتة: في السجل وملف التصدير والاستيراد. */
    public const LABELS = [
        'account_type' => ['assets' => 'الأصول', 'liabilities' => 'الخصوم', 'equity' => 'حقوق الملكية', 'revenue' => 'الإيرادات', 'expenses' => 'المصروفات'],
        'cost_center_policy' => ['optional' => 'اختياري', 'required' => 'إلزامي', 'not_accepted' => 'غير مقبول'],
        'activity_type' => ['operating' => 'تشغيلي', 'investing' => 'استثماري', 'financing' => 'تمويلي', 'other' => 'أخرى'],
        'analysis_type' => ['general' => 'عام', 'special' => 'خاص'],
        'statement_impact' => ['balance_sheet' => 'الميزانية العمومية', 'income_statement' => 'قائمة الدخل', 'cash_flow' => 'قائمة التدفقات النقدية', 'equity_changes' => 'قائمة حقوق الملكية'],
        'is_active' => [1 => 'نشط', 0 => 'غير نشط'],
        'accepts_costs' => [1 => 'نعم', 0 => 'لا'],
    ];

    /** مصدر التغيير كما يظهر في السجل (استيراد، سحب...). */
    public ?string $logSource = null;

    /** الإيراد والمصروف لا يذهبان للميزانية مباشرة، وباقي الأنواع لا تدخل قائمة الدخل. */
    public static function statementImpactRule(?string $accountType): array
    {
        return ['sometimes', 'required', \Illuminate\Validation\Rule::in([static::defaultStatementImpact((string) $accountType), 'cash_flow', 'equity_changes'])];
    }

    /** قائمة التدفقات: الأصول الثابتة استثمار، والقروض وحقوق الملكية تمويل، والباقي (ومنه الموردون والضرائب ومجمع الإهلاك) تشغيل. */
    public static function defaultActivityType(string $accountType, string $name): string
    {
        return match (true) {
            $accountType === 'equity' => 'financing',
            $accountType === 'liabilities' && preg_match('/قرض|قروض|تمويل/u', $name) === 1 => 'financing',
            $accountType === 'assets' && preg_match('/معدات|[أا]ثاث|[أا]صول|استثمار/u', $name) === 1
                && preg_match('/[إا]هلاك|متداول/u', $name) !== 1 => 'investing',
            default => 'operating',
        };
    }

    public static function defaultStatementImpact(string $accountType): string
    {
        return in_array($accountType, ['revenue', 'expenses'], true) ? 'income_statement' : 'balance_sheet';
    }

    /** لماذا لا يُحذف الحساب؛ null = يُحذف. */
    public function deletionBlocker(): ?string
    {
        // الجداول مباشرة: المستند المحذوف مؤقتاً ما زال يشير للحساب وقد يُستعاد
        $referenced = fn () => collect(self::REFERENCES)->contains(fn (array $r) => DB::table($r[0])->where($r[1], $this->id)->exists());

        return match (true) {
            $this->journalEntryLines()->exists() => 'لا يمكن حذف حساب يحتوي على معاملات',
            $this->children()->exists() => 'لا يمكن حذف حساب يحتوي على حسابات فرعية',
            $this->system_key || in_array($this->account_code, self::SYSTEM_CODES, true) => 'هذا حساب أساسي يستخدمه النظام في القيود التلقائية ولا يمكن حذفه',
            abs((float) $this->opening_balance) >= 0.01 => 'لا يمكن حذف حساب له رصيد افتتاحي',
            $referenced() => 'لا يمكن حذف حساب مستخدم في مستندات (خزينة أو بنك أو مصروف أو موازنة أو التزام)',
            default => null,
        };
    }

    /** لماذا لا يوضع الحساب تحت هذا الأب؛ null = مقبول. */
    public function parentError(?int $parentId, string $type): ?string
    {
        if (! $parentId) {
            return null;
        }
        $parent = static::find($parentId);
        if (! $parent) {
            return 'الحساب الرئيسي غير موجود';
        }
        if ($parent->account_type !== $type) {
            return 'الحساب الرئيسي لازم يكون من نفس نوع الحساب';
        }
        $seen = [];
        for ($up = $parent; $up && ! isset($seen[$up->id]); $up = $up->parent) {
            $seen[$up->id] = true;
            if ($up->id === $this->id) {
                return 'لا يمكن وضع الحساب تحت نفسه أو تحت حساب متفرع منه';
            }
        }

        return null;
    }

    /**
     * ما لا يجوز تغييره في حساب قائم، من الشاشة أو من ملف.
     *
     * @return array<string, string>
     */
    public function changeErrors(array $data): array
    {
        $type = $data['account_type'] ?? $this->account_type;

        return array_filter([
            'parent_account_id' => $this->parentError(array_key_exists('parent_account_id', $data) ? $data['parent_account_id'] : $this->parent_account_id, $type),
            'account_type' => $type !== $this->account_type && $this->children()->exists() ? 'لا يمكن تغيير نوع حساب تحته حسابات فرعية' : null,
            'is_active' => ($data['is_active'] ?? true) == false && $this->is_active
                && $this->journalEntryLines()->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))->exists()
                ? 'لا يمكن تعطيل حساب له حركات في قيود مرحّلة. حفاظاً على الدفاتر يرجى إبقاء الحساب نشطاً أو عدم استخدامه في قيود جديدة فقط.' : null,
        ]);
    }

    /**
     * Get the parent account
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'parent_account_id');
    }

    /**
     * Get child accounts
     */
    public function children(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class, 'parent_account_id');
    }

    /**
     * Get all descendants recursively
     */
    public function descendants(): HasMany
    {
        return $this->children()->with('descendants');
    }

    /**
     * Get journal entry lines for this account
     */
    public function journalEntryLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'account_id');
    }

    /**
     * Get account balances
     */
    public function balances(): HasMany
    {
        return $this->hasMany(AccountBalance::class, 'account_id');
    }

    /**
     * Get balance for a specific period
     */
    public function getBalance(?FiscalPeriod $period = null): float
    {
        $period = $period ?? FiscalPeriod::getCurrentPeriod();

        if (! $period) {
            return $this->current_balance ?? 0;
        }

        $balance = $this->balances()
            ->where('fiscal_period_id', $period->id)
            ->first();

        return $balance?->net_balance ?? 0;
    }

    /**
     * Check account type helpers
     */
    public function isAsset(): bool
    {
        return $this->account_type === 'assets' || $this->category === 'Asset';
    }

    public function isLiability(): bool
    {
        return $this->account_type === 'liabilities' || $this->category === 'Liability';
    }

    public function isEquity(): bool
    {
        return $this->account_type === 'equity' || $this->category === 'Equity';
    }

    public function isRevenue(): bool
    {
        return $this->account_type === 'revenue' || $this->category === 'Revenue';
    }

    public function isExpense(): bool
    {
        return $this->account_type === 'expenses' || $this->category === 'Expense';
    }

    /**
     * Scope for active accounts
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** الحساب العام يجمع ما تحته ولا يُختار في قيد؛ ومن عليه حركة سابقة يبقى متاحاً ليُنقل رصيده للفرعي. */
    public function scopePostable($query)
    {
        return $query->where(fn ($q) => $q->whereDoesntHave('children')->orWhereHas('journalEntryLines'));
    }

    /**
     * HTTP / queue worker tenant for finance (matches JournalEntryService / ReportService).
     * Non-test console returns null (full ledger / maintenance).
     */
    public static function financeTenantId(): ?int
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }
        $user = auth()->user();
        if ($user && isset($user->tenant_id)) {
            return (int) $user->tenant_id;
        }
        $tid = request()->attributes->get('tenant_id');

        return $tid !== null && $tid !== '' ? (int) $tid : null;
    }

    /**
     * Limit COA to this tenant’s rows plus legacy shared rows (tenant_id null).
     */
    public function scopeForFinanceContext(Builder $query): void
    {
        $tid = static::financeTenantId();
        $table = $query->getModel()->getTable();
        if ($tid !== null && Schema::hasColumn($table, 'tenant_id')) {
            $query->where(function ($w) use ($table, $tid) {
                $w->where($table.'.tenant_id', $tid)->orWhereNull($table.'.tenant_id');
            });
        }
    }

    /**
     * Validate chart_of_accounts.id is active and visible in the current finance tenant context.
     */
    public static function existsActiveInFinanceContextRule(): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('chart_of_accounts', 'id')->where(function ($query) {
            $query->where('is_active', true)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNotExists(fn ($c) => $c->from('chart_of_accounts as c')->whereColumn('c.parent_account_id', 'chart_of_accounts.id')->whereNull('c.deleted_at'))
                    ->orWhereExists(fn ($l) => $l->from('journal_entry_lines as l')->whereColumn('l.account_id', 'chart_of_accounts.id')));
            $tid = static::financeTenantId();
            if ($tid !== null && Schema::hasColumn((new static)->getTable(), 'tenant_id')) {
                $query->where(function ($q) use ($tid) {
                    $q->where('tenant_id', $tid)->orWhereNull('tenant_id');
                });
            }
        });
    }

    /**
     * Scope for accounts by type
     */
    public function scopeByType($query, $type)
    {
        return $query->where('account_type', $type);
    }

    /**
     * Scope for root accounts (no parent)
     */
    public function scopeRoots($query)
    {
        return $query->whereNull('parent_account_id');
    }

    /**
     * Get account type label
     */
    public function getAccountTypeLabelAttribute(): string
    {
        return match ($this->account_type) {
            'assets' => 'الأصول',
            'liabilities' => 'الخصوم',
            'equity' => 'حقوق الملكية',
            'revenue' => 'الإيرادات',
            'expenses' => 'المصروفات',
            default => $this->account_type,
        };
    }

    /**
     * Get full account path
     */
    public function getFullAccountPathAttribute(): string
    {
        if ($this->parent) {
            return $this->parent->full_account_path.' > '.$this->account_name;
        }

        return $this->account_name;
    }

    /**
     * Update account balance
     */
    public function updateBalance(float $debitAmount = 0, float $creditAmount = 0): void
    {
        $netAmount = $debitAmount - $creditAmount;

        // For asset and expense accounts, debit increases balance
        // For liability, equity, and revenue accounts, credit increases balance
        if (in_array($this->account_type, ['assets', 'expenses'])) {
            $this->current_balance += $netAmount;
        } else {
            $this->current_balance -= $netAmount;
        }

        $this->save();
    }

    /**
     * Boot method to handle model events
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($account) {
            // Auto-generate account code if not provided
            if (empty($account->account_code)) {
                $account->account_code = $account->parent_account_id
                    ? static::suggestCode($account->account_type, static::find($account->parent_account_id))
                    : static::generateAccountCode($account->account_type);
            }

            $account->statement_impact ??= static::defaultStatementImpact((string) $account->account_type);
            $account->activity_type ??= static::defaultActivityType((string) $account->account_type, (string) $account->account_name);
            $account->accepts_costs ??= $account->account_type === 'expenses';

            // Set level based on parent
            if ($account->parent_account_id) {
                $parent = static::find($account->parent_account_id);
                $account->level = $parent ? $parent->level + 1 : 1;
            }
        });

        static::saving(function ($account) {
            if ($account->activity_type !== 'other') {
                $account->activity_type_other = null;
            }
        });

        // رصيد البنك المربوط يتبع الحساب مع كل ترحيل أو تعديل افتتاحي (الحفظ يعيد حسابه)
        static::updated(function ($account) {
            // المستوى يتبع الأب لكل الفروع تحته
            if ($account->wasChanged('level')) {
                $account->children()->get()->each(fn ($child) => $child->update(['level' => $account->level + 1]));
            }
            if ($account->wasChanged(['current_balance', 'opening_balance'])) {
                BankAccount::where('account_id', $account->id)->get()->each->save();
            }
        });

        // السجل من هنا لا من الشاشات: كل طريق للتغيير يُسجَّل، وحركة الرصيد من القيود ليست تعديلاً
        static::created(fn ($account) => AccountLog::write($account, 'created', null, $account->only(AccountLog::CREATED)));
        static::updated(function ($account) {
            $fields = array_keys(array_intersect_key($account->getChanges(), AccountLog::FIELDS));
            if ($fields) {
                AccountLog::write($account, 'updated', collect($fields)->mapWithKeys(fn ($f) => [$f => $account->getOriginal($f)])->all(), $account->only($fields));
            }
        });
        static::deleted(fn ($account) => AccountLog::write($account, 'deleted'));

        static::updating(function ($account) {
            // الرصيد الطبيعي يتبع نوع الحساب، والتقارير تعتمد عليه في الإشارة
            if ($account->isDirty('account_type') && ! $account->isDirty('normal_balance')) {
                $account->normal_balance = in_array($account->account_type, ['assets', 'expenses'], true) ? 'Debit' : 'Credit';
            }

            // الرصيد الحالي = الافتتاحي + المرحّل: تعديل الافتتاحي يحرّكه بنفس الفرق
            if ($account->isDirty('opening_balance') && ! $account->isDirty('current_balance')) {
                $account->current_balance = round((float) $account->current_balance + (float) $account->opening_balance - (float) $account->getOriginal('opening_balance'), 2);
            }

            // أثر القوائم لا يُدخله المستخدم: يبقى كما هو ما دام صالحاً لنوع الحساب
            if ($account->isDirty('account_type') && ! $account->isDirty('statement_impact')
                && ! in_array($account->statement_impact, ['cash_flow', 'equity_changes'], true)) {
                $account->statement_impact = static::defaultStatementImpact((string) $account->account_type);
            }

            // Update level if parent changed
            if ($account->isDirty('parent_account_id')) {
                if ($account->parent_account_id) {
                    $parent = static::find($account->parent_account_id);
                    $account->level = $parent ? $parent->level + 1 : 1;
                } else {
                    $account->level = 1;
                }
            }
        });
    }

    /** كود داخل نطاق الأب (1100 ← 1110، 1110 ← 1111)، وللرئيسي أول مئة متاحة لنوعه. */
    public static function suggestCode(string $accountType, ?self $parent = null): string
    {
        $base = $parent?->account_code ?? ['assets' => '1', 'liabilities' => '2', 'equity' => '3', 'revenue' => '4', 'expenses' => '5'][$accountType].'000';
        $taken = static::withoutGlobalScopes()->pluck('account_code')->merge(self::SYSTEM_CODES)->flip();
        $size = ctype_digit($base) ? strlen($base) - strlen(rtrim($base, '0')) : 0;
        for ($step = 10 ** ($size - 1); $size && $step >= ($parent ? 1 : 100); $step = intdiv($step, 10)) {
            for ($code = (int) $base + $step; $code < (int) $base + 10 ** $size; $code += $step) {
                if (! $taken->has((string) $code)) {
                    return (string) $code;
                }
            }
        }
        if (! $parent) {
            return static::generateAccountCode($accountType);
        }
        for ($n = 1; $taken->has($base.$n); $n++);

        return $base.$n;
    }

    /**
     * Generate account code
     */
    private static function generateAccountCode(string $accountType): string
    {
        $prefix = match ($accountType) {
            'assets' => '1',
            'liabilities' => '2',
            'equity' => '3',
            'revenue' => '4',
            'expenses' => '5',
            default => '9',
        };

        // الكود فريد على مستوى الجدول كله، فلا يُقصر البحث على المستأجر الحالي
        $taken = static::withoutGlobalScopes()->where('account_code', 'like', $prefix.'%')->pluck('account_code')->flip();
        $last = $taken->keys()->filter(fn ($code) => preg_match('/^\d{4}$/', (string) $code))->max();
        $code = $last ? (int) $last + 1 : (int) ($prefix.'000');

        // عند امتلاء الأكواد الرباعية ننتقل إلى خمس خانات بنفس البادئة
        if (! str_starts_with((string) $code, $prefix)) {
            $code = (int) ($prefix.'0000');
        }
        while ($taken->has($code) || in_array((string) $code, self::SYSTEM_CODES, true)) {
            $code++;
        }

        return (string) $code;
    }
}
