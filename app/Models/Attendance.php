<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attendance extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'date',
        'check_in',
        'check_out',
        'total_hours',
        'overtime_minutes',
        'status',
        'is_late',
        'late_minutes',
        'is_early_leave',
        'early_leave_minutes',
        'work_from',
        'notes',
        'check_in_ip',
        'check_out_ip',
        'check_in_location',
        'check_out_location',
        'check_in_lat',
        'check_in_lng',
        'check_out_lat',
        'check_out_lng',
        'locations',
    ];

    protected $casts = [
        'date' => 'date',
        'locations' => 'array',
        'check_in' => 'datetime:H:i:s',
        'check_out' => 'datetime:H:i:s',
        'is_late' => 'boolean',
        'is_early_leave' => 'boolean',
        'total_hours' => 'integer',
        'overtime_minutes' => 'integer',
        'late_minutes' => 'integer',
        'early_leave_minutes' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(AttendanceRequest::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class, 'user_id', 'user_id')
            ->where('attendance_logs.date', $this->date)
            ->orderBy('check_in_at');
    }

    public function scopeForDate($query, $date)
    {
        return $query->where('date', $date);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopePresent($query)
    {
        return $query->where('status', 'present');
    }

    public function scopeAbsent($query)
    {
        return $query->where('status', 'absent');
    }

    public function scopeLate($query)
    {
        return $query->where('is_late', true);
    }

    /** أيام حضرها فعلاً: بصمة دخول أو حضور سجلته الموارد البشرية يدوياً. */
    public function scopeWorked($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('check_in')->orWhereIn('status', ['present', 'late', 'half_day']));
    }

    public function scopeInMonth($query, $year, $month)
    {
        return $query->whereYear('date', $year)
            ->whereMonth('date', $month);
    }

    /**
     * Calculate total hours worked based on check-in and check-out times
     */
    public function calculateTotalHours(): int
    {
        if (! $this->check_in || ! $this->check_out) {
            $this->total_hours = 0;

            return 0;
        }

        $checkIn = \Carbon\Carbon::parse($this->check_in);
        $checkOut = \Carbon\Carbon::parse($this->check_out);

        // Ensure check-out is after check-in
        if ($checkOut->lt($checkIn)) {
            $this->total_hours = 0;

            return 0;
        }

        $totalMinutes = (int) $checkIn->diffInMinutes($checkOut);
        $this->total_hours = $totalMinutes;

        // Calculate overtime based on shift - reload user relation if needed
        if (! $this->relationLoaded('user')) {
            $this->load('user');
        }

        if ($this->user) {
            $shift = $this->user->currentShift($this->date);
            if ($shift) {
                $this->overtime_minutes = max(0, $totalMinutes - $shift->duration_minutes);
            }
        }

        return $totalMinutes;
    }

    /**
     * Calculate overtime minutes based on shift hours
     */
    public function calculateOvertimeMinutes(): int
    {
        $totalMinutes = $this->calculateTotalHours();
        $shift = $this->user->currentShift($this->date);

        if (! $shift) {
            return 0;
        }

        // Use shift duration minutes for overtime calculation
        $shiftDurationMinutes = $shift->duration_minutes;

        return max(0, $totalMinutes - $shiftDurationMinutes);
    }

    /**
     * Detect if employee is late based on shift start time
     */
    public function detectLateArrival(): array
    {
        if (! $this->check_in) {
            return ['is_late' => false, 'late_minutes' => 0];
        }

        $shift = $this->user->currentShift($this->date);
        if (! $shift) {
            return ['is_late' => false, 'late_minutes' => 0];
        }

        // Parse times on the same date for accurate comparison
        $attendanceDate = \Carbon\Carbon::parse($this->date);
        $checkInStr = $this->check_in instanceof \DateTimeInterface
            ? $this->check_in->format('H:i:s')
            : (string) $this->check_in;
        $checkInTime = $attendanceDate->copy()->setTimeFromTimeString($checkInStr);
        $shiftStartTime = $attendanceDate->copy()->setTimeFromTimeString($shift->start_time);

        if ($checkInTime->gt($shiftStartTime->copy()->addMinutes((int) \App\Models\ModuleSetting::get('hr.late_grace_minutes', 0)))) {
            return [
                'is_late' => true,
                'late_minutes' => (int) round($shiftStartTime->diffInMinutes($checkInTime)),
            ];
        }

        return ['is_late' => false, 'late_minutes' => 0];
    }

    /**
     * Detect if employee left early based on shift end time
     */
    public function detectEarlyLeave(): array
    {
        if (! $this->check_out) {
            return ['is_early_leave' => false, 'early_leave_minutes' => 0];
        }

        $shift = $this->user->currentShift($this->date);
        if (! $shift) {
            return ['is_early_leave' => false, 'early_leave_minutes' => 0];
        }

        // Parse times on the same date for accurate comparison
        $attendanceDate = \Carbon\Carbon::parse($this->date);
        $checkOutTime = $attendanceDate->copy()->setTimeFromTimeString($this->check_out);
        $shiftEndTime = $attendanceDate->copy()->setTimeFromTimeString($shift->end_time);

        // Handle overnight shifts
        if ($shift->isOvernightShift()) {
            $shiftEndTime->addDay();
        }

        if ($checkOutTime->lt($shiftEndTime)) {
            return [
                'is_early_leave' => true,
                'early_leave_minutes' => (int) round($checkOutTime->diffInMinutes($shiftEndTime)),
            ];
        }

        return ['is_early_leave' => false, 'early_leave_minutes' => 0];
    }

    /**
     * Auto-calculate and update attendance fields
     *
     * @param  bool  $updateStatus  Whether to automatically update status (false for manual edits)
     */
    public function autoCalculate(bool $updateStatus = true): void
    {
        // Calculate total hours
        $this->total_hours = $this->calculateTotalHours();

        // Calculate overtime
        $this->overtime_minutes = $this->calculateOvertimeMinutes();

        // Detect late arrival
        $lateData = $this->detectLateArrival();
        $this->is_late = $lateData['is_late'];
        $this->late_minutes = $lateData['late_minutes'];

        // Detect early leave
        $earlyLeaveData = $this->detectEarlyLeave();
        $this->is_early_leave = $earlyLeaveData['is_early_leave'];
        $this->early_leave_minutes = $earlyLeaveData['early_leave_minutes'];

        // Only update status automatically during check-in/out, not on manual updates
        if ($updateStatus) {
            if ($this->check_in && $this->check_out) {
                $this->status = 'present';
            } elseif ($this->check_in && ! $this->check_out) {
                $this->status = 'incomplete';
            } else {
                $this->status = 'absent';
            }
        }
    }

    /**
     * Check if attendance can be modified
     */
    public function canBeModified(): bool
    {
        // Can't modify attendance older than the configured window (default 7 days)
        return $this->date->diffInDays(now()) <= (int) \App\Models\ModuleSetting::get('hr.attendance_edit_days', 7);
    }

    /**
     * Recalculate total_hours and check_in/check_out from attendance_logs for this day.
     * Call after check-out when using multiple sessions.
     */
    public function recalculateFromLogs(): void
    {
        $logs = AttendanceLog::where('user_id', $this->user_id)
            ->whereDate('date', $this->date)
            ->orderBy('check_in_at')
            ->get();

        if ($logs->isEmpty()) {
            return;
        }

        $first = $logs->first();
        $this->check_in = $first->check_in_at->format('H:i:s');
        $this->check_in_lat = $first->check_in_lat;
        $this->check_in_lng = $first->check_in_lng;
        $this->check_in_location = $first->check_in_lat && $first->check_in_lng
            ? "{$first->check_in_lat}, {$first->check_in_lng}"
            : $this->check_in_location;

        $last = $logs->last();
        if ($last->check_out_at) {
            $this->check_out = $last->check_out_at->format('H:i:s');
            $this->check_out_lat = $last->check_out_lat;
            $this->check_out_lng = $last->check_out_lng;
            $this->check_out_location = $last->check_out_lat && $last->check_out_lng
                ? "{$last->check_out_lat}, {$last->check_out_lng}"
                : $this->check_out_location;
        } else {
            $this->check_out = null;
            $this->check_out_lat = null;
            $this->check_out_lng = null;
            $this->check_out_location = null;
        }

        $totalMinutes = $logs->sum(fn ($log) => $log->duration_minutes);
        $this->total_hours = $totalMinutes;
        $this->status = $this->check_out ? 'present' : 'incomplete';
        if ($this->relationLoaded('user') && $this->user) {
            try {
                $shift = $this->user->currentShift($this->date);
                $this->overtime_minutes = $shift ? max(0, $totalMinutes - $shift->duration_minutes) : 0;
            } catch (\Throwable $e) {
                $this->overtime_minutes = 0;
            }
        } else {
            $this->overtime_minutes = 0;
        }
        try {
            $lateData = $this->detectLateArrival();
            $this->is_late = $lateData['is_late'];
            $this->late_minutes = $lateData['late_minutes'];
            $earlyData = $this->detectEarlyLeave();
            $this->is_early_leave = $earlyData['is_early_leave'];
            $this->early_leave_minutes = $earlyData['early_leave_minutes'];
        } catch (\Throwable $e) {
            $this->is_late = false;
            $this->late_minutes = 0;
            $this->is_early_leave = false;
            $this->early_leave_minutes = 0;
        }
    }

    /**
     * Get formatted total hours as HH:MM
     */
    public function getFormattedTotalHoursAttribute(): string
    {
        $totalMinutes = max(0, $this->total_hours); // Ensure non-negative
        $hours = intval($totalMinutes / 60);
        $minutes = $totalMinutes % 60;

        return sprintf('%02d:%02d', $hours, $minutes);
    }

    /**
     * Get formatted overtime as HH:MM
     */
    public function getFormattedOvertimeAttribute(): string
    {
        $overtimeMinutes = max(0, $this->overtime_minutes); // Ensure non-negative
        $hours = intval($overtimeMinutes / 60);
        $minutes = $overtimeMinutes % 60;

        return sprintf('%02d:%02d', $hours, $minutes);
    }

    /**
     * Scope for attendance within date range
     */
    public function scopeInDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('date', [$startDate, $endDate]);
    }

    /**
     * Scope for attendance with overtime
     */
    public function scopeWithOvertime($query)
    {
        return $query->where('overtime_minutes', '>', 0);
    }

    /**
     * Scope for incomplete attendance (checked in but not out)
     */
    public function scopeIncomplete($query)
    {
        return $query->where('status', 'incomplete')
            ->whereNotNull('check_in')
            ->whereNull('check_out');
    }

    /**
     * Check in employee with IP and location tracking
     */
    public function checkIn($time = null, $ip = null, $location = null): self
    {
        $this->check_in = $time ?? now()->format('H:i:s');
        $this->check_in_ip = $ip;
        $this->check_in_location = $location;

        // Auto-calculate fields after check-in
        $this->autoCalculate();

        return $this;
    }

    /**
     * Check out employee with IP and location tracking
     */
    public function checkOut($time = null, $ip = null, $location = null): self
    {
        $this->check_out = $time ?? now()->format('H:i:s');
        $this->check_out_ip = $ip;
        $this->check_out_location = $location;

        // Auto-calculate fields after check-out
        $this->autoCalculate();

        return $this;
    }

    /**
     * Create or update attendance record for check-in.
     * Uses updateOrCreate with withTrashed to avoid UNIQUE (user_id, date) violation.
     */
    public static function performCheckIn($userId, $date = null, $ip = null, $location = null): self
    {
        $date = $date ?? now()->toDateString();
        $dateNormalized = is_string($date) ? $date : \Carbon\Carbon::parse($date)->toDateString();

        $attendance = static::withTrashed()
            ->where('user_id', $userId)
            ->whereDate('date', $dateNormalized)
            ->first();

        if ($attendance) {
            if ($attendance->trashed()) {
                $attendance->restore();
            }
            $attendance->status = 'absent';
            $attendance->save();
        } else {
            try {
                $attendance = static::create([
                    'user_id' => $userId,
                    'date' => $dateNormalized,
                    'status' => 'absent',
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException|\Illuminate\Database\QueryException $e) {
                if ($e instanceof \Illuminate\Database\QueryException && strpos($e->getMessage(), 'UNIQUE') === false) {
                    throw $e;
                }
                $attendance = static::withTrashed()
                    ->where('user_id', $userId)
                    ->whereDate('date', $dateNormalized)
                    ->firstOrFail();
                if ($attendance->trashed()) {
                    $attendance->restore();
                }
                $attendance->status = 'absent';
                $attendance->save();
            }
        }

        $attendance->checkIn(now()->format('H:i:s'), $ip, $location);
        $attendance->save();

        return $attendance;
    }

    /**
     * Update attendance record for check-out
     */
    public static function performCheckOut($userId, $date = null, $ip = null, $location = null): ?self
    {
        $date = $date ?? now()->toDateString();

        $attendance = static::where('user_id', $userId)
            ->whereDate('date', $date)
            ->whereNotNull('check_in')
            ->first();

        if ($attendance) {
            $attendance->checkOut(now()->format('H:i:s'), $ip, $location);
            $attendance->save();
        }

        return $attendance;
    }

    /**
     * Get today's attendance for a user
     */
    public static function getTodayAttendance($userId): ?self
    {
        return static::where('user_id', $userId)
            ->whereDate('date', now()->toDateString())
            ->first();
    }

    /**
     * Check if user can check in today
     */
    public static function canCheckIn($userId): bool
    {
        $todayAttendance = static::getTodayAttendance($userId);

        // Can check in if no attendance record or no check-in time recorded
        return ! $todayAttendance || is_null($todayAttendance->check_in);
    }

    /**
     * Check if user can check out today
     */
    public static function canCheckOut($userId): bool
    {
        $todayAttendance = static::getTodayAttendance($userId);

        // Can check out if checked in but not checked out
        return $todayAttendance && ! is_null($todayAttendance->check_in) && is_null($todayAttendance->check_out);
    }

    /**
     * Check if employee is late (alias for backward compatibility)
     */
    public function checkIfLate(): void
    {
        $lateData = $this->detectLateArrival();
        $this->is_late = $lateData['is_late'];
        $this->late_minutes = $lateData['late_minutes'];
    }

    /**
     * Check if attendance has checked in
     */
    public function hasCheckedIn(): bool
    {
        return ! is_null($this->check_in);
    }

    /**
     * Check if attendance has checked out
     */
    public function hasCheckedOut(): bool
    {
        return ! is_null($this->check_out);
    }

    /**
     * Check if attendance is ongoing (checked in but not out)
     */
    public function isOngoing(): bool
    {
        return $this->hasCheckedIn() && ! $this->hasCheckedOut();
    }

    /**
     * Check if status is present
     */
    public function isPresent(): bool
    {
        return $this->status === 'present';
    }

    /**
     * Get formatted check-in time (H:i:s)
     */
    public function getFormattedCheckInTime(): string
    {
        if (! $this->check_in) {
            return '';
        }

        return \Carbon\Carbon::parse($this->check_in)->format('H:i:s');
    }

    /**
     * Get formatted check-out time (H:i:s)
     */
    public function getFormattedCheckOutTime(): string
    {
        if (! $this->check_out) {
            return '';
        }

        return \Carbon\Carbon::parse($this->check_out)->format('H:i:s');
    }

    /**
     * Get overtime minutes (alias for backward compatibility)
     */
    public function getOvertimeMinutesAttribute(): int
    {
        return $this->overtime_minutes ?? 0;
    }
}
