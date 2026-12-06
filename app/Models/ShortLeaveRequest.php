<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShortLeaveRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'date',
        'start_time',
        'end_time',
        'duration_minutes',
        'type',
        'reason',
        'status',
        'hr_notes',
        'admin_notes',
        'hr_reviewed_by',
        'hr_reviewed_at',
        'admin_reviewed_by',
        'admin_reviewed_at',
        'rejection_reason',
        'attachment',
    ];

    protected $casts = [
        'date' => 'date',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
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
     * Calculate duration in minutes if not set
     */
    public function calculateDuration(): int
    {
        if ($this->duration_minutes) {
            return $this->duration_minutes;
        }

        if ($this->start_time && $this->end_time) {
            $start = Carbon::parse($this->start_time);
            $end = Carbon::parse($this->end_time);

            return $end->diffInMinutes($start);
        }

        // Default durations based on type
        return match ($this->type) {
            'half_day' => 240, // 4 hours
            'early_leave' => 120, // 2 hours
            'late_arrival' => 60, // 1 hour
            default => 0,
        };
    }

    /**
     * Get formatted duration
     */
    public function getFormattedDurationAttribute(): string
    {
        $minutes = $this->calculateDuration();
        $hours = intval($minutes / 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        } elseif ($hours > 0) {
            return "{$hours}h";
        } else {
            return "{$mins}m";
        }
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
    public function rejectByHR(User $hrUser, string $reason, ?string $notes = null): void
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
    public function rejectByAdmin(User $adminUser, string $reason, ?string $notes = null): void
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
     * Scope for rejected requests
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
