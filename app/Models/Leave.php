<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\TwoStageApproval;
use App\Services\HR\PayrollCalculationService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Leave extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes, TwoStageApproval;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'attachment',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'admin_notes',
        'is_paid',
        'replaces_leave_id',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
        'total_days' => 'integer',
        'is_paid' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** الإجازة المعتمدة التي يطلب هذا الصف تعديلها. */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_leave_id');
    }

    public function pendingChange(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_leave_id')->where('status', 'pending');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'approved' => 'موافق عليه',
            'rejected' => 'مرفوض',
            'cancelled' => 'ملغي',
            default => (string) ($this->status ?? ''),
        };
    }

    /**
     * Calculate total days between start and end date
     */
    public function calculateTotalDays(): int
    {
        if (! $this->start_date || ! $this->end_date) {
            return 0;
        }

        // round: يوم بداية التوقيت الصيفي 23 ساعة، فالعدد كان يخرج بكسر ويُحفظ ناقصاً يوماً
        return (int) round($this->start_date->diffInDays($this->end_date)) + 1;
    }

    /**
     * Calculate working days between start and end date (excluding weekends)
     */
    public function calculateWorkingDays(): int
    {
        if (! $this->start_date || ! $this->end_date) {
            return 0;
        }

        $workingDays = 0;
        $weekend = array_map(fn ($d) => array_search($d, ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], true), (array) \App\Models\ModuleSetting::get('hr.weekend_days', ['fri', 'sat']));
        $currentDate = $this->start_date->copy();

        while ($currentDate->lte($this->end_date)) {
            // Skip configured weekend days (default Friday and Saturday)
            if (! in_array($currentDate->dayOfWeek, $weekend, true)) {
                $workingDays++;
            }
            $currentDate->addDay();
        }

        return $workingDays;
    }

    /**
     * Check if leave dates overlap with existing approved leaves
     */
    public function hasOverlapWithExistingLeaves(): bool
    {
        if (! $this->start_date || ! $this->end_date || ! $this->user_id) {
            return false;
        }

        $query = static::where('user_id', $this->user_id)
            ->where('status', 'approved')
            ->where(function ($q) {
                $q->whereBetween('start_date', [$this->start_date, $this->end_date])
                    ->orWhereBetween('end_date', [$this->start_date, $this->end_date])
                    ->orWhere(function ($q2) {
                        $q2->where('start_date', '<=', $this->start_date)
                            ->where('end_date', '>=', $this->end_date);
                    });
            });

        // Exclude current leave if updating
        if ($this->exists) {
            $query->where('id', '!=', $this->id);
        }

        if ($this->replaces_leave_id) {
            $query->where('id', '!=', $this->replaces_leave_id);
        }

        return $query->exists();
    }

    /**
     * Validate leave dates
     */
    public function validateDates(): array
    {
        $errors = [];

        if (! $this->start_date || ! $this->end_date) {
            $errors[] = 'Start date and end date are required';

            return $errors;
        }

        if ($this->start_date->gt($this->end_date)) {
            $errors[] = 'Start date must be before or equal to end date';
        }

        $pastDays = (int) \App\Models\ModuleSetting::get('hr.leave_past_days', 7);
        if ($this->start_date->isPast() && $this->start_date->lt(now()->subDays($pastDays))) {
            $errors[] = "Cannot request leave for dates more than {$pastDays} days in the past";
        }

        if ($this->hasOverlapWithExistingLeaves()) {
            $errors[] = 'Leave dates overlap with existing approved leave';
        }

        return $errors;
    }

    /**
     * Check if user has sufficient leave balance
     */
    public function hasSufficientBalance(): bool
    {
        if (! $this->user_id || ! $this->leave_type_id || ! $this->total_days) {
            return false;
        }

        // موظف جديد أو سنة جديدة: أول طلب يفتح رصيده السنوي بدل رفضه
        $balance = LeaveBalance::initializeBalance($this->user_id, $this->leave_type_id, $this->start_date->year);

        // أيام الإجازة الأصلية ترجع للرصيد عند اعتماد التعديل
        $original = $this->replaces;
        $credit = $original?->status === 'approved'
            && (int) $original->leave_type_id === (int) $this->leave_type_id
            && $original->start_date->year === $this->start_date->year ? $original->total_days : 0;

        return $balance->remaining + $credit >= $this->total_days;
    }

    /**
     * Approve the leave request
     */
    public function approve($approverId, $adminNotes = null): void
    {
        if ($this->status !== 'pending') {
            throw new \Exception('Only pending leaves can be approved');
        }

        if ($this->awaitsManager()) {
            throw new \Exception('بانتظار موافقة المدير المباشر');
        }

        DB::transaction(function () use ($approverId, $adminNotes) {
            // قفل الصف وإعادة فحصه حتى لا يُخصم الرصيد مرتين
            $locked = static::lockForUpdate()->find($this->id);
            if ($locked?->status !== 'pending') {
                throw new \Exception('Only pending leaves can be approved');
            }
            $this->setRawAttributes($locked->getAttributes(), true);
            if ($this->awaitsManager()) {
                throw new \Exception('بانتظار موافقة المدير المباشر');
            }

            $original = $this->replaces_leave_id ? static::lockForUpdate()->find($this->replaces_leave_id) : null;
            if ($this->replaces_leave_id) {
                if ($original?->status !== 'approved') {
                    throw new \Exception('الإجازة الأصلية لم تعد معتمدة');
                }
                if (! $original->start_date->isFuture()) {
                    throw new \Exception('الإجازة الأصلية بدأت بالفعل ولا يمكن اعتماد تعديلها');
                }
                $this->setRelation('replaces', $original);
            }

            if ($this->hasOverlapWithExistingLeaves()) {
                throw new \Exception('المواعيد تتداخل مع إجازة معتمدة أخرى');
            }

            if (! $this->hasSufficientBalance()) {
                throw new \Exception('Insufficient leave balance');
            }

            $this->update([
                'status' => 'approved',
                'approved_by' => $approverId,
                'approved_at' => now(),
                'admin_notes' => $adminNotes,
            ]);

            // يرد رصيد الأصلية قبل خصم الجديدة
            $original?->cancel();

            // Update leave balance
            $this->updateLeaveBalance();

            $this->turnAbsenceIntoLeave();
        });
    }

    /** أيام الغياب المسجلة داخل الإجازة تصبح إجازة، وراتب الشهر المعلق يعاد حسابه. */
    private function turnAbsenceIntoLeave(): void
    {
        Attendance::where('user_id', $this->user_id)
            ->whereDate('date', '>=', $this->start_date)
            ->whereDate('date', '<=', $this->end_date)
            ->where('status', 'absent')
            ->whereNull('check_in')
            ->get()
            ->each->update(['status' => 'on_leave']);

        $payroll = app(PayrollCalculationService::class);
        for ($month = $this->start_date->copy()->startOfMonth(); $month->lte($this->end_date); $month->addMonth()) {
            $salary = Salary::where('user_id', $this->user_id)->where('year', $month->year)->where('month', $month->month)
                ->where('status', 'pending')->lockForUpdate()->first();
            if (! $salary) {
                continue;
            }
            // خصم السلوك المحفوظ قد يكون مُدخلاً يدوياً فلا يُستبدل بالافتراضي
            $misconduct = collect($salary->breakdown ?? [])->firstWhere('key', 'deduction_misconduct')['value'] ?? null;
            $payroll->applyToSalary($salary, $payroll->calculateForUser(
                $this->user_id, $month->year, $month->month, overrideMisconduct: $misconduct === null ? null : (float) $misconduct,
            ));
            $salary->save();
        }
    }

    /**
     * Reject the leave request
     */
    public function reject($approverId, $rejectionReason, $adminNotes = null): void
    {
        if ($this->status !== 'pending') {
            throw new \Exception('Only pending leaves can be rejected');
        }

        if ($this->awaitsManager()) {
            throw new \Exception('بانتظار موافقة المدير المباشر');
        }

        $this->update([
            'status' => 'rejected',
            'approved_by' => $approverId,
            'approved_at' => now(),
            'rejection_reason' => $rejectionReason,
            'admin_notes' => $adminNotes,
        ]);
    }

    /**
     * Cancel the leave request
     */
    public function cancel(): void
    {
        if (! in_array($this->status, ['pending', 'approved'])) {
            throw new \Exception('Only pending or approved leaves can be cancelled');
        }

        $wasApproved = $this->status === 'approved';

        $this->update([
            'status' => 'cancelled',
        ]);

        // If leave was approved, restore the balance
        if ($wasApproved) {
            $this->restoreLeaveBalance();
        }

        $this->cancelPendingChange();
    }

    public function cancelPendingChange(): void
    {
        $this->pendingChange()->update(['status' => 'cancelled']);
    }

    /**
     * Update leave balance after approval
     */
    public function updateLeaveBalance(): void
    {
        $balance = LeaveBalance::firstOrCreate(
            [
                'user_id' => $this->user_id,
                'leave_type_id' => $this->leave_type_id,
                'year' => $this->start_date->year,
            ],
            [
                'total_allocated' => $this->leaveType->max_days_per_year ?? 0,
                'used' => 0,
                'remaining' => $this->leaveType->max_days_per_year ?? 0,
                'carried_forward' => 0,
            ]
        );

        $balance->increment('used', $this->total_days);
        $balance->decrement('remaining', $this->total_days);
    }

    /**
     * Restore leave balance after cancellation
     */
    public function restoreLeaveBalance(): void
    {
        $balance = LeaveBalance::where('user_id', $this->user_id)
            ->where('leave_type_id', $this->leave_type_id)
            ->where('year', $this->start_date->year)
            ->first();

        if ($balance) {
            $balance->decrement('used', $this->total_days);
            $balance->increment('remaining', $this->total_days);
        }
    }

    /**
     * Check if leave can be modified
     */
    public function canBeModified(): bool
    {
        // Can only modify pending leaves or approved leaves that haven't started yet
        if ($this->status === 'pending') {
            return true;
        }

        if ($this->status === 'approved' && $this->start_date->isFuture()) {
            return true;
        }

        return false;
    }

    /**
     * Check if leave can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'approved']) &&
               ($this->status === 'pending' || $this->start_date->isFuture());
    }

    /**
     * Get formatted date range
     */
    public function getFormattedDateRangeAttribute(): string
    {
        if (! $this->start_date || ! $this->end_date) {
            return '';
        }

        if ($this->start_date->eq($this->end_date)) {
            return $this->start_date->format('Y-m-d');
        }

        return $this->start_date->format('Y-m-d').' to '.$this->end_date->format('Y-m-d');
    }

    /**
     * Scope for leaves in date range
     */
    public function scopeInDateRange($query, $startDate, $endDate)
    {
        return $query->where(function ($q) use ($startDate, $endDate) {
            $q->whereBetween('start_date', [$startDate, $endDate])
                ->orWhereBetween('end_date', [$startDate, $endDate])
                ->orWhere(function ($q2) use ($startDate, $endDate) {
                    $q2->where('start_date', '<=', $startDate)
                        ->where('end_date', '>=', $endDate);
                });
        });
    }

    /**
     * Scope for current year leaves
     */
    public function scopeCurrentYear($query)
    {
        return $query->whereYear('start_date', now()->year);
    }

    /**
     * Scope for upcoming leaves
     */
    public function scopeUpcoming($query)
    {
        return $query->where('start_date', '>', now())
            ->where('status', 'approved');
    }

    /**
     * Scope for active leaves (currently on leave)
     */
    public function scopeActive($query)
    {
        return $query->where('start_date', '<=', now())
            ->where('end_date', '>=', now())
            ->where('status', 'approved');
    }

    /**
     * Check if leave is pending
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if leave is approved
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if leave is rejected
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * Check if leave overlaps with existing leaves (alias for backward compatibility)
     */
    public function hasOverlap(): bool
    {
        return $this->hasOverlapWithExistingLeaves();
    }

    /**
     * Check if leave is upcoming
     */
    public function isUpcoming(): bool
    {
        return $this->start_date->isFuture() && $this->status === 'approved';
    }

    /**
     * Check if leave is ongoing
     */
    public function isOngoing(): bool
    {
        return $this->start_date->isPast() && $this->end_date->isFuture() && $this->status === 'approved';
    }

    /**
     * Check if leave is in the past
     */
    public function isPast(): bool
    {
        return $this->end_date->isPast() && $this->status === 'approved';
    }

    /**
     * Get formatted start date
     */
    public function getFormattedStartDate(): string
    {
        return $this->start_date->format('Y-m-d');
    }

    /**
     * Get formatted end date
     */
    public function getFormattedEndDate(): string
    {
        return $this->end_date->format('Y-m-d');
    }

    /**
     * Get duration in days
     */
    public function getDurationInDays(): int
    {
        return $this->total_days;
    }

    /**
     * Get formatted duration
     */
    public function getFormattedDuration(): string
    {
        return $this->total_days.' '.($this->total_days === 1 ? 'day' : 'days');
    }
}
