<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryAdvanceRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payment_method',
        'bank_account_id',
        'user_id',
        'amount',
        'reason',
        'repayment_type',
        'installment_months',
        'monthly_deduction',
        'expected_repayment_date',
        'status',
        'hr_notes',
        'admin_notes',
        'hr_reviewed_by',
        'hr_reviewed_at',
        'admin_reviewed_by',
        'admin_reviewed_at',
        'rejection_reason',
        'disbursement_date',
        'remaining_balance',
        'attachment',
        'repayment_start_date',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'monthly_deduction' => 'decimal:2',
        'remaining_balance' => 'decimal:2',
        'expected_repayment_date' => 'date',
        'disbursement_date' => 'date',
        'repayment_start_date' => 'date:Y-m-d',
        'hr_reviewed_at' => 'datetime',
        'admin_reviewed_at' => 'datetime',
    ];

    /**
     * Get the user who made the request
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the HR user who reviewed the request
     */
    public function hrReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_reviewed_by');
    }

    /**
     * Get the admin user who reviewed the request
     */
    public function adminReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_reviewed_by');
    }

    /**
     * Get all approval records for this request
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(RequestApproval::class, 'approvable');
    }

    /**
     * Get journal entries for this salary advance (when disbursed).
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(\App\Models\Finance\JournalEntry::class, 'reference_id')
            ->where('reference_type', 'salary_advance_request');
    }

    public function postponements(): HasMany
    {
        return $this->hasMany(SalaryAdvancePostponement::class);
    }

    /** السلف المستحق قسطها هذا الشهر: بدأ سدادها ولم يُرحَّل. */
    public function scopeDueIn($query, int $year, int $month)
    {
        $end = now()->setDate($year, $month, 1)->endOfMonth()->toDateString();

        // مع شهر بداية محدد لا خصم قبله ولا قبل الصرف؛ بدونه السلوك القديم
        return $query->where(fn ($q) => $q->whereNull('repayment_start_date')
            ->orWhere(fn ($w) => $w->whereDate('repayment_start_date', '<=', $end)
                ->where(fn ($d) => $d->whereNull('disbursement_date')->orWhereDate('disbursement_date', '<=', $end))))
            ->whereDoesntHave('postponements', fn ($q) => $q->where('status', 'approved')->where('year', $year)->where('month', $month));
    }

    /**
     * جدول الأقساط المتوقع من شهر الصرف أو شهر البداية المختار (الأبعد). لا توجد صفوف مخزنة: المدفوع من رواتب الأشهر والباقي من الرصيد.
     *
     * @return list<array{month: int, year: int, amount: float, status: string, locked: bool}>
     */
    public function schedule(): array
    {
        if (! in_array($this->status, ['approved', 'disbursed', 'repaid'], true)) {
            return [];
        }
        $postponed = $this->postponements()->where('status', 'approved')->get()->keyBy(fn ($p) => $p->year * 12 + $p->month);
        $salaries = Salary::where('user_id', $this->user_id)->get()->keyBy(fn ($s) => $s->year * 12 + $s->month);
        $start = $this->disbursement_date ?? now();
        $start = $start->year * 12 + $start->month;
        if ($from = $this->repayment_start_date) {
            $start = max($start, $from->year * 12 + $from->month);
        }
        $current = now()->year * 12 + now()->month;
        $monthly = (float) $this->calculateMonthlyDeduction();
        $left = $monthly > 0 ? (float) $this->remaining_balance : 0.0;
        $last = (int) max($postponed->keys()->max(), $salaries->where('status', 'paid')->keys()->max());

        $rows = [];
        for ($i = $start; $i <= $last || $left > 0; $i++) {
            $salary = $salaries->get($i);
            $locked = in_array($salary?->status, ['approved', 'paid'], true);
            $deducted = $locked
                ? (float) collect($salary->breakdown ?? [])->whereIn('key', \App\Services\HR\PayrollCalculationService::ADVANCE_KEYS)->sum('value')
                : 0.0;
            $amount = 0.0;
            if ($postponed->has($i)) {
                $status = 'postponed';
            } elseif ($salary?->status === 'paid') {
                if ($deducted <= 0) {
                    continue;
                }
                [$status, $amount] = ['paid', min($monthly, $deducted)];
            } else {
                // شهر فات بلا راتب، أو راتبه اعتُمد بلا قسط: ليس مستحقاً
                if ($left <= 0 || ($locked && $deducted <= 0) || (! $salary && $i < $current)) {
                    continue;
                }
                [$status, $amount] = ['due', round(min($monthly, $left), 2)];
                $left = round($left - $amount, 2);
            }
            $rows[] = ['month' => ($i - 1) % 12 + 1, 'year' => intdiv($i - 1, 12), 'amount' => $amount, 'status' => $status, 'locked' => $locked];
        }

        return $rows;
    }

    /**
     * Calculate monthly deduction if not set
     */
    public function calculateMonthlyDeduction(): float
    {
        if ($this->monthly_deduction) {
            return $this->monthly_deduction;
        }

        if ($this->repayment_type === 'installments' && $this->installment_months > 0) {
            return round($this->amount / $this->installment_months, 2);
        }

        return $this->amount; // Single payment
    }

    /**
     * Check if request can be approved by HR
     */
    public function canBeApprovedByHR(): bool
    {
        return $this->status === 'pending_hr_review';
    }

    /**
     * Check if request can be approved by Admin
     */
    public function canBeApprovedByAdmin(): bool
    {
        return $this->status === 'pending_admin_review';
    }

    /**
     * Approve request by HR
     */
    public function approveByHR(User $hrUser, ?string $notes = null): void
    {
        $this->update([
            'status' => 'pending_admin_review',
            'hr_reviewed_by' => $hrUser->id,
            'hr_reviewed_at' => now(),
            'hr_notes' => $notes,
        ]);

        // Create approval record
        $this->approvals()->create([
            'approval_level' => 'hr',
            'action' => 'approved',
            'approved_by' => $hrUser->id,
            'notes' => $notes,
            'approved_at' => now(),
        ]);
    }

    /**
     * Reject request by HR
     */
    public function rejectByHR(User $hrUser, ?string $reason = null, ?string $notes = null): void
    {
        $this->update([
            'status' => 'rejected',
            'hr_reviewed_by' => $hrUser->id,
            'hr_reviewed_at' => now(),
            'hr_notes' => $notes,
            'rejection_reason' => $reason,
        ]);

        // Create approval record
        $this->approvals()->create([
            'approval_level' => 'hr',
            'action' => 'rejected',
            'approved_by' => $hrUser->id,
            'notes' => $notes,
            'rejection_reason' => $reason,
            'approved_at' => now(),
        ]);
    }

    /**
     * Approve request by Admin
     */
    public function approveByAdmin(User $adminUser, ?string $notes = null): void
    {
        $this->update([
            'status' => 'approved',
            'admin_reviewed_by' => $adminUser->id,
            'admin_reviewed_at' => now(),
            'admin_notes' => $notes,
            'remaining_balance' => $this->amount, // Set initial balance
        ]);

        // Create approval record
        $this->approvals()->create([
            'approval_level' => 'admin',
            'action' => 'approved',
            'approved_by' => $adminUser->id,
            'notes' => $notes,
            'approved_at' => now(),
        ]);
    }

    /**
     * Reject request by Admin
     */
    public function rejectByAdmin(User $adminUser, ?string $reason = null, ?string $notes = null): void
    {
        $this->update([
            'status' => 'rejected',
            'admin_reviewed_by' => $adminUser->id,
            'admin_reviewed_at' => now(),
            'admin_notes' => $notes,
            'rejection_reason' => $reason,
        ]);

        // Create approval record
        $this->approvals()->create([
            'approval_level' => 'admin',
            'action' => 'rejected',
            'approved_by' => $adminUser->id,
            'notes' => $notes,
            'rejection_reason' => $reason,
            'approved_at' => now(),
        ]);
    }

    /**
     * Mark as disbursed
     */
    public function markAsDisbursed(): void
    {
        $this->update([
            'status' => 'disbursed',
            'disbursement_date' => now(),
        ]);
    }

    /**
     * Process repayment
     */
    public function processRepayment(float $amount): void
    {
        $newBalance = max(0, $this->remaining_balance - $amount);

        $this->update([
            'remaining_balance' => $newBalance,
            'status' => $newBalance <= 0 ? 'repaid' : 'disbursed',
        ]);
    }

    /**
     * Get repayment progress percentage
     */
    public function getRepaymentProgressAttribute(): float
    {
        if ($this->amount <= 0) {
            return 0;
        }

        $paidAmount = $this->amount - $this->remaining_balance;

        return round(($paidAmount / $this->amount) * 100, 2);
    }

    /**
     * Scope for pending HR review
     */
    public function scopePendingHRReview($query)
    {
        return $query->where('status', 'pending_hr_review');
    }

    /**
     * Scope for pending admin review
     */
    public function scopePendingAdminReview($query)
    {
        return $query->where('status', 'pending_admin_review');
    }

    /**
     * Scope for approved requests
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for disbursed requests
     */
    public function scopeDisbursed($query)
    {
        return $query->where('status', 'disbursed');
    }

    /**
     * Scope for repaid requests
     */
    public function scopeRepaid($query)
    {
        return $query->where('status', 'repaid');
    }

    /**
     * Scope for rejected requests
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
