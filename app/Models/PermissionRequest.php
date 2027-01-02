<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class PermissionRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'description',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'admin_notes',
        'attachment',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
    ];

    // Permission request types
    const TYPE_EARLY_LEAVE = 'early_leave';

    const TYPE_LATE_ARRIVAL = 'late_arrival';

    const TYPE_WORK_FROM_HOME = 'work_from_home';

    const TYPE_OVERTIME = 'overtime';

    const TYPE_MEETING_PERMISSION = 'meeting_permission';

    const TYPE_TRAINING = 'training';

    const TYPE_PERSONAL = 'personal';

    const TYPE_MEDICAL = 'medical';

    const TYPE_OTHER = 'other';

    // Status constants
    const STATUS_PENDING = 'pending';

    const STATUS_APPROVED = 'approved';

    const STATUS_REJECTED = 'rejected';

    const STATUS_CANCELLED = 'cancelled';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Get status label in Arabic
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'قيد الانتظار',
            'approved' => 'موافق عليه',
            'rejected' => 'مرفوض',
            'cancelled' => 'ملغي',
            default => $this->status,
        };
    }

    /**
     * Get type label in Arabic
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_EARLY_LEAVE => 'إذن انصراف مبكر',
            self::TYPE_LATE_ARRIVAL => 'إذن تأخير',
            self::TYPE_WORK_FROM_HOME => 'العمل من المنزل',
            self::TYPE_OVERTIME => 'ساعات إضافية',
            self::TYPE_MEETING_PERMISSION => 'إذن اجتماع',
            self::TYPE_TRAINING => 'تدريب',
            self::TYPE_PERSONAL => 'شخصي',
            self::TYPE_MEDICAL => 'طبي',
            self::TYPE_OTHER => 'أخرى',
            default => $this->type,
        };
    }

    /**
     * Get all available request types
     */
    public static function getRequestTypes(): array
    {
        return [
            self::TYPE_EARLY_LEAVE => 'إذن انصراف مبكر',
            self::TYPE_LATE_ARRIVAL => 'إذن تأخير',
            self::TYPE_WORK_FROM_HOME => 'العمل من المنزل',
            self::TYPE_OVERTIME => 'ساعات إضافية',
            self::TYPE_MEETING_PERMISSION => 'إذن اجتماع',
            self::TYPE_TRAINING => 'تدريب',
            self::TYPE_PERSONAL => 'شخصي',
            self::TYPE_MEDICAL => 'طبي',
            self::TYPE_OTHER => 'أخرى',
        ];
    }

    /**
     * Check if request can be approved
     */
    public function canBeApproved(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if request can be rejected
     */
    public function canBeRejected(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if request can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_APPROVED]);
    }

    /**
     * Approve the request
     */
    public function approve($approverId, $notes = null): bool
    {
        if (! $this->canBeApproved()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_APPROVED,
            'approved_by' => $approverId,
            'approved_at' => now(),
            'admin_notes' => $notes,
        ]);

        return true;
    }

    /**
     * Reject the request
     */
    public function reject($approverId, $reason, $notes = null): bool
    {
        if (! $this->canBeRejected()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_REJECTED,
            'approved_by' => $approverId,
            'approved_at' => now(),
            'rejection_reason' => $reason,
            'admin_notes' => $notes,
        ]);

        return true;
    }

    /**
     * Cancel the request
     */
    public function cancel(): bool
    {
        if (! $this->canBeCancelled()) {
            return false;
        }

        $this->update([
            'status' => self::STATUS_CANCELLED,
        ]);

        return true;
    }

    /**
     * Check if user is admin or HR manager
     */
    public function shouldAutoApprove(): bool
    {
        return $this->user->hasRole('admin') || $this->user->hasRole('hr_manager');
    }

    /**
     * Get attachment URL
     */
    public function getAttachmentUrlAttribute(): ?string
    {
        if (! $this->attachment) {
            return null;
        }

        // Use relative path for better local dev compatibility
        return '/storage/'.$this->attachment;
    }

    /**
     * Check if request has attachment
     */
    public function hasAttachment(): bool
    {
        return ! empty($this->attachment) && Storage::disk('public')->exists($this->attachment);
    }

    /**
     * Get request duration in hours
     */
    public function getDurationInHours(): ?float
    {
        if (! $this->start_time || ! $this->end_time) {
            return null;
        }

        $start = Carbon::parse($this->start_time);
        $end = Carbon::parse($this->end_time);

        return $start->diffInHours($end, true);
    }

    /**
     * Get request duration in days
     */
    public function getDurationInDays(): ?int
    {
        if (! $this->start_date || ! $this->end_date) {
            return null;
        }

        return (int) round($this->start_date->diffInDays($this->end_date)) + 1;
    }

    /**
     * Get formatted duration
     */
    public function getFormattedDuration(): string
    {
        $days = $this->getDurationInDays();
        $hours = $this->getDurationInHours();

        if ($days && $days > 1) {
            return $days.' أيام';
        } elseif ($hours) {
            return $hours.' ساعات';
        }

        return 'غير محدد';
    }

    /**
     * Get request summary
     */
    public function getSummary(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'title' => $this->title,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'user_name' => $this->user->name,
            'employee_code' => $this->user->employee_code,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'duration' => $this->getFormattedDuration(),
            'approved_by' => $this->approver?->name,
            'approved_at' => $this->approved_at?->format('Y-m-d H:i'),
            'has_attachment' => $this->hasAttachment(),
            'attachment_url' => $this->attachment_url,
            'is_image' => $this->attachment && in_array(strtolower(pathinfo($this->attachment, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg']),
            'created_at' => $this->created_at->format('Y-m-d H:i'),
        ];
    }

    /**
     * Get statistics for a period
     */
    public static function getStatistics($year = null, $month = null, $userId = null): array
    {
        $query = static::query();

        if ($year) {
            $query->whereYear('created_at', $year);
        }

        if ($month) {
            $query->whereMonth('created_at', $month);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $total = $query->count();
        $pending = (clone $query)->where('status', self::STATUS_PENDING)->count();
        $approved = (clone $query)->where('status', self::STATUS_APPROVED)->count();
        $rejected = (clone $query)->where('status', self::STATUS_REJECTED)->count();

        // Type distribution
        $typeDistribution = (clone $query)
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->orderByDesc('count')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->type => $item->count];
            })
            ->toArray();

        return [
            'total_requests' => $total,
            'pending_requests' => $pending,
            'approved_requests' => $approved,
            'rejected_requests' => $rejected,
            'approval_rate' => $total > 0 ? round(($approved / $total) * 100, 1) : 0,
            'type_distribution' => $typeDistribution,
        ];
    }
}
