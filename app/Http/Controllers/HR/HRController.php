<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Services\HR\HRService;
use App\Services\HR\InternationalizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class HRController extends Controller
{
    protected HRService $hrService;

    protected InternationalizationService $internationalizationService;

    public function __construct(HRService $hrService, InternationalizationService $internationalizationService)
    {
        $this->hrService = $hrService;
        $this->internationalizationService = $internationalizationService;
    }

    /**
     * Display HR dashboard
     * حل جذري: أي استثناء (صلاحيات، قاعدة بيانات، خدمة) يُعالج ولا يُرجع 500.
     * ملاحظة: مسار الخطأ مع X-Inertia يستخدم toResponse() فيُرجع JsonResponse وليس InertiaResponse.
     */
    public function index(Request $request): InertiaResponse|\Illuminate\Http\RedirectResponse|JsonResponse
    {
        try {
            $this->authorize('hr.dashboard.view');
        } catch (\Throwable $e) {
            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                throw $e;
            }
            \Illuminate\Support\Facades\Log::warning('HR index authorize failed', ['error' => $e->getMessage()]);

            return redirect()->route('dashboard')->with('error', 'لا يمكن تحميل لوحة الموارد البشرية.');
        }

        try {
            $period = in_array($request->get('period'), ['today', 'week', 'month', 'quarter', 'year'], true)
                ? $request->get('period')
                : null;
            $departmentId = $request->filled('department_id') ? (int) $request->get('department_id') : null;
            $dashboardData = $this->hrService->getDashboardData($period, $departmentId);
            $localizationData = $this->hrService->getLocalizedHRData('dashboard');

            return Inertia::render('HR/Dashboard', array_merge($dashboardData, $localizationData, [
                'filters' => [
                    'period' => $period,
                    'department_id' => $departmentId,
                ],
            ]));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('HR index failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ أثناء تحميل لوحة الموارد البشرية. يرجى المحاولة لاحقاً.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل لوحة الموارد البشرية.');
        }
    }

    /**
     * Get dashboard data via API
     */
    public function getDashboardData(Request $request): JsonResponse
    {
        $this->authorize('hr.dashboard.view');
        $request->validateForm([
            'period' => 'nullable|string|in:today,week,month,quarter,year',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $period = $request->get('period');
        $departmentId = $request->get('department_id');

        $data = $this->hrService->getDashboardData($period, $departmentId);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get user-specific HR data
     */
    public function getUserData(Request $request, int $userId): JsonResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.employees.view') || $user->isSuperAdmin();

        if (! $canViewAll && $userId !== $user->id) {
            return response()->json([
                'success' => false,
                'error' => 'Unauthorized access to user data',
            ], 403);
        }

        try {
            $data = $this->hrService->getUserHRData($userId);

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 403);
        }
    }

    /**
     * Get HR statistics
     */
    public function getStatistics(Request $request): JsonResponse
    {
        $this->authorize('hr.dashboard.view');
        $request->validateForm([
            'period' => 'nullable|string|in:today,week,month,quarter,year',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $period = $request->get('period', 'month');
        $departmentId = $request->get('department_id');

        $data = $this->hrService->getDashboardData($period, $departmentId);

        return response()->json([
            'success' => true,
            'statistics' => [
                'employees' => $data['employee_stats'],
                'attendance' => $data['attendance_stats'],
                'leaves' => $data['leave_stats'],
                'permissions' => $data['permission_stats'],
            ],
        ]);
    }

    /**
     * Get recent activities
     */
    public function getRecentActivities(Request $request): JsonResponse
    {
        $this->authorize('hr.dashboard.view');
        $departmentId = $request->get('department_id');

        $data = $this->hrService->getDashboardData(null, $departmentId);

        return response()->json([
            'success' => true,
            'activities' => $data['recent_activities'],
        ]);
    }

    /**
     * Get top performers
     */
    public function getTopPerformers(Request $request): JsonResponse
    {
        $this->authorize('hr.dashboard.view');
        $period = $request->get('period', 'month');
        $departmentId = $request->get('department_id');

        $data = $this->hrService->getDashboardData($period, $departmentId);

        return response()->json([
            'success' => true,
            'top_performers' => $data['top_performers'],
        ]);
    }

    /**
     * Export HR report
     */
    public function exportReport(Request $request): JsonResponse
    {
        $this->authorize('hr.reports.view');
        $request->validateForm([
            'type' => 'required|string|in:attendance,leaves,permissions,performance',
            'period' => 'nullable|string|in:week,month,quarter,year',
            'department_id' => 'nullable|integer|exists:departments,id',
            'format' => 'nullable|string|in:csv,excel,pdf',
        ]);

        // Log the export request
        $this->hrService->logActivity('export_report', 'report', 0, [
            'type' => $request->type,
            'period' => $request->period,
            'department_id' => $request->department_id,
            'format' => $request->format,
        ]);

        // This would typically generate and return a file
        // For now, return success response
        return response()->json([
            'success' => true,
            'message' => 'Report export initiated',
            'download_url' => '/hr/reports/download/'.uniqid(),
        ]);
    }

    /**
     * Get HR system health check
     */
    public function healthCheck(): JsonResponse
    {
        $this->authorize('hr.dashboard.view');
        $checks = [
            'database' => $this->checkDatabaseConnection(),
            'file_storage' => $this->checkFileStorage(),
            'services' => $this->checkServices(),
        ];

        $allHealthy = collect($checks)->every(fn ($check) => $check['status'] === 'healthy');

        return response()->json([
            'success' => true,
            'overall_status' => $allHealthy ? 'healthy' : 'warning',
            'checks' => $checks,
            'timestamp' => now(),
        ]);
    }

    /**
     * Check database connection
     */
    protected function checkDatabaseConnection(): array
    {
        try {
            \DB::connection()->getPdo();

            return ['status' => 'healthy', 'message' => 'Database connection successful'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Database connection failed: '.$e->getMessage()];
        }
    }

    /**
     * Check file storage
     */
    protected function checkFileStorage(): array
    {
        try {
            $testFile = 'hr/health-check-'.time().'.txt';
            \Storage::disk('public')->put($testFile, 'Health check test');

            if (\Storage::disk('public')->exists($testFile)) {
                \Storage::disk('public')->delete($testFile);

                return ['status' => 'healthy', 'message' => 'File storage working'];
            }

            return ['status' => 'error', 'message' => 'File storage test failed'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'File storage error: '.$e->getMessage()];
        }
    }

    /**
     * Check services
     */
    protected function checkServices(): array
    {
        try {
            // Test HR service
            $this->hrService->getDashboardData();

            // Test internationalization service
            $this->internationalizationService->getCurrentLanguage();

            return ['status' => 'healthy', 'message' => 'All services operational'];
        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => 'Service error: '.$e->getMessage()];
        }
    }
}
