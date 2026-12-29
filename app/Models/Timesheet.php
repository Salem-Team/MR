<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Timesheet extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'project_id',
        'task_id',
        'attendance_log_id',
        'date',
        'due_date',
        'start_time',
        'end_time',
        'hours',
        'description',
        'progress_percentage',
        'status',
        'is_delayed',
        'delay_notes',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
        'hours' => 'decimal:2',
        'approved_at' => 'datetime',
        'is_delayed' => 'boolean',
    ];

    protected static function booted(): void
    {
        // الساعات تُحسب من البداية والنهاية لو لم تُكتب؛ النهاية قبل البداية = وردية ليلية
        static::saving(function (self $t) {
            if ((float) $t->hours > 0) {
                return;
            }
            $minutes = $t->start_time && $t->end_time
                ? ($t->end_time->secondsSinceMidnight() - $t->start_time->secondsSinceMidnight()) / 60
                : 0;
            $t->hours = round(($minutes < 0 ? $minutes + 1440 : $minutes) / 60, 2);
        });
    }

    /** راتب الشهر مصروف: قيده وُزِّع على المشاريع بالساعات المعتمدة وقتها فلا تتغير بعده. */
    public static function payrollClosed(int $userId, mixed $date): bool
    {
        $date = Carbon::parse($date);

        return Salary::query()->where('user_id', $userId)->where('status', 'paid')
            ->where('year', $date->year)->where('month', $date->month)->exists();
    }

    /** المدير، أو صاحب صلاحية الاعتماد، أو المدير المباشر؛ ولا يعتمد أحد ساعاته بنفسه إلا المدير العام. */
    public function canBeApprovedBy(User $actor): bool
    {
        return $actor->isSuperAdminOrAdmin()
            || ((int) $this->user_id !== (int) $actor->id
                && ($actor->hasPermission('work.timesheets.approve') || (int) $this->user?->manager_id === (int) $actor->id));
    }

    /** ما يراه المستخدم: الكل لمن يعتمد، وإلا ساعاته وساعات مرؤوسيه المباشرين. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isSuperAdminOrAdmin() || $user->hasPermission('work.timesheets.approve')) {
            return;
        }
        $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereHas('user', fn ($u) => $u->where('manager_id', $user->id)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }
}
