<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class FiscalPeriod extends Model
{
    use BelongsToTenant, HasFactory;

    /** مرجع قيد إقفال السنة، ورقمه السنة المالية. */
    public const YEAR_CLOSE = 'fiscal_year_close';

    protected $fillable = [
        'tenant_id',
        'period_name',
        'start_date',
        'end_date',
        'fiscal_year',
        'period_number',
        'status',
        'closed_by',
        'closed_at',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'closed_at' => 'datetime',
        'fiscal_year' => 'integer',
        'period_number' => 'integer',
    ];

    /**
     * Get journal entries for this period
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /**
     * Get account balances for this period
     */
    public function accountBalances(): HasMany
    {
        return $this->hasMany(AccountBalance::class);
    }

    /**
     * Get invoices for this period
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get expenses for this period
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Get payments for this period
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the user who closed this period
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'closed_by');
    }

    /**
     * Check if period is closed
     */
    public function isClosed(): bool
    {
        return $this->status === 'Closed';
    }

    /** ضمن سنة رُحّلت نتائجها للأرباح المرحلة: أي قيد فيها يفسد الإقفال. */
    public function inClosedYear(): bool
    {
        return $this->start_date->toDateString() <= (string) self::closedThrough();
    }

    /** آخر يوم في أحدث سنة مقفلة، أو null. */
    public static function closedThrough(): ?string
    {
        $date = JournalEntry::where('reference_type', self::YEAR_CLOSE)->where('status', 'posted')
            ->whereNotIn('id', JournalEntry::where('reference_type', 'journal_entry_reversal')->where('status', 'posted')->select('reference_id'))
            ->max('entry_date');

        return $date ? substr((string) $date, 0, 10) : null;
    }

    /** عدد القيود المسودة حتى تاريخ (ومن تاريخ إن حُدد). */
    public static function draftsUntil(\DateTimeInterface $end, ?\DateTimeInterface $start = null): int
    {
        return JournalEntry::where('status', 'draft')->whereDate('entry_date', '<=', $end->format('Y-m-d'))
            ->when($start, fn ($q) => $q->whereDate('entry_date', '>=', $start->format('Y-m-d')))->count();
    }

    public function scopeOverlapping($query, \DateTimeInterface|string $start, \DateTimeInterface|string $end)
    {
        return $query->whereDate('start_date', '<=', \Carbon\Carbon::parse($end)->toDateString())->whereDate('end_date', '>=', \Carbon\Carbon::parse($start)->toDateString());
    }

    /** لا أحد يسجّل في فترة مغلقة؛ صاحب إذن post_closed يعيد فتحها أولاً. */
    public function isLocked(): bool
    {
        return $this->isClosed();
    }

    /**
     * Check if period is open
     */
    public function isOpen(): bool
    {
        return $this->status === 'Open';
    }

    /**
     * Close the period
     */
    public function close(\App\Models\User $user, ?string $notes = null): void
    {
        $oldStatus = $this->status;

        $this->update([
            'status' => 'Closed',
            'closed_by' => $user->id,
            'closed_at' => now(),
            'notes' => $notes ?? $this->notes,
        ]);

        // Log audit trail
        \App\Models\AuditLog::log(
            self::class,
            $this->id,
            'closed',
            $user->id,
            ['status' => $oldStatus],
            ['status' => 'Closed', 'closed_by' => $user->id, 'closed_at' => now()],
            "تم إغلاق الفترة المحاسبية: {$this->period_name}"
        );

        // Fire event
        event(new \App\Events\Finance\PeriodClosed($this));
    }

    /** Base cache key; actual key includes tenant (see periodsListCacheKey). */
    public const CACHE_KEY_PERIODS_LIST = 'fiscal_periods_list';

    /** TTL in seconds for periods list cache */
    public const CACHE_TTL_PERIODS_LIST = 3600;

    public static function periodsListCacheKey(): string
    {
        $tid = static::currentTenantId();

        return self::CACHE_KEY_PERIODS_LIST.'_'.($tid ?? 'global');
    }

    /**
     * Get periods list ordered for dropdowns (cached 1 hour).
     */
    public static function getCachedList(): \Illuminate\Database\Eloquent\Collection
    {
        return Cache::remember(self::periodsListCacheKey(), self::CACHE_TTL_PERIODS_LIST, function () {
            return self::orderBy('fiscal_year', 'desc')->orderBy('period_number', 'desc')->get();
        });
    }

    /**
     * Clear the periods list cache for a tenant row, current request tenant, or legacy global key.
     *
     * @param  int|null  $tenantId  Explicit tenant (e.g. from saved model); null clears current-context + legacy keys.
     */
    public static function clearPeriodsListCache(?int $tenantId = null): void
    {
        if ($tenantId !== null) {
            Cache::forget(self::CACHE_KEY_PERIODS_LIST.'_'.$tenantId);
        } else {
            Cache::forget(self::periodsListCacheKey());
        }
        Cache::forget(self::CACHE_KEY_PERIODS_LIST);
    }

    /** مقارنة بالتاريخ فقط: وقت من اليوم الأخير للفترة يظل داخلها. */
    public function scopeCovering($query, \DateTimeInterface|string $date)
    {
        $day = \Carbon\Carbon::parse($date)->toDateString();

        return $query->whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day);
    }

    /**
     * Get current open period
     */
    public static function getCurrentPeriod(): ?self
    {
        return self::where('status', 'Open')->covering(now())->first();
    }

    /**
     * Get period for a specific date
     */
    public static function getPeriodForDate(\DateTime|string $date): ?self
    {
        $date = is_string($date) ? \Carbon\Carbon::parse($date) : \Carbon\Carbon::instance($date);

        $covering = fn ($q) => $q->covering($date)->first();

        // فترات أُنشئت من الكونسول بلا tenant_id تبقى صالحة كبديل
        return $covering(self::query())
            ?? $covering(self::withoutGlobalScope('tenant')->whereNull('tenant_id'));
    }

    /**
     * فترة الحفظ والترحيل: سنة اليوم التي لم تُنشأ لها أي فترة تُفتح فتراتها تلقائياً،
     * وإلا توقفت كل الحسابات أول كل سنة. السنوات الأخرى تُنشأ بقرار من شاشة الفترات.
     */
    public static function forPosting(\DateTimeInterface|string $date): ?self
    {
        $date = \Carbon\Carbon::parse($date);
        if ($period = self::getPeriodForDate($date)) {
            return $period;
        }
        $month = self::yearStartMonth();
        $start = now()->startOfMonth()->subMonthsNoOverflow((now()->month - $month + 12) % 12);
        $end = $start->copy()->addMonthsNoOverflow(11)->endOfMonth();
        if (! $date->between($start, $end) || self::overlapping($start, $end)->exists()) {
            return null;
        }
        self::createPeriodsForYear($start->year);

        return self::getPeriodForDate($date);
    }

    private static function yearStartMonth(): int
    {
        return min(12, max(1, (int) \App\Models\ModuleSetting::get('accounting.fiscal_year_start_month', 1)));
    }

    /** يمنع حفظ مستند يترحّل تلقائياً في تاريخ بلا فترة مفتوحة (وإلا يُحفظ بلا قيد). */
    public static function assertOpenFor(\DateTimeInterface|string|null $date, string $field = 'error', ?self $period = null): self
    {
        $day = \Carbon\Carbon::parse($date ?? now());
        $period ??= self::forPosting($day);

        if ($period && ! $period->isLocked()) {
            return $period;
        }

        $message = $period
            ? "لا يمكن الحفظ: الفترة المحاسبية ({$period->period_name}) مغلقة. أعد فتحها من شاشة الفترات المالية (بصلاحية إعادة الفتح)"
            : 'لا يمكن الحفظ: لا توجد فترة محاسبية تغطي التاريخ '.$day->toDateString().'. أنشئ فترات السنة من شاشة الفترات المالية';

        throw \Illuminate\Validation\ValidationException::withMessages([$field => $message]);
    }

    /**
     * Create periods for a fiscal year
     */
    public static function createPeriodsForYear(int $year): void
    {
        $tenantId = static::currentTenantId();
        $startMonth = self::yearStartMonth();
        // Fiscal year $year starts at $startMonth of calendar year $year; period_number counts from it.
        for ($number = 1; $number <= 12; $number++) {
            $startDate = \Carbon\Carbon::create($year, $startMonth, 1)->addMonthsNoOverflow($number - 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();

            $periodName = $startDate->format('F Y');

            $match = [
                'fiscal_year' => $year,
                'period_number' => $number,
            ];
            if ($tenantId !== null) {
                $match['tenant_id'] = $tenantId;
            }
            // شهر تغطيه فترة أخرى لا يُنشأ مرتين: التاريخ الواحد له فترة واحدة
            if (self::overlapping($startDate, $endDate)->exists()) {
                continue;
            }

            self::firstOrCreate(
                $match,
                [
                    'period_name' => $periodName,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'status' => 'Open',
                ]
            );
        }
    }

    /**
     * Scope for open periods
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'Open');
    }

    /**
     * Scope for closed periods
     */
    public function scopeClosed($query)
    {
        return $query->where('status', 'Closed');
    }
}
