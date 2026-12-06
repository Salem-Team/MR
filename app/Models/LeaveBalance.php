<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'leave_type_id',
        'year',
        'total_allocated',
        'used',
        'remaining',
        'carried_forward',
    ];

    protected $casts = [
        'year' => 'integer',
        'total_allocated' => 'integer',
        'used' => 'integer',
        'remaining' => 'integer',
        'carried_forward' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function scopeForYear($query, $year)
    {
        return $query->where('year', $year);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Initialize leave balance for a user and leave type
     */
    public static function initializeBalance($userId, $leaveTypeId, $year = null): self
    {
        $year = $year ?? now()->year;

        $leaveType = LeaveType::find($leaveTypeId);
        if (! $leaveType) {
            throw new \Exception('Leave type not found');
        }

        return static::firstOrCreate(
            [
                'user_id' => $userId,
                'leave_type_id' => $leaveTypeId,
                'year' => $year,
            ],
            [
                'total_allocated' => $leaveType->max_days_per_year ?? 0,
                'used' => 0,
                'remaining' => $leaveType->max_days_per_year ?? 0,
                'carried_forward' => 0,
            ]
        );
    }

    /**
     * Carry forward unused balance to next year
     */
    public function carryForwardToNextYear($maxCarryForward = null): ?self
    {
        if (! $this->leaveType->is_carry_forward || $this->remaining <= 0) {
            return null;
        }

        $carryForwardAmount = $maxCarryForward ?
            min($this->remaining, $maxCarryForward) :
            $this->remaining;

        $nextYear = $this->year + 1;
        $leaveType = $this->leaveType;

        $nextYearBalance = static::firstOrCreate(
            [
                'user_id' => $this->user_id,
                'leave_type_id' => $this->leave_type_id,
                'year' => $nextYear,
            ],
            [
                'total_allocated' => $leaveType->max_days_per_year ?? 0,
                'used' => 0,
                'remaining' => $leaveType->max_days_per_year ?? 0,
                'carried_forward' => 0,
            ]
        );

        $nextYearBalance->update([
            'carried_forward' => $carryForwardAmount,
            'total_allocated' => ($leaveType->max_days_per_year ?? 0) + $carryForwardAmount,
            'remaining' => $nextYearBalance->remaining + $carryForwardAmount,
        ]);

        return $nextYearBalance;
    }

    /**
     * Get available balance (remaining + carried forward)
     */
    public function getAvailableBalanceAttribute(): int
    {
        return $this->remaining;
    }

    /**
     * Check if balance is sufficient for requested days
     */
    public function isSufficient($requestedDays): bool
    {
        return $this->remaining >= $requestedDays;
    }

    /**
     * Use leave days from balance
     */
    public function useLeave($days): void
    {
        if (! $this->isSufficient($days)) {
            throw new \Exception('Insufficient leave balance');
        }

        $this->increment('used', $days);
        $this->decrement('remaining', $days);
    }

    /**
     * Restore leave days to balance
     */
    public function restoreLeave($days): void
    {
        $this->decrement('used', $days);
        $this->increment('remaining', $days);
    }

    /**
     * Get balance summary
     */
    public function getSummary(): array
    {
        return [
            'leave_type' => $this->leaveType->display_name,
            'year' => $this->year,
            'total_allocated' => $this->total_allocated,
            'carried_forward' => $this->carried_forward,
            'used' => $this->used,
            'remaining' => $this->remaining,
            'percentage_used' => $this->total_allocated > 0 ?
                round(($this->used / $this->total_allocated) * 100, 1) : 0,
        ];
    }

    /**
     * Scope for balances with remaining days
     */
    public function scopeWithRemaining($query)
    {
        return $query->where('remaining', '>', 0);
    }

    /**
     * Scope for current year balances
     */
    public function scopeCurrentYear($query)
    {
        return $query->where('year', now()->year);
    }

    /**
     * Get user's total leave balance across all types for a year
     */
    public static function getUserTotalBalance($userId, $year = null): array
    {
        $year = $year ?? now()->year;

        $balances = static::with('leaveType')
            ->where('user_id', $userId)
            ->where('year', $year)
            ->get();

        return [
            'year' => $year,
            'total_allocated' => $balances->sum('total_allocated'),
            'total_used' => $balances->sum('used'),
            'total_remaining' => $balances->sum('remaining'),
            'total_carried_forward' => $balances->sum('carried_forward'),
            'by_type' => $balances->map(fn ($balance) => $balance->getSummary())->toArray(),
        ];
    }
}
