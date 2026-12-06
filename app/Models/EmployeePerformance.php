<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePerformance extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'employee_performance';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'year',
        'month',
        'performance_score',
        'total_appreciations',
        'attendance_percentage',
        'late_count',
        'leave_days',
        'manager_feedback',
        'reviewed_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'performance_score' => 'decimal:2',
        'total_appreciations' => 'integer',
        'attendance_percentage' => 'integer',
        'late_count' => 'integer',
        'leave_days' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeForPeriod($query, $year, $month)
    {
        return $query->where('year', $year)->where('month', $month);
    }

    /**
     * Calculate and update performance metrics for a user and period
     */
    public static function calculateMetrics($userId, $year, $month): self
    {
        $startDate = Carbon::create($year, $month, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();

        // Calculate attendance metrics
        $attendanceData = static::calculateAttendanceMetrics($userId, $startDate, $endDate);

        // Calculate appreciation metrics
        $appreciationData = static::calculateAppreciationMetrics($userId, $year, $month);

        // Calculate leave metrics
        $leaveData = static::calculateLeaveMetrics($userId, $year, $month);

        // Calculate overall performance score
        $performanceScore = static::calculatePerformanceScore($attendanceData, $appreciationData, $leaveData);

        return static::updateOrCreate(
            ['user_id' => $userId, 'year' => $year, 'month' => $month],
            [
                'performance_score' => $performanceScore,
                'total_appreciations' => $appreciationData['total_appreciations'],
                'attendance_percentage' => $attendanceData['attendance_percentage'],
                'late_count' => $attendanceData['late_count'],
                'leave_days' => $leaveData['leave_days'],
            ]
        );
    }

    /**
     * Calculate attendance metrics for a period
     */
    protected static function calculateAttendanceMetrics($userId, $startDate, $endDate): array
    {
        $totalWorkingDays = $startDate->diffInWeekdays($endDate) + 1;

        $attendances = Attendance::where('user_id', $userId)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $presentDays = $attendances->where('status', 'present')->count();
        $lateDays = $attendances->where('is_late', true)->count();

        $attendancePercentage = $totalWorkingDays > 0 ?
            round(($presentDays / $totalWorkingDays) * 100) : 0;

        return [
            'total_working_days' => $totalWorkingDays,
            'present_days' => $presentDays,
            'attendance_percentage' => $attendancePercentage,
            'late_count' => $lateDays,
        ];
    }

    /**
     * Calculate appreciation metrics for a period
     */
    protected static function calculateAppreciationMetrics($userId, $year, $month): array
    {
        $appreciations = Appreciation::where('user_id', $userId)
            ->whereYear('award_date', $year)
            ->whereMonth('award_date', $month)
            ->get();

        return [
            'total_appreciations' => $appreciations->count(),
            'total_value' => $appreciations->sum('value'),
            'public_appreciations' => $appreciations->where('is_public', true)->count(),
        ];
    }

    /**
     * Calculate leave metrics for a period
     */
    protected static function calculateLeaveMetrics($userId, $year, $month): array
    {
        $leaves = Leave::where('user_id', $userId)
            ->where('status', 'approved')
            ->where(function ($query) use ($year, $month) {
                $query->whereYear('start_date', $year)
                    ->whereMonth('start_date', $month)
                    ->orWhere(function ($q) use ($year, $month) {
                        $q->whereYear('end_date', $year)
                            ->whereMonth('end_date', $month);
                    });
            })
            ->get();

        $totalLeaveDays = $leaves->sum('total_days');

        return [
            'leave_days' => $totalLeaveDays,
            'leave_requests' => $leaves->count(),
        ];
    }

    /**
     * Calculate overall performance score based on metrics
     */
    protected static function calculatePerformanceScore($attendanceData, $appreciationData, $leaveData): float
    {
        $score = 0;

        // Attendance score (40% weight)
        $attendanceScore = ($attendanceData['attendance_percentage'] / 100) * 40;

        // Late penalty (reduce score for excessive lateness)
        $latePenalty = min($attendanceData['late_count'] * 2, 10); // Max 10 points penalty
        $attendanceScore = max(0, $attendanceScore - $latePenalty);

        // Appreciation bonus (30% weight)
        $appreciationScore = min($appreciationData['total_appreciations'] * 10, 30); // Max 30 points

        // Leave balance (30% weight) - fewer leaves = higher score
        $leaveScore = max(0, 30 - ($leaveData['leave_days'] * 2)); // 2 points deduction per leave day

        $score = $attendanceScore + $appreciationScore + $leaveScore;

        return round(min(100, $score), 2); // Cap at 100
    }

    /**
     * Get performance trend for a user
     */
    public static function getPerformanceTrend($userId, $months = 6): array
    {
        $performances = static::where('user_id', $userId)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit($months)
            ->get();

        return $performances->map(function ($performance) {
            return [
                'period' => $performance->year.'-'.str_pad($performance->month, 2, '0', STR_PAD_LEFT),
                'month_name' => date('F Y', mktime(0, 0, 0, $performance->month, 1, $performance->year)),
                'performance_score' => $performance->performance_score,
                'attendance_percentage' => $performance->attendance_percentage,
                'total_appreciations' => $performance->total_appreciations,
                'late_count' => $performance->late_count,
                'leave_days' => $performance->leave_days,
            ];
        })->reverse()->values()->toArray();
    }

    /**
     * Get performance summary for a user
     */
    public function getPerformanceSummary(): array
    {
        return [
            'user_id' => $this->user_id,
            'period' => $this->year.'-'.str_pad($this->month, 2, '0', STR_PAD_LEFT),
            'month_name' => date('F Y', mktime(0, 0, 0, $this->month, 1, $this->year)),
            'performance_score' => $this->performance_score,
            'grade' => $this->getPerformanceGrade(),
            'attendance_percentage' => $this->attendance_percentage,
            'total_appreciations' => $this->total_appreciations,
            'late_count' => $this->late_count,
            'leave_days' => $this->leave_days,
            'manager_feedback' => $this->manager_feedback,
        ];
    }

    /**
     * Get performance grade based on score
     */
    public function getPerformanceGrade(): string
    {
        if ($this->performance_score >= 90) {
            return 'Excellent';
        }
        if ($this->performance_score >= 80) {
            return 'Very Good';
        }
        if ($this->performance_score >= 70) {
            return 'Good';
        }
        if ($this->performance_score >= 60) {
            return 'Satisfactory';
        }

        return 'Needs Improvement';
    }

    /**
     * Get department performance summary
     */
    public static function getDepartmentSummary($departmentId, $year, $month): array
    {
        $performances = static::whereHas('user', function ($query) use ($departmentId) {
            $query->where('department_id', $departmentId);
        })
            ->forPeriod($year, $month)
            ->with('user:id,name,employee_code')
            ->get();

        if ($performances->isEmpty()) {
            return [
                'department_id' => $departmentId,
                'period' => $year.'-'.str_pad($month, 2, '0', STR_PAD_LEFT),
                'total_employees' => 0,
                'average_score' => 0,
                'average_attendance' => 0,
                'total_appreciations' => 0,
                'total_late_count' => 0,
            ];
        }

        return [
            'department_id' => $departmentId,
            'period' => $year.'-'.str_pad($month, 2, '0', STR_PAD_LEFT),
            'total_employees' => $performances->count(),
            'average_score' => round($performances->avg('performance_score'), 2),
            'average_attendance' => round($performances->avg('attendance_percentage'), 1),
            'total_appreciations' => $performances->sum('total_appreciations'),
            'total_late_count' => $performances->sum('late_count'),
            'top_performer' => $performances->sortByDesc('performance_score')->first()?->user->name,
        ];
    }
}
