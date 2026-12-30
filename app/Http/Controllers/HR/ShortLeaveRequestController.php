<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\ShortLeaveRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ShortLeaveRequestController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    /**
     * Display a listing of short leave requests
     */
    public function index(Request $request): Response
    {
        $query = ShortLeaveRequest::with(['user', 'hrReviewer', 'adminReviewer'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $this->authorize('hr.short_leave.view');
        $user = Auth::user();
        $canApprove = $user->hasPermission('hr.short_leave.approve') || $user->isSuperAdmin();
        $canViewAll = $user->hasPermission('hr.short_leave.view_all') || $canApprove;

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        // Search by reason or user name
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $requests = $query->paginate(15);

        return Inertia::render('HR/ShortLeaveRequests/Index', [
            'requests' => $requests,
            'filters' => $request->only(['status', 'user_id', 'date_from', 'date_to', 'search']),
            'canApprove' => $canApprove,
            'canViewAll' => $canViewAll,
            'employees' => ($canViewAll)
                ? \App\Models\User::where('status', 'active')->get(['id', 'name', 'employee_code'])
                : [],
        ]);
    }

    /**
     * Show the form for creating a new short leave request
     */
    public function create(): Response
    {
        $this->authorize('hr.short_leave.view');

        return Inertia::render('HR/ShortLeaveRequests/Create');
    }

    /**
     * Store a newly created short leave request
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.short_leave.view');

        // VSelect / FormData قد يصل كمصفوفة أو سلسلة بيضاء — نضبط قبل Rule::in
        $typeRaw = $request->input('type');
        if (is_array($typeRaw)) {
            $request->merge(['type' => isset($typeRaw['value']) ? (string) $typeRaw['value'] : null]);
        } elseif (is_string($typeRaw)) {
            $request->merge(['type' => trim($typeRaw)]);
        }

        $validated = $request->validateForm([
            'date' => 'required|date|after_or_equal:today',
            'type' => ['required', Rule::in(['half_day', 'early_leave', 'late_arrival', 'other'])],
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'duration_minutes' => 'nullable|integer|min:1|max:480', // Max 8 hours
            'reason' => 'required|string|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        // Handle file upload
        if ($request->hasFile('attachment')) {
            $validated['attachment'] = $request->file('attachment')->store('short-leave-attachments', 'public');
        }

        $validated['user_id'] = Auth::id();

        ShortLeaveRequest::create($validated);

        return redirect()->route('hr.short-leave-requests.index')
            ->with('success', 'Short leave request submitted successfully. It will be reviewed by HR.');
    }

    /**
     * Display the specified short leave request
     */
    public function show(ShortLeaveRequest $shortLeaveRequest): Response
    {
        $shortLeaveRequest->load(['user', 'hrReviewer', 'adminReviewer', 'approvals.approver']);

        // Check if user can view this request
        $user = Auth::user();
        $canApprove = $user->hasPermission('hr.short_leave.approve') || $user->isSuperAdmin();
        $canViewAll = $user->hasPermission('hr.short_leave.view_all') || $canApprove;

        if (! $canViewAll && $shortLeaveRequest->user_id !== $user->id) {
            abort(403, 'Unauthorized to view this request.');
        }

        return Inertia::render('HR/ShortLeaveRequests/Show', [
            'request' => $shortLeaveRequest,
            'canApprove' => $canApprove,
        ]);
    }

    /**
     * Show the form for editing the specified short leave request
     */
    public function edit(ShortLeaveRequest $shortLeaveRequest): Response
    {
        $this->authorize('hr.short_leave.view');

        // Only allow editing if request is still pending and user owns it
        if ($shortLeaveRequest->user_id !== Auth::id() || $shortLeaveRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot edit this request.');
        }

        return Inertia::render('HR/ShortLeaveRequests/Edit', [
            'request' => $shortLeaveRequest,
        ]);
    }

    /**
     * Update the specified short leave request
     */
    public function update(Request $request, ShortLeaveRequest $shortLeaveRequest): RedirectResponse
    {
        $this->authorize('hr.short_leave.view');

        // Only allow editing if request is still pending and user owns it
        if ($shortLeaveRequest->user_id !== Auth::id() || $shortLeaveRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot edit this request.');
        }

        $typeRaw = $request->input('type');
        if (is_array($typeRaw)) {
            $request->merge(['type' => isset($typeRaw['value']) ? (string) $typeRaw['value'] : null]);
        } elseif (is_string($typeRaw)) {
            $request->merge(['type' => trim($typeRaw)]);
        }

        $validated = $request->validateForm([
            'date' => 'required|date|after_or_equal:today',
            'type' => ['required', Rule::in(['half_day', 'early_leave', 'late_arrival', 'other'])],
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i|after:start_time',
            'duration_minutes' => 'nullable|integer|min:1|max:480',
            'reason' => 'required|string|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        // Handle file upload
        if ($request->hasFile('attachment')) {
            // Delete old attachment if exists
            if ($shortLeaveRequest->attachment) {
                Storage::disk('public')->delete($shortLeaveRequest->attachment);
            }
            $validated['attachment'] = $request->file('attachment')->store('short-leave-attachments', 'public');
        }

        $shortLeaveRequest->update($validated);

        return redirect()->route('hr.short-leave-requests.show', $shortLeaveRequest)
            ->with('success', 'Short leave request updated successfully.');
    }

    /**
     * Remove the specified short leave request
     */
    public function destroy(ShortLeaveRequest $shortLeaveRequest): RedirectResponse
    {
        // Only allow deletion if request is still pending and user owns it
        if ($shortLeaveRequest->user_id !== Auth::id() || $shortLeaveRequest->status !== 'pending_hr_review') {
            abort(403, 'Cannot delete this request.');
        }

        // Delete attachment if exists
        if ($shortLeaveRequest->attachment) {
            Storage::disk('public')->delete($shortLeaveRequest->attachment);
        }

        $shortLeaveRequest->delete();

        return redirect()->route('hr.short-leave-requests.index')
            ->with('success', 'Short leave request deleted successfully.');
    }

    /**
     * Approve request by HR
     */
    public function approveByHR(Request $request, ShortLeaveRequest $shortLeaveRequest): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        if (! $shortLeaveRequest->canBeApprovedByHR()) {
            return response()->json(['error' => 'Request cannot be approved at this stage.'], 400);
        }

        $validated = $request->validateForm([
            'notes' => 'nullable|string|max:1000',
        ]);

        $shortLeaveRequest->approveByHR(Auth::user(), $validated['notes'] ?? null);

        return response()->json([
            'message' => 'Request approved by HR. Forwarded to Admin for final approval.',
            'status' => $shortLeaveRequest->fresh()->status,
        ]);
    }

    /**
     * Reject request by HR
     */
    public function rejectByHR(Request $request, ShortLeaveRequest $shortLeaveRequest): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        if (! $shortLeaveRequest->canBeApprovedByHR()) {
            return response()->json(['error' => 'Request cannot be rejected at this stage.'], 400);
        }

        $validated = $request->validateForm([
            'reason' => 'required|string|max:1000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $shortLeaveRequest->rejectByHR(Auth::user(), $validated['reason'], $validated['notes'] ?? null);

        return response()->json([
            'message' => 'Request rejected by HR.',
            'status' => $shortLeaveRequest->fresh()->status,
        ]);
    }

    /**
     * Approve request by Admin
     */
    public function approveByAdmin(Request $request, ShortLeaveRequest $shortLeaveRequest): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        if (! $shortLeaveRequest->canBeApprovedByAdmin()) {
            return response()->json(['error' => 'Request cannot be approved at this stage.'], 400);
        }

        $validated = $request->validateForm([
            'notes' => 'nullable|string|max:1000',
        ]);

        $shortLeaveRequest->approveByAdmin(Auth::user(), $validated['notes'] ?? null);

        return response()->json([
            'message' => 'Request approved by Admin. Employee will be notified.',
            'status' => $shortLeaveRequest->fresh()->status,
        ]);
    }

    /**
     * Reject request by Admin
     */
    public function rejectByAdmin(Request $request, ShortLeaveRequest $shortLeaveRequest): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        if (! $shortLeaveRequest->canBeApprovedByAdmin()) {
            return response()->json(['error' => 'Request cannot be rejected at this stage.'], 400);
        }

        $validated = $request->validateForm([
            'reason' => 'required|string|max:1000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $shortLeaveRequest->rejectByAdmin(Auth::user(), $validated['reason'], $validated['notes'] ?? null);

        return response()->json([
            'message' => 'Request rejected by Admin.',
            'status' => $shortLeaveRequest->fresh()->status,
        ]);
    }

    /**
     * Get pending requests for HR review
     */
    public function pendingHRReview(): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        $requests = ShortLeaveRequest::with(['user'])
            ->pendingHRReview()
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($requests);
    }

    /**
     * Get pending requests for Admin review
     */
    public function pendingAdminReview(): JsonResponse
    {
        $this->authorize('hr.short_leave.approve');

        $requests = ShortLeaveRequest::with(['user', 'hrReviewer'])
            ->pendingAdminReview()
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($requests);
    }

    public function bulkApprove(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $this->bulkApproveEach($request, ShortLeaveRequest::class, fn (ShortLeaveRequest $row) => $row->canBeApprovedByHR()
            ? $this->approveByHR($request, $row)
            : $this->approveByAdmin($request, $row));
    }

    public function bulkReject(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->merge(['reason' => $request->input('rejection_reason')]);

        return $this->bulkApproveEach($request, ShortLeaveRequest::class, fn (ShortLeaveRequest $row) => $row->canBeApprovedByHR()
            ? $this->rejectByHR($request, $row)
            : $this->rejectByAdmin($request, $row), done_label: 'تم رفض');
    }
}
