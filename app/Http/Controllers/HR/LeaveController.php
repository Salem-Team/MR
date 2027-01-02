<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeaveResource;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Attendance;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\Exports\StructuredListExportResponder;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class LeaveController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    use AuthorizesCrud;

    private const PROOF_REQUIRED = 'يجب إرفاق إثبات مرضي (روشتة أو تقرير طبي) مع هذا النوع من الإجازات';

    /**
     * Display a listing of leaves
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.leaves.view');
        $user = Auth::user();

        try {
            $canViewAll = $user->hasPermission('hr.leaves.view_all') || $user->isSuperAdmin();
        } catch (\Throwable $e) {
            $canViewAll = $user->isSuperAdmin();
        }

        $query = Leave::with([
            'user' => fn ($q) => $q->withTrashed()->select(['id', 'name', 'email', 'phone', 'employee_code', 'profile_picture', 'manager_id']),
            'user.manager:id',
            'leaveType',
            'approver' => fn ($q) => $q->withTrashed()->select(['id', 'name']),
            'replaces',
            'pendingChange',
        ]);

        if (! $canViewAll) {
            $query->ownOrTeamOf($user);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->leave_type_id);
        }

        if ($request->filled('user_id') && ($canViewAll || (method_exists($user, 'hasRole') && $user->hasRole('hr_manager')))) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('start_date')) {
            $query->where('start_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->where('end_date', '<=', $request->end_date);
        }

        if ($request->filled('date_from') && $request->filled('date_to')) {
            $query->inDateRange($request->date_from, $request->date_to);
        }

        $perPage = $request->get('per_page', 15);
        if ($perPage === -1 || $perPage === '-1') {
            $perPage = min($query->count() ?: 1, (int) config('performance.max_per_page', 100));
        } else {
            $perPage = $this->perPage($request, 15);
        }

        $leaves = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $statsQuery = Leave::query();
        if (! $canViewAll) {
            $statsQuery->ownOrTeamOf($user);
        }
        $stats = [
            'total' => $statsQuery->count(),
            'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
            'pending' => (clone $statsQuery)->where('status', 'pending')->count(),
            'rejected' => (clone $statsQuery)->where('status', 'rejected')->count(),
        ];

        $employees = [];
        if ($canViewAll) {
            try {
                $employees = User::query()
                    ->where(function ($q) {
                        if (Schema::hasColumn('users', 'status')) {
                            $q->where('status', 'active');
                        }
                    })
                    ->get(['id', 'name', 'employee_code']);
            } catch (\Throwable $e) {
                $employees = User::query()->get(['id', 'name', 'employee_code']);
            }
        }

        $can = $this->crudCan($request, [
            'create' => 'hr.leaves.create',
            'edit' => 'hr.leaves.edit',
            'delete' => 'hr.leaves.delete',
        ]);

        return Inertia::render('HR/Leaves/Index', [
            'leaves' => LeaveResource::collection($leaves),
            'leaveTypes' => LeaveType::query()
                ->where('is_active', true)
                ->orderBy('name_ar')
                ->orderBy('name')
                ->get(['id', 'name', 'name_ar']),
            'employees' => $employees,
            'filters' => $request->only(['status', 'leave_type_id', 'user_id', 'start_date', 'end_date', 'date_from', 'date_to']),
            'stats' => $stats,
            'canManageAll' => $canViewAll,
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.leaves.export');
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.leaves.view_all') || $user->isSuperAdmin();

        $params = $request->only(['status', 'leave_type_id', 'user_id', 'start_date', 'end_date', 'date_from', 'date_to']);
        if (! $canViewAll) {
            $params['user_id'] = $user->id;
        }

        return StructuredListExportResponder::respondUsingParams(
            $request,
            'leaves',
            $params,
            'تقرير الإجازات',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Show the form for creating a new leave request
     */
    public function create(Request $request): InertiaResponse
    {
        $this->authorize('hr.leaves.create');
        // القادم من صف غياب: الموظف واليوم من سجل الحضور نفسه
        $absence = $request->filled('attendance') ? Attendance::findOrFail($request->integer('attendance')) : null;
        $user = $this->requester($absence?->user_id ?? ($request->integer('user_id') ?: null));
        $year = (int) now()->year;

        $leaveBalance = LeaveBalance::query()
            ->where('user_id', $user->id)
            ->where('year', $year)
            ->with(['leaveType' => fn ($q) => $q->select('id', 'name', 'name_ar')])
            ->orderBy('leave_type_id')
            ->get();

        $leaveTypes = LeaveType::query()
            ->where('is_active', true)
            ->orderBy('name_ar')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'is_paid', 'color', 'requires_attachment']);

        return Inertia::render('HR/Leaves/Create', [
            'employee' => $user->id === Auth::id() ? null : $user->only('id', 'name'),
            'date' => $absence?->date->toDateString(),
            // من يرى إجازات الجميع يختار أي موظف، والمدير مرؤوسيه فقط
            'team' => User::query()->where('status', 'active')->whereKeyNot(Auth::id())
                ->when($this->seesAllLeaves(),
                    fn ($q) => $q->where('tenant_id', Auth::user()->tenant_id)->whereHrEmployeesRoster(),
                    fn ($q) => $q->where('manager_id', Auth::id()))
                ->orderBy('name')->get(['id', 'name', 'employee_code']),
            'leaveTypes' => $leaveTypes,
            'leaveBalance' => $leaveBalance,
        ]);
    }

    /**
     * Store a newly created leave request
     */
    public function store(Request $request)
    {
        $this->authorize('hr.leaves.create');

        $request->validateForm([
            'leave_type_id' => 'required|exists:leave_types,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'user_id' => 'nullable|integer',
            'reason' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120', // 5MB max
        ]);

        $userId = $this->requester($request->integer('user_id') ?: null)->id;
        $leaveType = LeaveType::findOrFail($request->leave_type_id);
        if ($leaveType->requires_attachment && ! $request->hasFile('attachment')) {
            return back()->withErrors(['attachment' => self::PROOF_REQUIRED])->withInput();
        }
        $startDate = Carbon::parse($request->start_date);
        $endDate = Carbon::parse($request->end_date);

        // Calculate total days
        $totalDays = (int) round($startDate->diffInDays($endDate)) + 1;

        // Create leave instance for validation
        $leave = new Leave([
            'user_id' => $userId,
            'leave_type_id' => $request->leave_type_id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_days' => $totalDays,
            'reason' => $request->reason,
            'status' => 'pending',
        ]);

        // Validate dates
        $dateErrors = $leave->validateDates();
        if (! empty($dateErrors)) {
            return back()->withErrors(['dates' => $dateErrors])->withInput();
        }

        // Validate against leave type rules
        $typeErrors = $leaveType->validateLeaveRequest($startDate, $endDate, $totalDays);
        if (! empty($typeErrors)) {
            return back()->withErrors(['leave_type' => $typeErrors])->withInput();
        }

        // Check balance
        if (! $leave->hasSufficientBalance()) {
            return back()->withErrors([
                'balance' => 'You do not have sufficient leave balance for this request',
            ])->withInput();
        }

        // Handle file attachment
        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('leave-attachments', 'public');
        }

        // Create the leave request
        $leave = Leave::create([
            'user_id' => $userId,
            'leave_type_id' => $request->leave_type_id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_days' => $totalDays,
            'reason' => $request->reason,
            'attachment' => $attachmentPath,
            'status' => 'pending',
            'is_paid' => $leaveType->is_paid,
        ]);
        $this->notifyNext($leave);

        return redirect()->route('hr.leaves.index')->with('success', 'Leave request submitted successfully');
    }

    /**
     * Display the specified leave
     */
    public function show(Leave $leave): InertiaResponse
    {
        // Check authorization
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.leaves.view_all') || $user->isSuperAdmin();

        if (! $canViewAll && $leave->user_id !== $user->id && ! $this->managesRequester($leave)) {
            abort(403, 'Unauthorized access to this leave request');
        }

        $leave->load([
            'user' => fn ($q) => $q->withTrashed(),
            'leaveType',
            'approver' => fn ($q) => $q->withTrashed(),
        ]);

        return Inertia::render('HR/Leaves/Show', [
            'leave' => (new LeaveResource($leave))->resolve(),
            'canManage' => $canViewAll,
            'canModify' => $leave->canBeModified() && ! $leave->pendingChange && ($canViewAll || $leave->user_id === $user->id),
            'canManagerApprove' => $leave->canManagerAct($user),
            'canHrApprove' => $user->hasPermission('hr.leaves.approve') && $leave->canHrAct($user),
        ]);
    }

    /**
     * Show the form for editing the specified leave
     */
    public function edit(Leave $leave): InertiaResponse
    {
        // Check authorization
        $user = Auth::user();
        $isAdmin = $user->isSuperAdminOrAdmin() ||
                   (method_exists($user, 'isAdmin') && $user->isAdmin());

        if (! $isAdmin && ! $user->hasRole('hr_manager') && $leave->user_id !== $user->id) {
            abort(403, 'Unauthorized access');
        }

        // Check if leave can be modified
        if (! $leave->canBeModified()) {
            return redirect()->route('hr.leaves.show', $leave)
                ->with('error', 'This leave request cannot be modified');
        }

        if ($pending = $leave->pendingChange) {
            return redirect()->route('hr.leaves.show', $pending)->with('error', 'يوجد طلب تعديل لهذه الإجازة بانتظار الاعتماد');
        }

        $leave->load(['user', 'leaveType']);

        $leaveTypes = LeaveType::query()
            ->where('is_active', true)
            ->orderBy('name_ar')
            ->orderBy('name')
            ->get(['id', 'name', 'name_ar', 'is_paid', 'color', 'requires_attachment']);

        return Inertia::render('HR/Leaves/Edit', [
            'leave' => ['start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString()] + $leave->toArray(),
            'leaveTypes' => $leaveTypes,
        ]);
    }

    /**
     * Update the specified leave request
     */
    public function update(Request $request, Leave $leave)
    {
        $this->authorize('hr.leaves.edit');
        // Check authorization
        $user = Auth::user();
        $isAdmin = $user->isSuperAdminOrAdmin() ||
                   (method_exists($user, 'isAdmin') && $user->isAdmin());

        if (! $isAdmin && ! $user->hasRole('hr_manager') && $leave->user_id !== $user->id) {
            abort(403, 'Unauthorized access');
        }

        // Check if leave can be modified
        if (! $leave->canBeModified()) {
            return back()->withErrors(['error' => 'This leave request cannot be modified'])->withInput();
        }

        $request->validateForm([
            'leave_type_id' => 'sometimes|exists:leave_types,id',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after_or_equal:start_date',
            'reason' => 'sometimes|nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
        ]);

        $updateData = $request->only(['leave_type_id', 'start_date', 'end_date', 'reason']);

        if (! $request->hasFile('attachment') && ! $leave->attachment
            && LeaveType::findOrFail($updateData['leave_type_id'] ?? $leave->leave_type_id)->requires_attachment) {
            return back()->withErrors(['attachment' => self::PROOF_REQUIRED])->withInput();
        }

        $changesPeriod = (int) ($updateData['leave_type_id'] ?? $leave->leave_type_id) !== (int) $leave->leave_type_id
            || Carbon::parse($updateData['start_date'] ?? $leave->start_date)->toDateString() !== $leave->start_date->toDateString()
            || Carbon::parse($updateData['end_date'] ?? $leave->end_date)->toDateString() !== $leave->end_date->toDateString();

        // Recalculate total days if dates changed
        if (isset($updateData['start_date']) || isset($updateData['end_date'])) {
            $startDate = Carbon::parse($updateData['start_date'] ?? $leave->start_date);
            $endDate = Carbon::parse($updateData['end_date'] ?? $leave->end_date);
            $updateData['total_days'] = (int) round($startDate->diffInDays($endDate)) + 1;
        }

        // تغيير المدة أو النوع في إجازة معتمدة طلب جديد، والأصلية تبقى كما هي حتى اعتماده
        if ($changesPeriod && $leave->status === 'approved') {
            return $this->requestChange($request, $leave, $updateData);
        }

        if (isset($updateData['leave_type_id']) && (int) $updateData['leave_type_id'] !== (int) $leave->leave_type_id) {
            $updateData['is_paid'] = LeaveType::findOrFail($updateData['leave_type_id'])->is_paid;
        }

        if ($changesPeriod) {
            $errors = $this->changeErrors((clone $leave)->fill($updateData));
            if ($errors !== []) {
                return back()->withErrors(['error' => implode('، ', $errors)])->withInput();
            }
        }

        // Handle file attachment
        if ($request->hasFile('attachment')) {
            // Delete old attachment if exists, unless the other side of a change still uses it
            if ($leave->attachment && Leave::withTrashed()->where('attachment', $leave->attachment)->count() === 1) {
                Storage::disk('public')->delete($leave->attachment);
            }
            $updateData['attachment'] = $request->file('attachment')->store('leave-attachments', 'public');
        }

        // تعديل الطلب المعلق يعيده لموافقة المدير
        $reset = $leave->status === 'pending' ? ['manager_approved_by' => null, 'manager_approved_at' => null] : [];
        $leave->update($updateData + $reset);

        return redirect()->route('hr.leaves.show', $leave)->with('success', 'Leave request updated successfully');
    }

    private function requestChange(Request $request, Leave $leave, array $data)
    {
        return DB::transaction(function () use ($request, $leave, $data) {
            Leave::lockForUpdate()->find($leave->id);
            if ($leave->pendingChange()->exists()) {
                return back()->withErrors(['error' => 'يوجد طلب تعديل لهذه الإجازة بانتظار الاعتماد'])->withInput();
            }

            $change = $leave->replicate(['status', 'approved_by', 'approved_at', 'rejection_reason', 'admin_notes', 'manager_approved_by', 'manager_approved_at'])
                ->fill($data + ['status' => 'pending', 'replaces_leave_id' => $leave->id]);
            $change->is_paid = LeaveType::findOrFail($change->leave_type_id)->is_paid;
            $errors = $this->changeErrors($change);
            if ($errors !== []) {
                return back()->withErrors(['error' => implode('، ', $errors)])->withInput();
            }

            if ($request->hasFile('attachment')) {
                $change->attachment = $request->file('attachment')->store('leave-attachments', 'public');
            }
            $change->save();
            $this->notifyNext($change);

            return redirect()->route('hr.leaves.show', $change)->with('success', 'أُرسل التعديل للاعتماد، والإجازة الأصلية سارية حتى الموافقة');
        });
    }

    /** يحسب أيام طلب التعديل ويتحقق منه بنفس قواعد الطلب الجديد. */
    private function changeErrors(Leave $change): array
    {
        $change->total_days = $change->calculateTotalDays();
        $change->unsetRelation('leaveType');
        $errors = [...$change->validateDates(), ...$change->leaveType->validateLeaveRequest($change->start_date, $change->end_date, $change->total_days)];

        if (! $change->hasSufficientBalance()) {
            $errors[] = 'You do not have sufficient leave balance for this request';
        }

        return $errors;
    }

    public function managerApprove(Leave $leave)
    {
        abort_unless($leave->canManagerAct(Auth::user()), 403);
        $leave->managerApprove(Auth::user());
        $this->notifyNext($leave);

        return back()->with('success', 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية');
    }

    public function managerReject(Request $request, Leave $leave)
    {
        $request->validateForm(['rejection_reason' => 'nullable|string|max:500']);
        abort_unless($leave->canManagerAct(Auth::user()), 403);
        $leave->managerReject(Auth::user(), $request->rejection_reason);
        if ($leave->user) {
            NotificationService::warning($leave->user, 'تم رفض طلب الإجازة', 'رفض مديرك المباشر طلب الإجازة', route('hr.leaves.show', $leave), 'عرض');
        }
        $this->notifyManagerOfRejection($leave);

        return back()->with('success', 'تم رفض الطلب');
    }

    /** صاحب الطلب: الموظف نفسه، أو مرؤوسه المباشر، أو غيرهما لمن يرى إجازات الجميع. */
    private function requester(?int $userId): User
    {
        $user = Auth::user();
        if (! $userId || $userId === (int) $user->id) {
            return $user;
        }
        $target = User::find($userId);
        abort_unless(($this->seesAllLeaves() && (int) $target?->tenant_id === (int) $user->tenant_id)
            || (int) $target?->manager_id === (int) $user->id, 403);

        return $target ?? abort(404);
    }

    private function seesAllLeaves(): bool
    {
        return Auth::user()->hasPermission('hr.leaves.view_all') || Auth::user()->isSuperAdmin();
    }

    private function notifyManagerOfRejection(Leave $leave): void
    {
        $manager = $leave->user?->manager;
        if ($manager && $manager->id !== Auth::id()) {
            NotificationService::warning($manager, 'تم رفض طلب إجازة', "رُفض طلب إجازة {$leave->user->name}", route('hr.leaves.show', $leave), 'عرض');
        }
    }

    private function managesRequester(Leave $leave): bool
    {
        return (int) $leave->user?->manager_id === (int) Auth::id();
    }

    private function notifyNext(Leave $leave): void
    {
        $leave->notifyNextApprover('hr.leaves.approve', 'طلب إجازة جديد', "طلب إجازة من {$leave->user?->name} بانتظار اعتمادك", route('hr.leaves.show', $leave));
    }

    /**
     * Approve a leave request
     */
    public function approve(Request $request, Leave $leave)
    {
        $this->authorize('hr.leaves.approve');
        // Check authorization
        abort_if(Auth::user()->isBarredFromOwnRequest($leave->user_id), 403, 'لا يمكنك اعتماد طلبك');

        $validator = validator_merged($request->all(), [
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            $leave->approve(Auth::id(), $request->admin_notes);
            $employee = User::find($leave->user_id);
            if ($employee) {
                NotificationService::success(
                    $employee,
                    'تمت الموافقة على طلب الإجازة',
                    'تمت الموافقة على طلب إجازتك من '.$leave->start_date->format('Y-m-d').' إلى '.$leave->end_date->format('Y-m-d'),
                    route('hr.leaves.show', $leave),
                    'عرض الطلب'
                );
            }
            // لمن يعتمد الإجازات فقط: الموظفون يملكون صلاحية العرض ولا يخصهم سبب إجازة زميلهم
            $employeeName = $employee ? $employee->name : __('موظف');
            NotificationService::notifyUsersWithPermission(
                'hr.leaves.approve',
                'success',
                'تمت الموافقة على طلب إجازة',
                $employeeName.' – من '.$leave->start_date->format('Y-m-d').' إلى '.$leave->end_date->format('Y-m-d'),
                route('hr.leaves.show', $leave),
                'عرض الطلب'
            );

            return back()->with('success', 'Leave request approved successfully');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Reject a leave request
     */
    public function reject(Request $request, Leave $leave)
    {
        $this->authorize('hr.leaves.approve');
        // Check authorization
        abort_if(Auth::user()->isBarredFromOwnRequest($leave->user_id), 403, 'لا يمكنك اعتماد طلبك');

        $validator = validator_merged($request->all(), [
            'rejection_reason' => 'nullable|string|max:1000',
            'admin_notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        try {
            $leave->reject(Auth::id(), $request->rejection_reason, $request->admin_notes);
            $employee = User::find($leave->user_id);
            if ($employee) {
                NotificationService::warning(
                    $employee,
                    'تم رفض طلب الإجازة',
                    'تم رفض طلب إجازتك. '.($request->rejection_reason ?: ''),
                    route('hr.leaves.show', $leave),
                    'عرض الطلب'
                );
            }
            $employeeName = $employee ? $employee->name : __('موظف');
            NotificationService::notifyUsersWithPermission(
                'hr.leaves.approve',
                'warning',
                'تم رفض طلب إجازة',
                $employeeName.($request->rejection_reason ? ' – '.$request->rejection_reason : ''),
                route('hr.leaves.show', $leave),
                'عرض الطلب',
                excludeUserId: Auth::id()
            );
            // صاحب صلاحية الاعتماد وصله الإشعار العام بالفعل
            if (! $leave->user?->manager?->hasPermission('hr.leaves.approve')) {
                $this->notifyManagerOfRejection($leave);
            }

            return back()->with('success', 'Leave request rejected');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Cancel a leave request
     */
    public function cancel(Leave $leave)
    {
        $user = Auth::user();
        if ($leave->user_id !== $user->id && ! $user->isSuperAdmin()) {
            $this->authorize('hr.leaves.edit');
        }

        if (! $leave->canBeCancelled()) {
            return back()->withErrors(['error' => 'This leave request cannot be cancelled']);
        }

        try {
            $leave->cancel();

            return back()->with('success', 'Leave request cancelled successfully');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Remove the specified leave request
     */
    public function destroy(Leave $leave)
    {
        $user = Auth::user();
        // Deleting someone else's leave requires hr.leaves.delete; own leave can be cancelled without it
        if ($leave->user_id !== $user->id && ! $user->isSuperAdmin()) {
            $this->authorize('hr.leaves.delete');
        }

        if ($leave->status === 'approved' && $leave->start_date->isPast()) {
            return back()->with('error', 'لا يمكن حذف طلب إجازة موافق عليه ومنتهٍ');
        }

        // If it was approved, we should restore balance before deleting
        // Or logic could just be soft delete. If soft delete, balance restoration might need manual handling
        // if not handled by model events.
        // Assuming deletion implies cancellation logic if active.
        if ($leave->status === 'approved') {
            $leave->restoreLeaveBalance();
        }

        $leave->cancelPendingChange();
        $leave->delete();

        return redirect()->route('hr.leaves.index')->with('success', 'Leave request deleted successfully');
    }

    /**
     * Get leave balance for a user
     */
    public function getBalance(Request $request): JsonResponse
    {
        $userId = $request->get('user_id', Auth::id());
        $year = $request->get('year', now()->year);

        $user = Auth::user();
        if ($userId != $user->id && ! $user->isSuperAdmin()) {
            $this->authorize('hr.leaves.view_all');
        }

        $balances = LeaveBalance::with('leaveType')
            ->where('user_id', $userId)
            ->where('year', $year)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $balances,
        ]);
    }

    /**
     * Initialize leave balances for a user
     */
    public function initializeBalances(Request $request): JsonResponse
    {
        $this->authorize('hr.leaves.edit');

        $validator = validator_merged($request->all(), [
            'user_id' => 'required|exists:users,id',
            'year' => 'required|integer|min:2020|max:2030',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $leaveTypes = LeaveType::active()->get();
        $initializedCount = 0;

        foreach ($leaveTypes as $leaveType) {
            LeaveBalance::initializeBalance($request->user_id, $leaveType->id, $request->year);
            $initializedCount++;
        }

        return response()->json([
            'success' => true,
            'message' => "Initialized {$initializedCount} leave balances",
            'data' => [
                'user_id' => $request->user_id,
                'year' => $request->year,
                'initialized_count' => $initializedCount,
            ],
        ]);
    }

    /**
     * Carry forward leave balances to next year
     */
    public function carryForward(Request $request): JsonResponse
    {
        $this->authorize('hr.leaves.edit');

        $validator = validator_merged($request->all(), [
            'user_id' => 'required|exists:users,id',
            'from_year' => 'required|integer|min:2020|max:2029',
            'to_year' => 'required|integer|min:2021|max:2030|gt:from_year',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $balances = LeaveBalance::where('user_id', $request->user_id)
            ->where('year', $request->from_year)
            ->get();

        $carriedForwardCount = 0;

        foreach ($balances as $balance) {
            if ($balance->leaveType->is_carry_forward && $balance->remaining > 0) {
                $balance->carryForwardToNextYear();
                $carriedForwardCount++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Carried forward {$carriedForwardCount} leave balances",
            'data' => [
                'user_id' => $request->user_id,
                'from_year' => $request->from_year,
                'to_year' => $request->to_year,
                'carried_forward_count' => $carriedForwardCount,
            ],
        ]);
    }

    /**
     * Get leave calendar data
     */
    public function calendar(Request $request): JsonResponse
    {
        $startDate = $request->get('start_date', now()->startOfMonth());
        $endDate = $request->get('end_date', now()->endOfMonth());

        $query = Leave::with(['user', 'leaveType'])
            ->where('status', 'approved')
            ->inDateRange($startDate, $endDate);

        // Filter by user if not admin
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.leaves.view_all') || $user->isSuperAdmin();

        if (! $canViewAll) {
            $query->where('user_id', Auth::id());
        }

        $leaves = $query->get();

        // Format for calendar
        $calendarData = $leaves->map(function ($leave) {
            return [
                'id' => $leave->id,
                'title' => $leave->user->name.' - '.$leave->leaveType->name,
                'start' => $leave->start_date->format('Y-m-d'),
                'end' => $leave->end_date->addDay()->format('Y-m-d'), // Full day events need +1 day
                'color' => $leave->leaveType->color ?? '#3788d8',
                'user' => $leave->user->name,
                'leave_type' => $leave->leaveType->name,
                'total_days' => $leave->total_days,
                'reason' => $leave->reason,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $calendarData,
        ]);
    }

    /**
     * Get leave statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $year = $request->get('year', now()->year);
        $userId = $request->get('user_id');

        $user = Auth::user();
        if ($userId && $userId != $user->id && ! $user->isSuperAdmin()) {
            $this->authorize('hr.leaves.view_all');
        }

        $query = Leave::whereYear('start_date', $year);

        if ($userId) {
            $query->where('user_id', $userId);
        } elseif (! $user->hasPermission('hr.leaves.view_all') && ! $user->isSuperAdmin()) {
            $query->where('user_id', Auth::id());
        }

        $totalRequests = $query->count();
        $approvedRequests = (clone $query)->where('status', 'approved')->count();
        $pendingRequests = (clone $query)->where('status', 'pending')->count();
        $rejectedRequests = (clone $query)->where('status', 'rejected')->count();
        $totalDaysTaken = (clone $query)->where('status', 'approved')->sum('total_days');

        return response()->json([
            'success' => true,
            'data' => [
                'year' => $year,
                'total_requests' => $totalRequests,
                'approved_requests' => $approvedRequests,
                'pending_requests' => $pendingRequests,
                'rejected_requests' => $rejectedRequests,
                'total_days_taken' => $totalDaysTaken,
                'approval_rate' => $totalRequests > 0 ? round(($approvedRequests / $totalRequests) * 100, 1) : 0,
            ],
        ]);
    }

    /**
     * Download leave attachment
     */
    public function downloadAttachment(Leave $leave): mixed
    {
        // Check authorization
        $user = Auth::user();
        $isAdmin = $user->isSuperAdminOrAdmin() ||
                   (method_exists($user, 'isAdmin') && $user->isAdmin());

        if (! $isAdmin && ! $user->hasRole('hr_manager') && $leave->user_id !== $user->id && ! $this->managesRequester($leave)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access',
            ], 403);
        }

        if (! $leave->attachment || ! Storage::disk('public')->exists($leave->attachment)) {
            return response()->json([
                'success' => false,
                'message' => 'Attachment not found',
            ], 404);
        }

        return Storage::disk('public')->download($leave->attachment);
    }

    public function bulkApprove(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, Leave::class, fn (Leave $leave) => $leave->canManagerAct(Auth::user())
            ? $this->managerApprove($leave)
            : $this->approve($request, $leave));
    }

    public function bulkReject(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, Leave::class, fn (Leave $leave) => $leave->canManagerAct(Auth::user())
            ? $this->managerReject($request, $leave)
            : $this->reject($request, $leave), done_label: 'تم رفض');
    }
}
