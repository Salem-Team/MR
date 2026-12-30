<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'date',
        'check_in_at',
        'check_out_at',
        'check_in_lat',
        'check_in_lng',
        'check_in_accuracy',
        'check_out_lat',
        'check_out_lng',
        'check_out_accuracy',
        'work_from',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'check_in_lat' => 'decimal:8',
        'check_in_lng' => 'decimal:8',
        'check_out_lat' => 'decimal:8',
        'check_out_lng' => 'decimal:8',
        'check_in_accuracy' => 'integer',
        'check_out_accuracy' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * جلسة مغلقة في موقع مشروع = ساعات على المشروع، ومنها يتوزع الراتب على مراكز التكلفة.
     * معتمدة تلقائياً لو الدخول والخروج من نفس الموقع أو أكملتها الموارد البشرية، وإلا تنتظر المدير.
     */
    public function bookProjectHours(bool $confirmedByHr = false): void
    {
        $minutes = $this->duration_minutes;
        if ($minutes < 1 || $this->check_in_lat === null || $this->check_in_lng === null) {
            return;
        }
        $user = User::withoutGlobalScopes()->findOrFail($this->user_id);
        $site = WorkSite::forPunch($user, (float) $this->check_in_lat, (float) $this->check_in_lng, (float) $this->check_in_accuracy, $this->date->toDateString());
        if (! $site?->project_id) {
            return;
        }
        $leftFromSite = $this->check_out_lat !== null && $this->check_out_lng !== null
            && $site->covers((float) $this->check_out_lat, (float) $this->check_out_lng, (float) $this->check_out_accuracy);
        $approved = ($confirmedByHr || $leftFromSite) && ! Timesheet::payrollClosed($this->user_id, $this->date);

        Timesheet::create([
            'tenant_id' => $user->tenant_id, 'user_id' => $this->user_id, 'project_id' => $site->project_id, 'attendance_log_id' => $this->id,
            'date' => $this->date, 'start_time' => $this->check_in_at->format('H:i'), 'end_time' => $this->check_out_at->format('H:i'),
            'hours' => round($minutes / 60, 2),
            'description' => "من الحضور والانصراف في موقع «{$site->name}»".($confirmedByHr || $leftFromSite ? '' : '، والانصراف من خارج الموقع'),
            'status' => $approved ? 'approved' : 'pending', 'approved_at' => $approved ? now() : null,
        ]);
    }

    /** الموظف نسي الانصراف وكتبته الموارد البشرية: تُغلق جلسته المفتوحة بنفس الوقت وتُحتسب ساعاتها. */
    public static function closeFromAttendance(Attendance $attendance): void
    {
        $log = static::query()->where('user_id', $attendance->user_id)->whereDate('date', $attendance->date)
            ->whereNull('check_out_at')->orderByDesc('check_in_at')->first();
        $out = $attendance->check_out ? $attendance->date->copy()->setTimeFromTimeString(\Carbon\Carbon::parse($attendance->check_out)->format('H:i:s')) : null;
        if ($log && $out?->gt($log->check_in_at)) {
            $log->update(['check_out_at' => $out]);
            $log->bookProjectHours(confirmedByHr: true);
        }
    }

    /** Duration of this session in minutes (0 if not checked out yet) */
    public function getDurationMinutesAttribute(): int
    {
        if (! $this->check_out_at) {
            return 0;
        }

        return (int) $this->check_in_at->diffInMinutes($this->check_out_at);
    }
}
