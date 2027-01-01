<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceRequest;
use App\Models\User;
use App\Support\Exports\StructuredListExportResponder;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AttendanceController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    private function canSelfCheckInOut(): bool
    {
        $user = Auth::user();

        return (bool) ($user && method_exists($user, 'hasPermission') && $user->hasPermission('hr.attendance.checkin'));
    }

    private function authorizeCheckInOutAbility(): void
    {
        if ($this->canSelfCheckInOut()) {
            return;
        }

        $this->authorize('hr.attendance.create');
    }

    /**
     * إبطال كاش بيانات الحضور الحية للوحة التحكم فور تشيك إن/تشيك أوت —
     * وإلا يظل عداد «وقت عملك اليوم» وملخص المنظومة على القيم القديمة (صفر) حتى انتهاء TTL.
     */
    private function forgetDashboardLiveCaches(User $user): void
    {
        try {
            Cache::forget(\App\Support\CacheKeyRegistry::dashboardAsyncLive((int) $user->id));
            Cache::forget(\App\Support\CacheKeyRegistry::dashboardUpdatesPayload((int) $user->id));
            Cache::forget(\App\Support\CacheKeyRegistry::dashboard('attendance_summary_'.now()->format('Y-m-d')));
        } catch (\Throwable) {
            // إبطال الكاش لا يجب أن يُفشل تسجيل الحضور أبداً
        }
    }

    /**
     * Display attendance listing with filtering
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $query = Attendance::with(['user.department', 'user.designation'])
            ->orderBy('date', 'desc')
            ->orderBy('check_in', 'desc');

        // Filter by user if they don't have permission to view all attendance
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();
        // واجهة «حضوري فقط»: أي من ليس لديه عرض الجميع يرى سجلاته فقط — يُستخدم في الواجهة لإخفاء فلاتر الإدارة/عمود الموظف.
        $selfAttendanceOnly = ! $canViewAll;

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }

        // Apply filters
        if ($request->filled('user_id') && $canViewAll) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('department_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('department_id', $request->department_id);
            });
        }

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->date_to);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('is_late')) {
            $query->where('is_late', $request->boolean('is_late'));
        }

        $attendances = $query->paginate($this->perPage($request, 50));

        $users = $canViewAll
            ? Cache::remember('attendance_users_dropdown', 120, fn () => User::working()->get(['id', 'name', 'employee_code']))
            : [];

        $today = Carbon::today()->toDateString();
        $openLog = AttendanceLog::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->whereNull('check_out_at')
            ->orderByDesc('check_in_at')
            ->first();

        $todayLogs = AttendanceLog::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->orderBy('check_in_at')
            ->get(['id', 'check_in_at', 'check_out_at', 'check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng']);

        return Inertia::render('HR/Attendance/Index', [
            'attendances' => $attendances,
            'users' => $users,
            'filters' => $request->only(['user_id', 'department_id', 'date_from', 'date_to', 'status', 'is_late']),
            'canManageAll' => $canViewAll,
            'selfAttendanceOnly' => $selfAttendanceOnly,
            'todayWorkSite' => \App\Models\DailyWorkSite::where('user_id', $user->id)->whereDate('date', $today)->first()?->workSite?->name,
            'todayStatus' => [
                'can_check_in' => true,
                'can_check_out' => (bool) $openLog,
            ],
            'todayLogs' => $todayLogs->map(fn ($log) => [
                'id' => $log->id,
                'check_in_at' => $log->check_in_at?->toIso8601String(),
                'check_out_at' => $log->check_out_at?->toIso8601String(),
                'check_in_lat' => $log->check_in_lat ? (float) $log->check_in_lat : null,
                'check_in_lng' => $log->check_in_lng ? (float) $log->check_in_lng : null,
                'check_out_lat' => $log->check_out_lat ? (float) $log->check_out_lat : null,
                'check_out_lng' => $log->check_out_lng ? (float) $log->check_out_lng : null,
            ])->values()->all(),
        ]);
    }

    /**
     * Check-in endpoint for employees.
     * يدعم عدة مرات حضور في اليوم (لا يشترط وجود تشيك إن مفتوح). كل حضور يُسجّل في attendance_logs،
     * والإجمالي اليومي يُحسب من مجموع كل الجلسات ويُستخدم في الحسابات والمرتبات.
     */
    public function checkIn(Request $request)
    {
        $this->authorizeCheckInOutAbility();
        $request->validateForm([
            'work_from' => 'nullable|in:office,home,field',
            'notes' => 'nullable|string|max:500',
            'location' => 'required|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0|max:100000',
        ], [
            'location.required' => 'السماح بالموقع مطلوب لتسجيل الحضور.',
        ]);

        $user = Auth::user();
        $today = Carbon::today()->toDateString();
        $now = now(); // وقت السيرفر (منطقة التطبيق config('app.timezone')) لضمان دقة الوقت
        $lat = $request->filled('lat') ? (float) $request->lat : null;
        $lng = $request->filled('lng') ? (float) $request->lng : null;
        if ($lat === null && $lng === null && preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', trim((string) $request->location), $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
        }

        if ($lat === null || $lng === null) {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'لم يتم الحصول على إحداثيات الموقع. سمح بالموقع ثم أعد تسجيل الحضور حتى تظهر على الخريطة.']);
            }

            return response()->json(['error' => 'Location coordinates required for check-in to appear on map'], 422);
        }

        $this->assertInsideWorkSite($user, $lat, $lng, (float) $request->accuracy);

        DB::beginTransaction();
        try {
            $log = AttendanceLog::create([
                'user_id' => $user->id,
                'date' => $today,
                'check_in_at' => $now,
                'check_in_lat' => $lat,
                'check_in_lng' => $lng,
                'check_in_accuracy' => $request->filled('accuracy') ? (int) round((float) $request->accuracy) : null,
                'work_from' => $request->work_from ?? 'office',
                'notes' => $request->notes,
            ]);

            // صف attendances قد يكون مخفياً عن استعلام tenant scope (tenant_id فارغ/قديم) بينما UNIQUE(user_id,date) يمنع الإنشاء
            $attendance = $this->ensureTodayAttendanceRowForSelfService($user, $today);
            $attendance->status = 'absent';
            $attendance->save();

            $attendance->check_in_ip = $request->ip();
            $attendance->check_in_location = $request->location;
            $attendance->work_from = $request->work_from ?? $attendance->work_from ?? 'office';
            if ($request->filled('notes')) {
                $attendance->notes = $attendance->notes ? $attendance->notes.' | '.$request->notes : $request->notes;
            }
            $attendance->load('user');
            $attendance->recalculateFromLogs();
            $attendance->save();

            DB::commit();

            $this->forgetDashboardLiveCaches($user);

            if ($request->header('X-Inertia')) {
                return back()->with('success', 'تم تسجيل الحضور بنجاح.');
            }

            return response()->json([
                'message' => 'Checked in successfully',
                'attendance' => $attendance->load('user'),
                'log' => $log,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('checkIn failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'فشل في تسجيل الحضور. '.(config('app.debug') ? $e->getMessage() : '')]);
            }

            return response()->json(['error' => 'Check-in failed', 'message' => config('app.debug') ? $e->getMessage() : null], 500);
        }
    }

    /** الموظف المحدد له موقع عمل يسجّل من داخل نطاقه فقط؛ وبلا موقع يسجّل من أي مكان. */
    private function assertInsideWorkSite(User $user, ?float $lat, ?float $lng, float $accuracy): void
    {
        $ids = $user->allowedWorkSiteIds();
        $sites = $ids ? \App\Models\WorkSite::findMany($ids) : collect();
        if ($sites->isEmpty()) {
            return;
        }
        if ($lat === null || $lng === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['error' => 'لم يتم الحصول على إحداثيات موقعك. اسمح بالموقع ثم أعد المحاولة.']);
        }
        if (! $sites->contains(fn ($s) => $s->covers($lat, $lng, $accuracy))) {
            $site = $sites->sortBy(fn ($s) => $s->distanceTo($lat, $lng))->first();
            $away = number_format($site->distanceTo($lat, $lng));
            throw \Illuminate\Validation\ValidationException::withMessages(['error' => "أنت خارج نطاق موقع عملك «{$site->name}» (على بعد {$away} متر، والمسموح {$site->radius} متر)."]);
        }
    }

    /**
     * Check-out endpoint for employees. يُغلق آخر جلسة حضور مفتوحة ويُعيد حساب إجمالي الساعات تلقائياً.
     */
    public function checkOut(Request $request)
    {
        $this->authorizeCheckInOutAbility();
        $request->validateForm([
            'notes' => 'nullable|string|max:500',
            'location' => 'required|string|max:500',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0|max:100000',
        ], [
            'location.required' => 'السماح بالموقع مطلوب لتسجيل الانصراف.',
        ]);

        $user = Auth::user();
        $today = Carbon::today()->toDateString();
        $lat = $request->filled('lat') ? (float) $request->lat : null;
        $lng = $request->filled('lng') ? (float) $request->lng : null;
        if ($lat === null && $lng === null && preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', trim($request->location), $m)) {
            $lat = (float) $m[1];
            $lng = (float) $m[2];
        }

        $openLog = AttendanceLog::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->whereNull('check_out_at')
            ->orderByDesc('check_in_at')
            ->first();

        if (! $openLog) {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'لا يوجد جلسة حضور مفتوحة لهذا اليوم. سجّل الحضور أولاً.']);
            }

            return response()->json(['error' => 'No open check-in session for today'], 422);
        }

        $this->assertInsideWorkSite($user, $lat, $lng, (float) $request->accuracy);

        DB::beginTransaction();
        try {
            $openLog->update([
                'check_out_at' => now(), // وقت السيرفر لضمان دقة الانصراف
                'check_out_lat' => $lat,
                'check_out_lng' => $lng,
                'check_out_accuracy' => $request->filled('accuracy') ? (int) round((float) $request->accuracy) : null,
                'notes' => $request->filled('notes') ? ($openLog->notes ? $openLog->notes.' | '.$request->notes : $request->notes) : $openLog->notes,
            ]);
            $openLog->bookProjectHours();

            $attendance = $this->ensureTodayAttendanceRowForSelfService($user, $today);

            $attendance->check_out_ip = $request->ip();
            $attendance->check_out_location = $request->location;
            if ($request->filled('notes')) {
                $attendance->notes = $attendance->notes ? $attendance->notes.' | '.$request->notes : $request->notes;
            }
            $attendance->load('user');
            $attendance->recalculateFromLogs();
            $attendance->save();

            DB::commit();

            $this->forgetDashboardLiveCaches($user);

            $closedLog = $openLog->fresh();
            $sessionSeconds = 0;
            if ($closedLog->check_in_at && $closedLog->check_out_at) {
                $sessionSeconds = max(0, $closedLog->check_out_at->getTimestamp() - $closedLog->check_in_at->getTimestamp());
            }

            $totalWorkedSecondsToday = 0;
            foreach (AttendanceLog::where('user_id', $user->id)->whereDate('date', $today)->get() as $l) {
                if ($l->check_in_at && $l->check_out_at) {
                    $totalWorkedSecondsToday += max(0, $l->check_out_at->getTimestamp() - $l->check_in_at->getTimestamp());
                }
            }

            if ($request->header('X-Inertia')) {
                return back()
                    ->with('success', 'تم تسجيل الانصراف بنجاح.')
                    ->with('attendance_checkout_celebration', [
                        'session_seconds' => $sessionSeconds,
                        'total_work_seconds_today' => $totalWorkedSecondsToday,
                    ]);
            }

            return response()->json([
                'message' => 'Checked out successfully',
                'attendance' => $attendance->load('user'),
                'log' => $closedLog,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error('checkOut failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            if ($request->header('X-Inertia')) {
                return back()->withErrors([
                    'error' => 'فشل في تسجيل الانصراف.'.(config('app.debug') ? ' '.$e->getMessage() : ''),
                ]);
            }

            return response()->json([
                'error' => 'Check-out failed',
                'message' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * سجل attendances اليوم: بدون tenant scope ثم إصلاح tenant_id حتى لا يبقى الصف «خفياً» مع بقاء UNIQUE(user_id,date).
     */
    private function findTodayAttendanceWithoutTenantScope(User $user, string $today): ?Attendance
    {
        return Attendance::withTrashed()
            ->withoutGlobalScope('tenant')
            ->where('user_id', $user->id)
            ->whereDate('date', $today)
            ->first();
    }

    private function repairAttendanceTenantForUser(Attendance $attendance, User $user): void
    {
        if (! Schema::hasColumn($attendance->getTable(), 'tenant_id')) {
            return;
        }
        if (! isset($user->tenant_id) || (int) $user->tenant_id < 1) {
            return;
        }
        $expected = (int) $user->tenant_id;
        if ((int) ($attendance->tenant_id ?? 0) === $expected) {
            return;
        }
        $attendance->tenant_id = $expected;
        $attendance->saveQuietly();
    }

    /**
     * @throws QueryException إذا تعذر الإنشاء والاسترجاع
     */
    private function ensureTodayAttendanceRowForSelfService(User $user, string $today): Attendance
    {
        $attendance = $this->findTodayAttendanceWithoutTenantScope($user, $today);
        if ($attendance) {
            if ($attendance->trashed()) {
                $attendance->restore();
            }
            $this->repairAttendanceTenantForUser($attendance, $user);

            return $attendance;
        }

        try {
            return Attendance::create([
                'user_id' => $user->id,
                'date' => $today,
                'status' => 'absent',
            ]);
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'UNIQUE') && ! str_contains($e->getMessage(), 'Duplicate')) {
                throw $e;
            }
            $attendance = $this->findTodayAttendanceWithoutTenantScope($user, $today);
            if (! $attendance) {
                throw $e;
            }
            if ($attendance->trashed()) {
                $attendance->restore();
            }
            $this->repairAttendanceTenantForUser($attendance, $user);

            return $attendance;
        }
    }

    /**
     * Get current user's attendance status for today (يدعم عدة جلسات حضور/انصراف)
     */
    public function todayStatus()
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $today = Carbon::today();

        $attendance = Attendance::where('user_id', $user->id)
            ->where('date', $today)
            ->first();

        $openLog = AttendanceLog::where('user_id', $user->id)
            ->where('date', $today)
            ->whereNull('check_out_at')
            ->orderByDesc('check_in_at')
            ->first();

        $todayLogs = AttendanceLog::where('user_id', $user->id)
            ->where('date', $today)
            ->orderBy('check_in_at')
            ->get(['id', 'check_in_at', 'check_out_at', 'check_in_lat', 'check_in_lng']);

        $shift = $user->currentShift($today);

        return response()->json([
            'attendance' => $attendance,
            'shift' => $shift,
            'can_check_in' => true,
            'can_check_out' => (bool) $openLog,
            'today_logs' => $todayLogs,
        ]);
    }

    /**
     * بيانات الموظفين الذين قاموا بتشيك إن ولم يشيكوا أوت اليوم (للخريطة المباشرة).
     * شرط: يظهر الموظف فقط أثناء «حضور» (جلسة مفتوحة). بعد تشيك أوت لا يظهر.
     */
    public function liveMapData(Request $request)
    {
        try {
            $this->authorize('hr.attendance.view');
        } catch (\Throwable $e) {
            return response()->json(['users' => [], 'no_permission' => true]);
        }

        $user = Auth::user();
        try {
            $canViewAll = ($user && method_exists($user, 'hasPermission') && $user->hasPermission('hr.attendance.view_all'))
                || ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('liveMapData permission check: '.$e->getMessage());

            return response()->json(['users' => [], 'no_permission' => false]);
        }

        if (! $canViewAll) {
            // موظف / مدير فرع: يعرض موقعه فقط أثناء جلسة حضور مفتوحة (وله إحداثيات صالحة).
            try {
                $today = Carbon::today()->toDateString();
                $log = AttendanceLog::with('user:id,name')
                    ->where('user_id', $user->id)
                    ->whereDate('date', $today)
                    ->whereNull('check_out_at')
                    ->whereNotNull('check_in_lat')
                    ->whereNotNull('check_in_lng')
                    ->orderByDesc('check_in_at')
                    ->first();

                $users = [];
                if ($log) {
                    $checkInAt = $log->check_in_at ?? now();
                    $users[] = [
                        'id' => $log->user_id,
                        'name' => $log->user?->name ?? '—',
                        'lat' => (float) $log->check_in_lat,
                        'lng' => (float) $log->check_in_lng,
                        'check_in_at' => $checkInAt->format('c'),
                        'accuracy' => $log->check_in_accuracy !== null ? (int) $log->check_in_accuracy : null,
                        'work_from' => $log->work_from,
                    ];
                }

                $response = response()->json(['users' => $users, 'no_permission' => false, 'scope' => 'self']);
                $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
                $response->header('Pragma', 'no-cache');

                return $response;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('liveMapData self scope error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

                return response()->json(['users' => [], 'no_permission' => false, 'scope' => 'self']);
            }
        }

        try {
            $today = Carbon::today()->toDateString();
            // آخر تشيك إن فقط لكل موظف (لم يشيك أوت بعد) وله إحداثيات صالحة
            $openLogs = AttendanceLog::with('user:id,name')
                ->whereDate('date', $today)
                ->whereNull('check_out_at')
                ->whereNotNull('check_in_lat')
                ->whereNotNull('check_in_lng')
                ->orderByDesc('check_in_at')
                ->get()
                ->unique('user_id')
                ->values();

            $users = $openLogs->map(function (AttendanceLog $log) {
                $checkInAt = $log->check_in_at ?? now();

                return [
                    'id' => $log->user_id,
                    'name' => $log->user?->name ?? '—',
                    'lat' => (float) $log->check_in_lat,
                    'lng' => (float) $log->check_in_lng,
                    'check_in_at' => $checkInAt->format('c'),
                    'accuracy' => $log->check_in_accuracy !== null ? (int) $log->check_in_accuracy : null,
                    'work_from' => $log->work_from,
                ];
            })->values()->all();

            $response = response()->json(['users' => $users, 'no_permission' => false, 'scope' => 'all']);
            $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->header('Pragma', 'no-cache');

            return $response;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('liveMapData error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['users' => [], 'no_permission' => false]);
        }
    }

    /**
     * صفحة خريطة الحضور المباشر (من السايدبار)
     */
    public function liveMap(): InertiaResponse
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $canViewAll = ($user && method_exists($user, 'hasPermission') && $user->hasPermission('hr.attendance.view_all'))
            || ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin());

        return Inertia::render('HR/Attendance/LiveMap', [
            'mapboxToken' => config('services.mapbox.token'),
            'liveMapScope' => $canViewAll ? 'all' : 'self',
        ]);
    }

    /**
     * Manual attendance entry for administrators
     */
    public function store(Request $request)
    {
        $this->authorize('hr.attendance.create');
        $validated = $request->validateForm($this->locationRules($request) + [
            'user_id' => 'required|exists:users,id',
            'date' => 'required|date|before_or_equal:today',
            'check_in' => 'nullable|date_format:H:i,H:i:s',
            'check_out' => 'nullable|date_format:H:i,H:i:s|after:check_in',
            'work_from' => 'nullable|in:office,remote,hybrid,field,home',
            'notes' => 'nullable|string|max:500',
            'status' => 'nullable|in:present,absent,late,on_leave,half_day,sick_leave,casual_leave',
        ]);

        $date = Carbon::parse($request->date)->startOfDay();
        $createData = [
            'user_id' => $request->user_id,
            'date' => $date,
            'check_in' => $request->check_in ? Carbon::parse($request->date.' '.$request->check_in) : null,
            'check_out' => $request->check_out ? Carbon::parse($request->date.' '.$request->check_out) : null,
            'work_from' => $request->work_from ?? 'office',
            'notes' => $request->notes,
            'status' => $request->status ?? 'present',
        ];
        // لا تُمسح المواقع المحفوظة إن لم يرسلها الطلب
        if ($request->has('locations')) {
            $createData['locations'] = array_values($validated['locations'] ?? []);
        }

        DB::beginTransaction();
        try {
            $attendance = Attendance::updateOrCreate(
                [
                    'user_id' => $request->user_id,
                    'date' => $date,
                ],
                $createData
            );

            // Auto-calculate attendance fields if check-in/out provided
            if ($request->check_in || $request->check_out) {
                $attendance->autoCalculate();
                $attendance->save();
            }

            DB::commit();

            $message = $attendance->wasRecentlyCreated
                ? 'تم إضافة سجل الحضور بنجاح.'
                : 'تم تحديث سجل الحضور بنجاح.';

            if ($request->header('X-Inertia')) {
                return redirect('/hr/attendance')->with('success', $message);
            }

            return response()->json([
                'message' => $attendance->wasRecentlyCreated ? 'Attendance record created successfully' : 'Attendance record updated successfully',
                'attendance' => $attendance->load('user'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'فشل في إنشاء سجل الحضور.']);
            }

            return response()->json(['error' => 'Failed to create attendance record'], 500);
        }
    }

    /**
     * Update attendance record
     */
    public function update(Request $request, Attendance $attendance)
    {
        $this->authorize('hr.attendance.edit');
        $validated = $request->validateForm($this->locationRules($request) + [
            'check_in' => 'nullable|date_format:H:i,H:i:s',
            'check_out' => 'nullable|date_format:H:i,H:i:s|after:check_in',
            'work_from' => 'nullable|in:office,remote,hybrid,field,home',
            'notes' => 'nullable|string|max:500',
            'status' => 'nullable|in:present,absent,late,on_leave,half_day,sick_leave,casual_leave',
        ]);

        if (! $attendance->canBeModified()) {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'لا يمكن تعديل سجل حضور قديم.']);
            }

            return response()->json([
                'error' => 'Attendance record is too old to be modified',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $updateData = $request->only(['work_from', 'notes', 'status']);
            if ($request->has('locations')) {
                $updateData['locations'] = array_values($validated['locations'] ?? []);
            }

            if ($request->filled('check_in')) {
                $updateData['check_in'] = Carbon::parse($attendance->date->toDateString().' '.$request->check_in);
            }

            if ($request->filled('check_out')) {
                $updateData['check_out'] = Carbon::parse($attendance->date->toDateString().' '.$request->check_out);
            }

            $attendance->update($updateData);

            // Auto-calculate attendance fields but don't override manual status
            $attendance->autoCalculate(false);
            $attendance->save();
            if ($request->filled('check_out')) {
                AttendanceLog::closeFromAttendance($attendance);
            }

            DB::commit();

            if ($request->header('X-Inertia')) {
                return back()->with('success', 'تم تحديث سجل الحضور بنجاح.');
            }

            return response()->json([
                'message' => 'Attendance record updated successfully',
                'attendance' => $attendance->load('user'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'فشل في تحديث سجل الحضور.']);
            }

            return response()->json(['error' => 'Failed to update attendance record'], 500);
        }
    }

    /** مواقع متعددة على سجل حضور واحد (إدخال يدوي). */
    private function locationRules(Request $request): array
    {
        return [
            'locations' => 'nullable|array|max:10',
            'locations.*.label' => 'required|string|max:255',
            'locations.*.work_site_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('work_sites', 'id')->where('tenant_id', $request->user()->tenant_id)],
            // يُعرض كـ href: http/https فقط
            'locations.*.map_url' => 'nullable|url:http,https|max:2000',
        ];
    }

    /**
     * Delete attendance record
     */
    public function destroy(Attendance $attendance)
    {
        $this->authorize('hr.attendance.edit');
        if (! $attendance->canBeModified()) {
            if (request()->header('X-Inertia')) {
                return back()->with('error', 'لا يمكن حذف سجل حضور قديم.');
            }

            return response()->json([
                'error' => 'Attendance record is too old to be deleted',
            ], 422);
        }

        $attendance->delete();

        if (request()->header('X-Inertia')) {
            return back()->with('success', 'تم حذف سجل الحضور بنجاح.');
        }

        return response()->json([
            'message' => 'Attendance record deleted successfully',
        ]);
    }

    /**
     * Get attendance calendar for a user
     */
    public function calendar(Request $request)
    {
        $this->authorize('hr.attendance.view');
        $authUser = Auth::user();
        $canViewAll = $authUser->hasPermission('hr.attendance.view_all') || $authUser->isSuperAdmin();

        $request->validateForm([
            'user_id' => 'nullable|exists:users,id',
            'year' => 'nullable|integer|min:2020|max:2030',
            'month' => 'nullable|integer|min:1|max:12',
        ]);

        $userId = $canViewAll && $request->filled('user_id')
            ? (int) $request->user_id
            : (int) $authUser->id;
        $year = $request->year ?? now()->year;
        $month = $request->month ?? now()->month;

        $attendances = Attendance::where('user_id', $userId)
            ->inMonth($year, $month)
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        // Generate calendar data
        $startDate = Carbon::create($year, $month, 1);
        $endDate = $startDate->copy()->endOfMonth();
        $calendarData = [];

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateString = $date->toDateString();
            $attendance = $attendances->get($dateString);

            $calendarData[] = [
                'date' => $dateString,
                'day_name' => $date->format('l'),
                'attendance' => $attendance,
                'is_weekend' => $date->isWeekend(),
                'is_today' => $date->isToday(),
            ];
        }

        return response()->json([
            'calendar' => $calendarData,
            'summary' => [
                'total_days' => $endDate->day,
                'present_days' => $attendances->where('status', 'present')->count(),
                'absent_days' => $attendances->where('status', 'absent')->count(),
                'late_days' => $attendances->where('is_late', true)->count(),
                'total_hours' => $attendances->sum('total_hours'),
                'overtime_minutes' => $attendances->sum('overtime_minutes'),
            ],
        ]);
    }

    /**
     * Get attendance statistics
     */
    public function statistics(Request $request)
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        $request->validateForm([
            'user_id' => 'nullable|exists:users,id',
            'department_id' => 'nullable|exists:departments,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = Attendance::query();

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } else {
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            if ($request->filled('department_id')) {
                $query->whereHas('user', function ($q) use ($request) {
                    $q->where('department_id', $request->department_id);
                });
            }
        }

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->date_to);
        }

        $statistics = [
            'total_records' => $query->count(),
            'present_count' => $query->clone()->where('status', 'present')->count(),
            'absent_count' => $query->clone()->where('status', 'absent')->count(),
            'late_count' => $query->clone()->where('is_late', true)->count(),
            'early_leave_count' => $query->clone()->where('is_early_leave', true)->count(),
            'overtime_records' => $query->clone()->where('overtime_minutes', '>', 0)->count(),
            'total_hours' => $query->clone()->sum('total_hours'),
            'total_overtime_minutes' => $query->clone()->sum('overtime_minutes'),
            'average_hours_per_day' => $query->clone()->avg('total_hours'),
        ];

        // Format totals
        $statistics['total_hours_formatted'] = sprintf('%02d:%02d',
            intval($statistics['total_hours'] / 60),
            $statistics['total_hours'] % 60
        );

        $statistics['total_overtime_formatted'] = sprintf('%02d:%02d',
            intval($statistics['total_overtime_minutes'] / 60),
            $statistics['total_overtime_minutes'] % 60
        );

        return response()->json($statistics);
    }

    /**
     * Get incomplete attendance records (checked in but not out)
     */
    public function incomplete(Request $request)
    {
        $this->authorize('hr.attendance.view_all');
        $query = Attendance::with(['user.department', 'user.designation'])
            ->incomplete()
            ->orderBy('date', 'desc');

        if ($request->filled('department_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('department_id', $request->department_id);
            });
        }

        $incompleteAttendances = $query->get();

        return response()->json([
            'incomplete_attendances' => $incompleteAttendances,
        ]);
    }

    /**
     * Bulk update incomplete attendance records
     */
    public function bulkCompleteAttendance(Request $request)
    {
        $this->authorize('hr.attendance.edit');
        $request->validateForm([
            'attendance_ids' => 'required|array',
            'attendance_ids.*' => 'exists:attendances,id',
            'check_out_time' => 'required|date_format:H:i',
        ]);

        $attendances = Attendance::whereIn('id', $request->attendance_ids)
            ->incomplete()
            ->get();

        if ($attendances->isEmpty()) {
            return response()->json(['error' => 'No incomplete attendance records found'], 422);
        }

        DB::beginTransaction();
        try {
            foreach ($attendances as $attendance) {
                $attendance->update([
                    'check_out' => Carbon::parse($attendance->date->toDateString().' '.$request->check_out_time),
                ]);

                $attendance->autoCalculate();
                $attendance->save();
                AttendanceLog::closeFromAttendance($attendance);
            }

            DB::commit();

            return response()->json([
                'message' => 'Attendance records completed successfully',
                'updated_count' => $attendances->count(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => 'Failed to complete attendance records'], 500);
        }
    }

    /**
     * Show form for creating attendance correction request
     */
    public function createCorrectionRequest(): InertiaResponse
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $today = Carbon::today();

        // Get user's recent attendance records for selection
        $recentAttendances = Attendance::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(30))
            ->orderBy('date', 'desc')
            ->limit(10)
            ->get(['id', 'date', 'check_in', 'check_out']);

        return Inertia::render('HR/Attendance/CreateCorrectionRequest', [
            'recentAttendances' => $recentAttendances,
        ]);
    }

    /**
     * Submit attendance correction request
     */
    public function submitCorrectionRequest(Request $request)
    {
        $this->authorizeCheckInOutAbility();
        $request->validateForm([
            'attendance_id' => 'nullable|exists:attendances,id',
            'date' => 'required|date|before_or_equal:today',
            'requested_check_in' => 'nullable|date_format:H:i',
            'requested_check_out' => 'nullable|date_format:H:i|after:requested_check_in',
            'reason' => 'required|string|max:500',
            'request_type' => 'required|in:correction,missing_entry',
        ]);

        $user = Auth::user();

        // Check if there's already a pending request for this date
        $existingRequest = AttendanceRequest::where('user_id', $user->id)
            ->where('date', $request->date)
            ->where('status', 'pending')
            ->first();

        if ($existingRequest) {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'يوجد طلب تصحيح قيد الانتظار لهذا التاريخ بالفعل.']);
            }

            return response()->json([
                'error' => 'A pending correction request already exists for this date',
            ], 422);
        }

        // For correction requests, ensure attendance record exists
        if ($request->request_type === 'correction' && ! $request->attendance_id) {
            $attendance = Attendance::where('user_id', $user->id)
                ->where('date', $request->date)
                ->first();

            if (! $attendance) {
                if ($request->header('X-Inertia')) {
                    return back()->withErrors(['error' => 'لا يوجد سجل حضور لهذا التاريخ للتصحيح.']);
                }

                return response()->json([
                    'error' => 'No attendance record found for correction',
                ], 422);
            }

            $request->merge(['attendance_id' => $attendance->id]);
        }

        DB::beginTransaction();
        try {
            $correctionRequest = AttendanceRequest::create([
                'user_id' => $user->id,
                'attendance_id' => $request->attendance_id,
                'date' => $request->date,
                'requested_check_in' => $request->requested_check_in,
                'requested_check_out' => $request->requested_check_out,
                'reason' => $request->reason,
                'request_type' => $request->request_type,
                'status' => 'pending',
            ]);

            DB::commit();

            if ($request->header('X-Inertia')) {
                return back()->with('success', 'تم إرسال طلب التصحيح بنجاح.');
            }

            return response()->json([
                'message' => 'Correction request submitted successfully',
                'request' => $correctionRequest->load(['user', 'attendance']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'فشل في إرسال طلب التصحيح.']);
            }

            return response()->json(['error' => 'Failed to submit correction request'], 500);
        }
    }

    /**
     * Get attendance correction requests
     */
    public function correctionRequests(Request $request): InertiaResponse
    {
        $request->validateForm([
            'status' => 'nullable|in:pending,approved,rejected',
            'user_id' => 'nullable|exists:users,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $user = Auth::user();
        $isAdmin = $user->isSuperAdminOrAdmin() ||
                   (method_exists($user, 'isAdmin') && $user->isAdmin());

        $query = AttendanceRequest::with(['user.department', 'user.designation', 'attendance', 'approver'])
            ->orderBy('created_at', 'desc');

        // Apply filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('user_id') && ($isAdmin || $user->hasRole('hr_manager'))) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('date_from')) {
            $query->where('date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('date', '<=', $request->date_to);
        }

        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        // If not admin and doesn't have view_all permission, only show own requests
        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        }

        $requests = $query->paginate(20);

        return Inertia::render('HR/Attendance/CorrectionRequests', [
            'requests' => $requests,
            'filters' => $request->only(['status', 'user_id', 'date_from', 'date_to']),
            'employees' => $canViewAll
                ? User::working()->get(['id', 'name', 'employee_code'])
                : [],
            'canManageAll' => $canViewAll,
        ]);
    }

    /**
     * Approve attendance correction request
     */
    public function approveCorrectionRequest(Request $request, AttendanceRequest $attendanceRequest)
    {
        $this->authorize('hr.attendance.edit');
        if ($attendanceRequest->status !== 'pending') {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'تم التعامل مع الطلب بالفعل.']);
            }

            return response()->json([
                'error' => 'Request has already been processed',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Update the request status
            $attendanceRequest->update([
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            // Apply the correction to attendance record
            if ($attendanceRequest->request_type === 'correction' && $attendanceRequest->attendance) {
                $attendance = $attendanceRequest->attendance;
                $updateData = [];

                if ($attendanceRequest->requested_check_in) {
                    $updateData['check_in'] = Carbon::parse($attendanceRequest->date->toDateString().' '.$attendanceRequest->requested_check_in);
                }

                if ($attendanceRequest->requested_check_out) {
                    $updateData['check_out'] = Carbon::parse($attendanceRequest->date->toDateString().' '.$attendanceRequest->requested_check_out);
                }

                if (! empty($updateData)) {
                    $attendance->update($updateData);
                    $attendance->autoCalculate();
                    $attendance->save();
                    if ($attendanceRequest->requested_check_out) {
                        AttendanceLog::closeFromAttendance($attendance);
                    }
                }
            } elseif ($attendanceRequest->request_type === 'missing_entry') {
                // Create or update attendance (updateOrCreate avoids UNIQUE violation if record exists)
                $attendance = Attendance::updateOrCreate(
                    [
                        'user_id' => $attendanceRequest->user_id,
                        'date' => $attendanceRequest->date,
                    ],
                    [
                        'check_in' => $attendanceRequest->requested_check_in
                            ? Carbon::parse($attendanceRequest->date->toDateString().' '.$attendanceRequest->requested_check_in) : null,
                        'check_out' => $attendanceRequest->requested_check_out
                            ? Carbon::parse($attendanceRequest->date->toDateString().' '.$attendanceRequest->requested_check_out) : null,
                        'status' => 'present',
                        'work_from' => 'office',
                        'notes' => 'Created from approved correction request',
                    ]
                );

                $attendance->autoCalculate();
                $attendance->save();

                $attendanceRequest->update(['attendance_id' => $attendance->id]);
            }

            DB::commit();

            if ($request->header('X-Inertia')) {
                return back()->with('success', 'تمت الموافقة على طلب التصحيح.');
            }

            return response()->json([
                'message' => 'Correction request approved successfully',
                'request' => $attendanceRequest->load(['user', 'attendance', 'approver']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'فشل في الموافقة على طلب التصحيح.']);
            }

            return response()->json(['error' => 'Failed to approve correction request'], 500);
        }
    }

    /**
     * Reject attendance correction request
     */
    public function rejectCorrectionRequest(Request $request, AttendanceRequest $attendanceRequest)
    {
        $this->authorize('hr.attendance.edit');
        $request->validateForm([
            'rejection_reason' => 'required|string|max:500',
        ]);

        if ($attendanceRequest->status !== 'pending') {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['error' => 'تم التعامل مع الطلب بالفعل.']);
            }

            return response()->json([
                'error' => 'Request has already been processed',
            ], 422);
        }

        $attendanceRequest->update([
            'status' => 'rejected',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'rejection_reason' => $request->rejection_reason,
        ]);

        if ($request->header('X-Inertia')) {
            return back()->with('success', 'تم رفض طلب التصحيح.');
        }

        return response()->json([
            'message' => 'Correction request rejected successfully',
            'request' => $attendanceRequest->load(['user', 'attendance', 'approver']),
        ]);
    }

    /**
     * Get today's attendance summary for dashboard
     */
    public function todaySummary(Request $request)
    {
        $this->authorize('hr.attendance.view');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();
        $today = Carbon::today();

        if (! $canViewAll) {
            $query = Attendance::whereDate('date', $today)->where('user_id', $user->id);
            $summary = [
                'total_employees' => 1,
                'present_count' => $query->clone()->where('status', 'present')->count(),
                'absent_count' => $query->clone()->where('status', 'absent')->count(),
                'late_count' => $query->clone()->where('is_late', true)->count(),
                'incomplete_count' => $query->clone()->incomplete()->count(),
                'on_leave_count' => 0,
            ];
            $checkedInCount = $query->clone()->whereNotNull('check_in')->count();
            $summary['absent_count'] = max(0, 1 - $checkedInCount);

            $recentCheckIns = Attendance::with(['user.department'])
                ->whereDate('date', $today)
                ->where('user_id', $user->id)
                ->whereNotNull('check_in')
                ->orderBy('check_in', 'desc')
                ->limit(5)
                ->get();

            return response()->json([
                'summary' => $summary,
                'recent_check_ins' => $recentCheckIns,
                'date' => $today->toDateString(),
                'scope' => 'self',
            ]);
        }

        $query = Attendance::whereDate('date', $today);

        // Filter by department if specified
        if ($request->filled('department_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('department_id', $request->department_id);
            });
        }

        $summary = [
            'total_employees' => User::where('status', 'active')->count(),
            'present_count' => $query->clone()->where('status', 'present')->count(),
            'absent_count' => $query->clone()->where('status', 'absent')->count(),
            'late_count' => $query->clone()->where('is_late', true)->count(),
            'incomplete_count' => $query->clone()->incomplete()->count(),
            'on_leave_count' => 0, // This would need integration with leave system
        ];

        // Calculate absent count as employees who haven't checked in
        $checkedInCount = $query->clone()->whereNotNull('check_in')->count();
        $summary['absent_count'] = $summary['total_employees'] - $checkedInCount;

        // Get recent check-ins
        $recentCheckIns = Attendance::with(['user.department'])
            ->whereDate('date', $today)
            ->whereNotNull('check_in')
            ->orderBy('check_in', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'summary' => $summary,
            'recent_check_ins' => $recentCheckIns,
            'date' => $today->toDateString(),
            'scope' => 'all',
        ]);
    }

    /**
     * Export attendance data
     */
    public function export(Request $request)
    {
        $this->authorize('hr.attendance.export');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        $params = $request->only(['user_id', 'department_id', 'date_from', 'date_to', 'status', 'is_late']);
        $params['view_all'] = $canViewAll;
        if (! $canViewAll) {
            $params['user_id'] = (string) $user->id;
        }

        return StructuredListExportResponder::respondUsingParams(
            $request,
            'attendance',
            $params,
            'تقرير الحضور',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Show attendance record
     */
    public function show(Attendance $attendance): InertiaResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        // Check authorization
        if (! $canViewAll && $attendance->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this attendance record');
        }

        return Inertia::render('HR/Attendance/Show', [
            'attendance' => $attendance->load(['user.department', 'user.designation', 'requests']),
            'canModify' => $attendance->canBeModified(),
            'canManage' => $canViewAll,
        ]);
    }

    /**
     * Show form for creating new attendance record
     */
    public function create(): InertiaResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        $users = $canViewAll
            ? User::working()
                ->with(['department', 'designation'])
                ->orderBy('name')
                ->get()
            : collect([$user->load(['department', 'designation'])]);

        return Inertia::render('HR/Attendance/Create', [
            'users' => $users,
            'canSelectUser' => $canViewAll,
            'workSites' => \App\Models\WorkSite::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Show form for editing attendance record
     */
    public function edit(Attendance $attendance): InertiaResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.attendance.view_all') || $user->isSuperAdmin();

        // Check authorization
        if (! $canViewAll && $attendance->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this attendance record');
        }

        return Inertia::render('HR/Attendance/Edit', [
            'workSites' => \App\Models\WorkSite::orderBy('name')->get(['id', 'name']),
            'attendance' => $attendance->load(['user.department', 'user.designation']),
            'canModify' => $attendance->canBeModified(),
            'canManage' => $canViewAll,
        ]);
    }

    public function bulkApproveCorrectionRequests(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.attendance.edit');

        return $this->bulkApproveEach($request, AttendanceRequest::class, fn (AttendanceRequest $row) => $this->approveCorrectionRequest($request, $row));
    }

    public function bulkRejectCorrectionRequests(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('hr.attendance.edit');

        return $this->bulkApproveEach($request, AttendanceRequest::class, fn (AttendanceRequest $row) => $this->rejectCorrectionRequest($request, $row), done_label: 'تم رفض');
    }
}
