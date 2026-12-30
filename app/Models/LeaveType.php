<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'description',
        'max_days_per_year',
        'is_paid',
        'requires_approval',
        'requires_attachment',
        'is_carry_forward',
        'color',
        'is_active',
    ];

    protected $casts = [
        'max_days_per_year' => 'integer',
        'is_paid' => 'boolean',
        'requires_approval' => 'boolean',
        'requires_attachment' => 'boolean',
        'is_carry_forward' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePaid($query)
    {
        return $query->where('is_paid', true);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name_ar ?? $this->name;
    }

    /**
     * Check if leave type allows carry forward
     */
    public function allowsCarryForward(): bool
    {
        return $this->is_carry_forward;
    }

    /**
     * Check if leave type requires approval
     */
    public function requiresApproval(): bool
    {
        return $this->requires_approval;
    }

    /**
     * Get leave type rules summary
     */
    public function getRulesSummary(): array
    {
        return [
            'max_days_per_year' => $this->max_days_per_year,
            'is_paid' => $this->is_paid,
            'requires_approval' => $this->requires_approval,
            'is_carry_forward' => $this->is_carry_forward,
            'is_active' => $this->is_active,
        ];
    }

    /**
     * Initialize balances for all active employees
     */
    public function initializeBalancesForAllEmployees($year = null): int
    {
        $year = $year ?? now()->year;
        $count = 0;

        $activeEmployees = User::where('status', 'active')->get();

        foreach ($activeEmployees as $employee) {
            LeaveBalance::initializeBalance($employee->id, $this->id, $year);
            $count++;
        }

        return $count;
    }

    /**
     * Get usage statistics for this leave type
     */
    public function getUsageStatistics($year = null): array
    {
        $year = $year ?? now()->year;

        $balances = $this->balances()->forYear($year)->get();
        $leaves = $this->leaves()->whereYear('start_date', $year)->approved()->get();

        return [
            'leave_type' => $this->display_name,
            'year' => $year,
            'total_employees' => $balances->count(),
            'total_allocated' => $balances->sum('total_allocated'),
            'total_used' => $balances->sum('used'),
            'total_remaining' => $balances->sum('remaining'),
            'total_requests' => $leaves->count(),
            'average_days_per_employee' => $balances->count() > 0 ?
                round($balances->sum('used') / $balances->count(), 1) : 0,
            'utilization_rate' => $balances->sum('total_allocated') > 0 ?
                round(($balances->sum('used') / $balances->sum('total_allocated')) * 100, 1) : 0,
        ];
    }

    /**
     * Validate leave request against type rules
     */
    public function validateLeaveRequest($startDate, $endDate, $totalDays): array
    {
        $errors = [];

        if (! $this->is_active) {
            $errors[] = 'This leave type is not currently active';
        }

        if ($this->max_days_per_year && $totalDays > $this->max_days_per_year) {
            $errors[] = "Maximum {$this->max_days_per_year} days allowed per year for this leave type";
        }

        // Add any additional validation rules specific to leave types
        // This can be extended based on business requirements

        return $errors;
    }

    /**
     * Scope for leave types that require approval
     */
    public function scopeRequiresApproval($query)
    {
        return $query->where('requires_approval', true);
    }

    /**
     * Scope for leave types that allow carry forward
     */
    public function scopeCarryForward($query)
    {
        return $query->where('is_carry_forward', true);
    }

    /**
     * Get formatted max days display
     */
    public function getFormattedMaxDaysAttribute(): string
    {
        if (! $this->max_days_per_year) {
            return 'Unlimited';
        }

        return $this->max_days_per_year.' days per year';
    }
}
