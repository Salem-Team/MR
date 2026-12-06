<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shift extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'shift_type',
        'start_time',
        'end_time',
        'duration_minutes',
        'break_start_time',
        'break_end_time',
        'break_duration_minutes',
        'working_days',
        'color',
        'description',
        'is_active',
    ];

    protected $casts = [
        'working_days' => 'array',
        'is_active' => 'boolean',
        'duration_minutes' => 'integer',
        'break_duration_minutes' => 'integer',
    ];

    public function employeeShifts(): HasMany
    {
        return $this->hasMany(EmployeeShift::class);
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'employee_shifts')
            ->withPivot('effective_from', 'effective_to', 'is_active')
            ->withTimestamps();
    }

    public function activeEmployees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'employee_shifts')
            ->wherePivot('is_active', true)
            ->withPivot('effective_from', 'effective_to')
            ->withTimestamps();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('shift_type', $type);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name_ar ?? $this->name;
    }

    public function getFormattedTimeAttribute(): string
    {
        return \Carbon\Carbon::parse($this->start_time)->format('h:i A').' - '.\Carbon\Carbon::parse($this->end_time)->format('h:i A');
    }

    public function getTotalWorkingHoursAttribute(): float
    {
        return round(($this->duration_minutes - $this->break_duration_minutes) / 60, 2);
    }

    /**
     * Calculate shift duration in minutes based on start and end time
     */
    public function calculateDurationMinutes(): int
    {
        $start = \Carbon\Carbon::parse($this->start_time);
        $end = \Carbon\Carbon::parse($this->end_time);

        // Handle overnight shifts
        if ($end->lessThan($start)) {
            $end->addDay();
        }

        return $start->diffInMinutes($end);
    }

    /**
     * Calculate break duration in minutes based on break start and end time
     */
    public function calculateBreakDurationMinutes(): int
    {
        if (! $this->break_start_time || ! $this->break_end_time) {
            return 0;
        }

        $breakStart = \Carbon\Carbon::parse($this->break_start_time);
        $breakEnd = \Carbon\Carbon::parse($this->break_end_time);

        // Handle overnight breaks (rare but possible)
        if ($breakEnd->lessThan($breakStart)) {
            $breakEnd->addDay();
        }

        return $breakStart->diffInMinutes($breakEnd);
    }

    /**
     * Get net working minutes (excluding breaks)
     */
    public function getNetWorkingMinutesAttribute(): int
    {
        return $this->duration_minutes - $this->break_duration_minutes;
    }

    /**
     * Check if shift is overnight (crosses midnight)
     */
    public function isOvernightShift(): bool
    {
        $start = \Carbon\Carbon::parse($this->start_time);
        $end = \Carbon\Carbon::parse($this->end_time);

        return $end->lessThan($start);
    }

    /**
     * Check if a specific day is a working day for this shift
     */
    public function isWorkingDay(string $day): bool
    {
        return in_array(strtolower($day), $this->working_days ?? []);
    }

    /**
     * Get formatted working days string
     */
    public function getFormattedWorkingDaysAttribute(): string
    {
        if (empty($this->working_days)) {
            return 'No working days set';
        }

        $days = array_map('ucfirst', $this->working_days);

        return implode(', ', $days);
    }

    /**
     * Check if shift can be deleted (no active employee assignments)
     */
    public function canBeDeleted(): bool
    {
        return ! $this->employeeShifts()->active()->exists();
    }

    /**
     * Get active employee count for this shift
     */
    public function getActiveEmployeeCountAttribute(): int
    {
        return $this->employeeShifts()->active()->count();
    }
}
