<?php

namespace App\Services\HR;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class HRService
{
    protected FileUploadService $fileUploadService;

    protected InternationalizationService $internationalizationService;

    public function __construct(
        FileUploadService $fileUploadService,
        InternationalizationService $internationalizationService
    ) {
        $this->fileUploadService = $fileUploadService;
        $this->internationalizationService = $internationalizationService;
    }

    /**
     * Get comprehensive HR dashboard data (cached 60–120s for performance).
     */
    public function getDashboardData(?string $period = null, ?int $departmentId = null): array
    {
        $user = Auth::user();
        $ttl = (int) config('cache.ttl.dashboard', config('performance.dashboard_cache_ttl', 90));
        $cacheKey = 'hr_dashboard_'.($user?->id ?? 0).'_'.($period ?? 'all').'_'.($departmentId ?? 0);

        if ($user !== null && $ttl > 0) {
            try {
                return Cache::remember($cacheKey, $ttl, fn () => $this->computeDashboardData($period, $departmentId));
            } catch (\Throwable $e) {
                Log::warning('HR dashboard cache unavailable, computing without cache', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->computeDashboardData($period, $departmentId);
    }

    /**
     * Compute HR dashboard data (used inside cache or when cache disabled).
     */
    protected function computeDashboardData(?string $period = null, ?int $departmentId = null): array
    {
        $user = Auth::user();
        $isAdmin = $user->isSuperAdmin() || $user->hasPermission('hr.dashboard.view');

        // Base queries with optional filters
        $employeeQuery = \App\Models\User::whereNotNull('employee_code');
        $attendanceQuery = \App\Models\Attendance::query();
        $leaveQuery = \App\Models\Leave::query();
        $permissionQuery = \App\Models\PermissionRequest::query();

        // Apply department filter if specified
        if ($departmentId) {
            $employeeQuery->where('department_id', $departmentId);
            $attendanceQuery->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
            $leaveQuery->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
            $permissionQuery->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        // Apply period filter if specified
        if ($period) {
            $startDate = $this->getPeriodStartDate($period);
            if ($startDate) {
                $attendanceQuery->where('date', '>=', $startDate);
                $leaveQuery->where('created_at', '>=', $startDate);
                $permissionQuery->where('created_at', '>=', $startDate);
            }
        }

        // Employee statistics
        $employeeStats = [
            'total' => $employeeQuery->count(),
            'active' => (clone $employeeQuery)->where('status', 'active')->count(),
            'inactive' => (clone $employeeQuery)->where('status', 'inactive')->count(),
            // مقيّد بالشهر الحالي فعلياً (وليس نفس رقم الشهر من أي سنة)
            'new_this_month' => (clone $employeeQuery)->where('created_at', '>=', now()->startOfMonth())->count(),
        ];

        // Attendance statistics — تحترم فلتر القسم وتُحسب كاستعلامات عدّ بدون تحميل السجلات
        $todayAttendanceBase = \App\Models\Attendance::whereDate('date', today());
        if ($departmentId) {
            $todayAttendanceBase->whereHas('user', fn ($q) => $q->where('department_id', $departmentId));
        }
        $todayPresent = (clone $todayAttendanceBase)->whereNotNull('check_in')->count();
        $attendanceStats = [
            'today_present' => $todayPresent,
            'today_absent' => max(0, $employeeStats['active'] - $todayPresent),
            'today_late' => (clone $todayAttendanceBase)->where('is_late', true)->count(),
            'today_early_leave' => (clone $todayAttendanceBase)->where('is_early_leave', true)->count(),
            'attendance_rate' => $this->calculateAttendanceRate($period, $departmentId),
        ];

        // Leave statistics
        $leaveStats = [
            'pending' => (clone $leaveQuery)->where('status', 'pending')->count(),
            'approved_this_month' => (clone $leaveQuery)->where('status', 'approved')
                ->where('created_at', '>=', now()->startOfMonth())->count(),
            // بدون فترة محددة: أيام السنة الحالية حتى لا يتراكم رقم غير معبّر عبر السنوات
            'total_days_taken' => (clone $leaveQuery)->where('status', 'approved')
                ->when(! $period, fn ($q) => $q->where('created_at', '>=', now()->startOfYear()))
                ->sum('total_days'),
        ];

        // Permission request statistics
        $permissionStats = [
            'pending' => (clone $permissionQuery)->where('status', 'pending')->count(),
            'approved_today' => (clone $permissionQuery)->where('status', 'approved')
                ->whereDate('created_at', today())->count(),
        ];

        // Recent activities (admin only)
        $recentActivities = [];
        if ($isAdmin) {
            $recentActivities = $this->getRecentActivities($departmentId);
        }

        // Top performers
        $topPerformers = $this->getTopPerformers($period, $departmentId);

        return [
            'employee_stats' => $employeeStats,
            'attendance_stats' => $attendanceStats,
            'leave_stats' => $leaveStats,
            'permission_stats' => $permissionStats,
            'recent_activities' => $recentActivities,
            'top_performers' => $topPerformers,
            'departments' => $this->safeDepartmentList(),
            'current_user' => [
                'id' => $user?->id,
                'name' => $user?->name ?? 'Unknown',
                'role' => $user?->role,
                'is_admin' => $isAdmin,
            ],
            // صلاحيات روابط الوصول السريع داخل لوحة HR
            'quick_links_can' => [
                'employees' => (bool) $user?->hasPermission('hr.employees.view'),
                'attendance' => (bool) $user?->hasPermission('hr.attendance.view'),
                'leaves' => (bool) $user?->hasPermission('hr.leaves.view'),
                'permission_requests' => (bool) $user?->hasPermission('hr.permission_requests.view'),
                'departments' => (bool) $user?->hasPermission('hr.departments.view'),
                'shifts' => (bool) $user?->hasPermission('hr.shifts.view'),
                'designations' => (bool) $user?->hasPermission('hr.designations.view'),
            ],
        ];
    }

    /**
     * Calculate attendance rate for given period
     */
    protected function calculateAttendanceRate(?string $period = null, ?int $departmentId = null): float
    {
        $startDate = $this->getPeriodStartDate($period) ?? now()->startOfMonth();
        $endDate = now();

        $query = \App\Models\Attendance::whereBetween('date', [$startDate, $endDate]);

        if ($departmentId) {
            $query->whereHas('user', function ($q) use ($departmentId) {
                $q->where('department_id', $departmentId);
            });
        }

        $totalAttendance = $query->count();
        $presentAttendance = (clone $query)->whereNotNull('check_in')->count();

        return $totalAttendance > 0 ? round(($presentAttendance / $totalAttendance) * 100, 2) : 0;
    }

    /**
     * Get recent HR activities
     */
    protected function getRecentActivities(?int $departmentId = null): array
    {
        $activities = [];

        // Recent leaves
        $recentLeaves = \App\Models\Leave::with('user')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->whereHas('user', function ($q2) use ($departmentId) {
                    $q2->where('department_id', $departmentId);
                });
            })
            ->latest()
            ->limit(5)
            ->get();

        foreach ($recentLeaves as $leave) {
            $who = $leave->user?->name ?? 'مستخدم';
            $days = (int) $leave->total_days;
            $daysLabel = $days === 1 ? 'يوم واحد' : ($days === 2 ? 'يومين' : $days.' أيام');
            $activities[] = [
                'type' => 'leave',
                'message' => "طلب {$who} إجازة لمدة {$daysLabel}",
                'status' => $leave->status,
                'created_at' => $leave->created_at,
            ];
        }

        // Recent permission requests
        $recentPermissions = \App\Models\PermissionRequest::with('user')
            ->when($departmentId, function ($q) use ($departmentId) {
                $q->whereHas('user', function ($q2) use ($departmentId) {
                    $q2->where('department_id', $departmentId);
                });
            })
            ->latest()
            ->limit(5)
            ->get();

        foreach ($recentPermissions as $permission) {
            $who = $permission->user?->name ?? 'مستخدم';
            $activities[] = [
                'type' => 'permission',
                'message' => "قدّم {$who} طلب {$permission->type_label}",
                'status' => $permission->status,
                'created_at' => $permission->created_at,
            ];
        }

        // Sort by created_at and limit
        usort($activities, function ($a, $b) {
            return $b['created_at'] <=> $a['created_at'];
        });

        return array_slice($activities, 0, 10);
    }

    /**
     * Get top performers
     */
    protected function getTopPerformers(?string $period = null, ?int $departmentId = null): array
    {
        try {
            $startDate = $this->getPeriodStartDate($period) ?? now()->startOfMonth();
            $year = (int) $startDate->year;
            $month = (int) $startDate->month;

            $query = \App\Models\EmployeePerformance::query()
                ->with(['user.department'])
                ->where('year', $year)
                ->where('month', $month)
                ->when($departmentId, function ($q) use ($departmentId) {
                    $q->whereHas('user', function ($q2) use ($departmentId) {
                        $q2->where('department_id', $departmentId);
                    });
                })
                ->orderByDesc('performance_score')
                ->limit(5);

            return $query->get()->map(function ($performance) {
                $user = $performance->user;
                if ($user === null) {
                    return null;
                }

                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'employee_code' => $user->employee_code,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'department' => $user->department?->name ?? 'بدون قسم',
                    'score' => (float) $performance->performance_score,
                    'grade' => $performance->getPerformanceGrade(),
                    'attendance_score' => (float) $performance->attendance_percentage,
                    'appreciation_score' => (float) $performance->total_appreciations,
                ];
            })->filter()->values()->all();
        } catch (\Throwable $e) {
            Log::warning('HR getTopPerformers failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Department>
     */
    protected function safeDepartmentList(): \Illuminate\Support\Collection
    {
        try {
            return \App\Models\Department::query()->select('id', 'name')->get();
        } catch (\Throwable $e) {
            Log::warning('HR departments load failed', ['error' => $e->getMessage()]);

            return collect();
        }
    }

    /**
     * Get period start date
     */
    protected function getPeriodStartDate(?string $period): ?\Carbon\Carbon
    {
        switch ($period) {
            case 'today':
                return now()->startOfDay();
            case 'week':
                return now()->startOfWeek();
            case 'month':
                return now()->startOfMonth();
            case 'quarter':
                return now()->startOfQuarter();
            case 'year':
                return now()->startOfYear();
            default:
                return null;
        }
    }

    /**
     * Get user-specific HR data
     */
    public function getUserHRData(int $userId): array
    {
        $user = \App\Models\User::with(['department', 'designation'])->findOrFail($userId);

        // Check if current user can access this data
        $currentUser = Auth::user();
        if (! $currentUser->isSuperAdmin() && ! $currentUser->hasPermission('hr.employees.view') && $currentUser->id !== $userId) {
            throw new \Exception('Access denied');
        }

        // Get user's attendance summary
        $attendanceSummary = $this->getUserAttendanceSummary($userId);

        // Get user's leave balance
        $leaveBalance = \App\Models\LeaveBalance::where('user_id', $userId)
            ->where('year', now()->year)
            ->with('leaveType')
            ->get();

        // Get recent activities
        $recentLeaves = \App\Models\Leave::where('user_id', $userId)
            ->latest()
            ->limit(5)
            ->get();

        $recentPermissions = \App\Models\PermissionRequest::where('user_id', $userId)
            ->latest()
            ->limit(5)
            ->get();

        // Get performance data
        $performance = \App\Models\EmployeePerformance::where('user_id', $userId)
            ->where('month', now()->format('Y-m'))
            ->first();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'employee_code' => $user->employee_code,
                'department' => $user->department->name ?? 'N/A',
                'designation' => $user->designation->title ?? 'N/A',
                'joining_date' => $user->joining_date,
                'status' => $user->status,
            ],
            'attendance_summary' => $attendanceSummary,
            'leave_balance' => $leaveBalance,
            'recent_leaves' => $recentLeaves,
            'recent_permissions' => $recentPermissions,
            'performance' => $performance,
        ];
    }

    /**
     * Get user attendance summary
     */
    protected function getUserAttendanceSummary(int $userId): array
    {
        $currentMonth = now()->format('Y-m');

        $attendances = \App\Models\Attendance::where('user_id', $userId)
            ->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$currentMonth])
            ->get();

        return [
            'total_days' => $attendances->count(),
            'present_days' => $attendances->whereNotNull('check_in')->count(),
            'absent_days' => $attendances->whereNull('check_in')->count(),
            'late_days' => $attendances->where('is_late', true)->count(),
            'early_leave_days' => $attendances->where('is_early_leave', true)->count(),
            'total_hours' => $attendances->sum('total_hours'),
            'overtime_hours' => $attendances->sum('overtime_minutes') / 60,
        ];
    }

    /**
     * Process file upload with context validation
     */
    public function uploadFile($file, string $context, ?string $customName = null, ?int $userId = null): array
    {
        // Validate user permissions for file upload
        $currentUser = Auth::user();

        if ($userId && $userId !== $currentUser->id) {
            if (! $currentUser->isSuperAdmin() && ! $currentUser->hasPermission('hr.files.upload')) {
                throw new \Exception('Cannot upload files for other users');
            }
        }

        return $this->fileUploadService->uploadFile($file, $context, $customName);
    }

    /**
     * Get localized HR data
     */
    public function getLocalizedHRData(string $type, $model = null): array
    {
        $translations = $this->internationalizationService->getHRTranslations();
        $currentLanguage = $this->internationalizationService->getCurrentLanguage();

        $data = [
            'translations' => $translations,
            'current_language' => $currentLanguage,
            'is_rtl' => $this->internationalizationService->isRTL(),
            'direction' => $this->internationalizationService->getDirection(),
        ];

        // Add model-specific localized fields if model is provided
        if ($model) {
            $localizedFields = $this->getModelLocalizedFields($model, $type);
            $data['localized_fields'] = $localizedFields;
        }

        return $data;
    }

    /**
     * Get model localized fields
     */
    protected function getModelLocalizedFields($model, string $type): array
    {
        $fields = [];

        switch ($type) {
            case 'department':
                $fields['name'] = $this->internationalizationService->getLocalizedField($model, 'name');
                $fields['description'] = $this->internationalizationService->getLocalizedField($model, 'description');
                break;

            case 'designation':
                $fields['title'] = $this->internationalizationService->getLocalizedField($model, 'title');
                $fields['description'] = $this->internationalizationService->getLocalizedField($model, 'description');
                break;

            case 'leave_type':
                $fields['name'] = $this->internationalizationService->getLocalizedField($model, 'name');
                $fields['description'] = $this->internationalizationService->getLocalizedField($model, 'description');
                break;
        }

        return $fields;
    }

    /**
     * Log HR activity
     */
    public function logActivity(string $action, string $model, int $modelId, ?array $data = null): void
    {
        $user = Auth::user();

        Log::info('HR Activity', [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'action' => $action,
            'model' => $model,
            'model_id' => $modelId,
            'data' => $data,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now(),
        ]);
    }
}
