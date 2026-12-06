<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeShift extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'shift_id',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeCurrent($query)
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where('effective_from', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $today);
            });
    }

    /**
     * Check if this shift assignment is currently effective
     */
    public function isCurrentlyEffective(): bool
    {
        $today = now()->toDateString();
        $effectiveFrom = $this->effective_from instanceof \Carbon\Carbon
            ? $this->effective_from->toDateString()
            : $this->effective_from;
        $effectiveTo = $this->effective_to instanceof \Carbon\Carbon
            ? $this->effective_to->toDateString()
            : $this->effective_to;

        if ($effectiveFrom > $today) {
            return false;
        }

        if ($effectiveTo && $effectiveTo < $today) {
            return false;
        }

        return $this->is_active;
    }

    /**
     * Check if this shift assignment overlaps with another date range
     */
    public function overlapsWithDateRange(\Carbon\Carbon $startDate, ?\Carbon\Carbon $endDate = null): bool
    {
        $assignmentStart = \Carbon\Carbon::parse($this->effective_from);
        $assignmentEnd = $this->effective_to ? \Carbon\Carbon::parse($this->effective_to) : null;

        // If no end date provided, check if start date falls within assignment range
        if (! $endDate) {
            if ($assignmentEnd) {
                return $startDate->between($assignmentStart, $assignmentEnd);
            }

            return $startDate->greaterThanOrEqualTo($assignmentStart);
        }

        // Check for overlap between two date ranges
        if ($assignmentEnd) {
            return $startDate->lessThanOrEqualTo($assignmentEnd) &&
                   $endDate->greaterThanOrEqualTo($assignmentStart);
        }

        // Assignment has no end date, check if it starts before the range ends
        return $assignmentStart->lessThanOrEqualTo($endDate);
    }

    /**
     * Get the duration of this shift assignment in days
     */
    public function getDurationInDays(): int
    {
        $start = \Carbon\Carbon::parse($this->effective_from);
        $end = $this->effective_to ? \Carbon\Carbon::parse($this->effective_to) : now();

        return $start->diffInDays($end) + 1; // +1 to include both start and end dates
    }

    /**
     * Check if this assignment can be modified (is active and current)
     */
    public function canBeModified(): bool
    {
        return $this->is_active && $this->isCurrentlyEffective();
    }

    /**
     * Scope for overlapping assignments
     */
    public function scopeOverlapping($query, \Carbon\Carbon $startDate, ?\Carbon\Carbon $endDate = null)
    {
        return $query->where('effective_from', '<=', $endDate ?? $startDate)
            ->where(function ($q) use ($startDate) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $startDate);
            });
    }
}
