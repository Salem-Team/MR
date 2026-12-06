<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\PermissionRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PermissionRequestController extends Controller
{
    /**
     * Display permission requests dashboard
     */
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.permission_requests.view');

        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.permission_requests.view_all')
            || $user->hasPermission('hr.permission_requests.approve')
            || $user->isSuperAdmin();

        // Build query
        $queryBuilder = PermissionRequest::with(['user:id,name,employee_code', 'approver:id,name'])
            ->orderByDesc('created_at');

        // Filter by user permissions
        if (! $canViewAll) {
            $queryBuilder->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $queryBuilder->where('user_id', $request->user_id);
        }

        // Apply filters
        if ($request->filled('status')) {
            $queryBuilder->where('status', $request->status);
        }

        if ($request->filled('type')) {
            $queryBuilder->where('type', $request->type);
        }

        if ($request->filled('start_date')) {
            $queryBuilder->whereDate('start_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $queryBuilder->whereDate('end_date', '<=', $request->end_date);
        }

        // Pagination (capped by performance.max_per_page)
        $perPage = $request->input('per_page', 15);
        $maxPerPage = (int) config('performance.max_per_page', 100);
        if ($perPage == -1 || $perPage === '-1') {
            $count = $queryBuilder->count();
            $perPage = min($count ?: 1, $maxPerPage);
        } else {
            $perPage = $this->perPage($request, 15);
        }

        $requests = $queryBuilder->paginate($perPage);

        // Get statistics
        $statsCounts = PermissionRequest::query()
            ->when(! $canViewAll, fn ($q) => $q->where('user_id', $user->id))
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $stats = [
            'total' => array_sum($statsCounts),
            'pending' => $statsCounts['pending'] ?? 0,
            'approved' => $statsCounts['approved'] ?? 0,
            'rejected' => $statsCounts['rejected'] ?? 0,
        ];

        return Inertia::render('HR/PermissionRequests/Index', [
            'requests' => $requests,
            'stats' => $stats,
            'requestTypes' => PermissionRequest::getRequestTypes(),
            'employees' => ($canViewAll)
                ? User::where('status', 'active')->get(['id', 'name', 'employee_code'])
                : [],
            'filters' => $request->only(['user_id', 'status', 'type', 'start_date', 'end_date']),
            'canManageAll' => $canViewAll,
        ]);
    }

    /**
     * Show permission request creation form
     */
    public function create(): InertiaResponse
    {
        $this->authorize('hr.permission_requests.view');

        return Inertia::render('HR/PermissionRequests/Create', [
            'requestTypes' => PermissionRequest::getRequestTypes(),
        ]);
    }

    /**
     * Store new permission request
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.permission_requests.view');

        $request->validateForm([
            'type' => 'required|in:'.implode(',', array_keys(PermissionRequest::getRequestTypes())),
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'start_date' => 'nullable|date|after_or_equal:today',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120', // 5MB max
        ]);

        DB::beginTransaction();
        try {
            $requestData = $request->only([
                'type', 'title', 'description', 'start_date', 'end_date',
                'start_time', 'end_time',
            ]);

            $requestData['user_id'] = Auth::id();
            $requestData['status'] = PermissionRequest::STATUS_PENDING;

            // Handle file attachment
            if ($request->hasFile('attachment')) {
                $file = $request->file('attachment');
                $path = $file->store('hr/permission-requests', 'public');
                $requestData['attachment'] = $path;
            }

            $permissionRequest = PermissionRequest::create($requestData);

            DB::commit();

            return redirect()->route('hr.permission-requests.index')
                ->with('success', 'تم تقديم طلب الإذن بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في تقديم طلب الإذن: '.$e->getMessage());
        }
    }

    /**
     * Display specific permission request
     */
    public function show(PermissionRequest $permissionRequest): InertiaResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.permission_requests.view_all')
            || $user->hasPermission('hr.permission_requests.approve')
            || $user->isSuperAdmin();

        if (! $canViewAll && $permissionRequest->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this permission request');
        }

        $permissionRequest->load(['user.department', 'approver']);
        $permissionRequest->type_label = PermissionRequest::getRequestTypes()[$permissionRequest->type] ?? $permissionRequest->type;
        $permissionRequest->attachment_url = $permissionRequest->attachment_url;
        $permissionRequest->is_image = $permissionRequest->attachment && in_array(strtolower(pathinfo($permissionRequest->attachment, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg']);

        return Inertia::render('HR/PermissionRequests/Show', [
            'request' => $permissionRequest,
            'canManage' => $canViewAll,
        ]);
    }

    /**
     * Show permission request edit form
     */
    public function edit(PermissionRequest $permissionRequest): InertiaResponse
    {
        $user = Auth::user();

        // Only the requester can edit pending requests
        if ($permissionRequest->user_id !== $user->id || $permissionRequest->status !== PermissionRequest::STATUS_PENDING) {
            abort(403, 'Cannot edit this permission request');
        }

        return Inertia::render('HR/PermissionRequests/Edit', [
            'request' => $permissionRequest,
            'requestTypes' => PermissionRequest::getRequestTypes(),
        ]);
    }

    /**
     * Update permission request
     */
    public function update(Request $request, PermissionRequest $permissionRequest): RedirectResponse
    {
        $user = Auth::user();

        // Only the requester can edit pending requests
        if ($permissionRequest->user_id !== $user->id || $permissionRequest->status !== PermissionRequest::STATUS_PENDING) {
            return redirect()->back()->with('error', 'لا يمكن تعديل هذا الطلب');
        }

        $request->validateForm([
            'type' => 'required|in:'.implode(',', array_keys(PermissionRequest::getRequestTypes())),
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'start_date' => 'nullable|date|after_or_equal:today',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
        ]);

        DB::beginTransaction();
        try {
            $updateData = $request->only([
                'type', 'title', 'description', 'start_date', 'end_date',
                'start_time', 'end_time',
            ]);

            // Handle file attachment
            if ($request->hasFile('attachment')) {
                // Delete old attachment if exists
                if ($permissionRequest->attachment) {
                    Storage::disk('public')->delete($permissionRequest->attachment);
                }

                $file = $request->file('attachment');
                $path = $file->store('hr/permission-requests', 'public');
                $updateData['attachment'] = $path;
            }

            $permissionRequest->update($updateData);

            DB::commit();

            return redirect()->route('hr.permission-requests.show', $permissionRequest->id)
                ->with('success', 'تم تحديث الطلب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في تحديث الطلب');
        }
    }

    /**
     * Delete permission request
     */
    public function destroy(PermissionRequest $permissionRequest): RedirectResponse
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.permission_requests.view_all')
            || $user->hasPermission('hr.permission_requests.approve')
            || $user->isSuperAdmin();

        if (! ($canViewAll || ($permissionRequest->user_id === $user->id && $permissionRequest->status === PermissionRequest::STATUS_PENDING))) {
            return redirect()->back()->with('error', 'لا يمكن حذف هذا الطلب');
        }

        DB::beginTransaction();
        try {
            // Delete attachment file if exists
            if ($permissionRequest->attachment) {
                Storage::disk('public')->delete($permissionRequest->attachment);
            }

            $permissionRequest->delete();

            DB::commit();

            return redirect()->route('hr.permission-requests.index')
                ->with('success', 'تم حذف الطلب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في حذف الطلب');
        }
    }

    /**
     * Approve permission request
     */
    public function approve(Request $request, PermissionRequest $permissionRequest): RedirectResponse
    {
        $this->authorize('hr.permission_requests.approve');

        $request->validateForm([
            'admin_notes' => 'nullable|string|max:500',
        ]);

        if (! $permissionRequest->canBeApproved()) {
            return redirect()->back()->with('error', 'لا يمكن الموافقة على هذا الطلب');
        }

        DB::beginTransaction();
        try {
            $permissionRequest->approve(Auth::id(), $request->admin_notes);

            DB::commit();

            return redirect()->back()->with('success', 'تمت الموافقة على الطلب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في الموافقة على الطلب');
        }
    }

    /**
     * Reject permission request
     */
    public function reject(Request $request, PermissionRequest $permissionRequest): RedirectResponse
    {
        $this->authorize('hr.permission_requests.approve');

        $request->validateForm([
            'rejection_reason' => 'nullable|string|max:500',
            'admin_notes' => 'nullable|string|max:500',
        ]);

        if (! $permissionRequest->canBeRejected()) {
            return redirect()->back()->with('error', 'لا يمكن رفض هذا الطلب');
        }

        DB::beginTransaction();
        try {
            $permissionRequest->reject(Auth::id(), $request->rejection_reason, $request->admin_notes);

            DB::commit();

            return redirect()->back()->with('success', 'تم رفض الطلب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في رفض الطلب');
        }
    }

    /**
     * Cancel permission request
     */
    public function cancel(PermissionRequest $permissionRequest): RedirectResponse
    {
        $user = Auth::user();

        // Only the requester can cancel their own requests
        if ($permissionRequest->user_id !== $user->id) {
            return redirect()->back()->with('error', 'لا يمكنك إلغاء هذا الطلب');
        }

        if (! $permissionRequest->canBeCancelled()) {
            return redirect()->back()->with('error', 'لا يمكن إلغاء هذا الطلب');
        }

        DB::beginTransaction();
        try {
            $permissionRequest->cancel();

            DB::commit();

            return redirect()->back()->with('success', 'تم إلغاء الطلب بنجاح');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في إلغاء الطلب');
        }
    }

    /**
     * Get permission request statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $request->validateForm([
            'year' => 'nullable|integer|min:2020|max:2030',
            'month' => 'nullable|integer|min:1|max:12',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $year = $request->get('year', now()->year);
        $month = $request->get('month');
        $userId = $request->get('user_id');

        $user = Auth::user();

        // Role-based access control
        $canViewAll = $user->hasPermission('hr.permission_requests.view_all')
            || $user->hasPermission('hr.permission_requests.approve')
            || $user->isSuperAdmin();

        if (! $canViewAll) {
            $userId = $user->id; // Force to own requests only
        }

        $statistics = PermissionRequest::getStatistics($year, $month, $userId);

        return response()->json([
            'success' => true,
            'data' => array_merge($statistics, [
                'year' => $year,
                'month' => $month,
                'user_id' => $userId,
            ]),
        ]);
    }

    /**
     * Get pending requests for dashboard
     */
    public function pending(Request $request): JsonResponse
    {
        $this->authorize('hr.permission_requests.approve');

        $limit = $request->get('limit', 10);

        $pendingRequests = PermissionRequest::pending()
            ->with(['user:id,name,employee_code'])
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->map(function ($request) {
                return $request->getSummary();
            });

        return response()->json([
            'success' => true,
            'data' => $pendingRequests,
        ]);
    }

    /**
     * Download attachment
     */
    public function downloadAttachment(PermissionRequest $permissionRequest)
    {
        $user = Auth::user();
        $canViewAll = $user->hasPermission('hr.permission_requests.view_all')
            || $user->hasPermission('hr.permission_requests.approve')
            || $user->isSuperAdmin();

        if (! $canViewAll && $permissionRequest->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this attachment');
        }

        if (! $permissionRequest->hasAttachment()) {
            abort(404, 'Attachment not found');
        }

        $fileName = 'permission_request_'.$permissionRequest->id.'_attachment.'.
                   pathinfo($permissionRequest->attachment, PATHINFO_EXTENSION);

        return Storage::disk('public')->download($permissionRequest->attachment, $fileName);
    }

    /**
     * Bulk approve requests
     */
    public function bulkApprove(Request $request): RedirectResponse
    {
        $this->authorize('hr.permission_requests.approve');

        $request->validateForm([
            'request_ids' => 'required|array',
            'request_ids.*' => 'exists:permission_requests,id',
            'admin_notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $requests = PermissionRequest::whereIn('id', $request->request_ids)
                ->where('status', PermissionRequest::STATUS_PENDING)
                ->get();

            $approvedCount = 0;
            foreach ($requests as $permissionRequest) {
                if ($permissionRequest->approve(Auth::id(), $request->admin_notes)) {
                    $approvedCount++;
                }
            }

            DB::commit();

            return redirect()->back()->with('success', "تمت الموافقة على {$approvedCount} طلب بنجاح");
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'فشل في الموافقة الجماعية');
        }
    }

    /**
     * Get request types
     */
    public function types(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => PermissionRequest::getRequestTypes(),
        ]);
    }
}
