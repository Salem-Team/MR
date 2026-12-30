<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\User;
use App\Support\Exports\StructuredListExportResponder;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ShiftController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('hr.shifts.view');
        $query = Shift::query()->withCount('activeEmployees');

        if ($request->has('search') && $request->get('search') !== '') {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name_ar', 'like', "%{$search}%");
            });
        }

        if ($request->has('shift_type') && $request->get('shift_type') !== '') {
            $query->where('shift_type', $request->get('shift_type'));
        }

        if ($request->has('is_active') && $request->get('is_active') !== '') {
            $query->where('is_active', $request->get('is_active') === 'true');
        }

        $shifts = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();

        return Inertia::render('HR/Shifts/Index', [
            'shifts' => $shifts,
            'filters' => $request->only(['search', 'shift_type', 'is_active']),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('hr.shifts.export');

        return StructuredListExportResponder::respond(
            $request,
            'shifts',
            ['search', 'shift_type', 'is_active'],
            'تقرير الورديات',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(): InertiaResponse
    {
        $this->authorize('hr.shifts.create');

        return Inertia::render('HR/Shifts/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('hr.shifts.create');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'shift_type' => 'required|in:regular,night,flexible,split',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time' => 'required|date_format:H:i,H:i:s',
            'duration_minutes' => 'nullable|integer|min:0',
            'break_start_time' => 'nullable|date_format:H:i,H:i:s',
            'break_end_time' => 'nullable|date_format:H:i,H:i:s',
            'break_duration_minutes' => 'nullable|integer|min:0',
            'working_days' => 'nullable|array',
            'working_days.*' => 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'color' => 'nullable|string|max:7',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        // Auto-calculate duration if not provided
        if (! $validated['duration_minutes']) {
            $start = Carbon::parse($validated['start_time']);
            $end = Carbon::parse($validated['end_time']);

            // Handle overnight shifts
            if ($end->lessThan($start)) {
                $end->addDay();
            }

            $validated['duration_minutes'] = (int) round($start->diffInMinutes($end));
        }

        // Auto-calculate break duration if not provided
        if (! $validated['break_duration_minutes'] && $validated['break_start_time'] && $validated['break_end_time']) {
            $breakStart = Carbon::parse($validated['break_start_time']);
            $breakEnd = Carbon::parse($validated['break_end_time']);

            if ($breakEnd->lessThan($breakStart)) {
                $breakEnd->addDay();
            }

            $validated['break_duration_minutes'] = (int) round($breakStart->diffInMinutes($breakEnd));
        }

        $shift = Shift::create($validated);

        return redirect()
            ->route('hr.shifts.show', $shift)
            ->with('success', 'تم إنشاء الوردية بنجاح');
    }

    public function show(Shift $shift): InertiaResponse
    {
        $this->authorize('hr.shifts.view');
        $shift->load(['employees' => function ($query) {
            $query->withPivot('effective_from', 'effective_to', 'is_active')
                ->orderByPivot('effective_from', 'desc');
        }]);

        return Inertia::render('HR/Shifts/Show', [
            'shift' => [
                'id' => $shift->id,
                'name' => $shift->name,
                'name_ar' => $shift->name_ar,
                'shift_type' => $shift->shift_type,
                'start_time' => $shift->start_time,
                'end_time' => $shift->end_time,
                'duration_minutes' => $shift->duration_minutes,
                'break_start_time' => $shift->break_start_time,
                'break_end_time' => $shift->break_end_time,
                'break_duration_minutes' => $shift->break_duration_minutes,
                'working_days' => $shift->working_days,
                'color' => $shift->color,
                'description' => $shift->description,
                'is_active' => $shift->is_active,
                'total_working_hours' => $shift->total_working_hours,
                'formatted_time' => $shift->formatted_time,
                'formatted_working_days' => $shift->formatted_working_days,
                'active_employee_count' => $shift->active_employee_count,
                'can_be_deleted' => $shift->canBeDeleted(),
                // حامل إعدادات الموارد البشرية وحدها لا يرى سجلات الموظفين
                'employees' => ! auth()->user()->hasPermission('hr.shifts.view') && auth()->user()->hasPermission('hr.settings.manage') ? [] : $shift->employees,
                'created_at' => $shift->created_at,
            ],
        ]);
    }

    public function edit(Shift $shift): InertiaResponse
    {
        $this->authorize('hr.shifts.edit');

        return Inertia::render('HR/Shifts/Edit', [
            'shift' => $shift,
        ]);
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $this->authorize('hr.shifts.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'shift_type' => 'required|in:regular,night,flexible,split',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time' => 'required|date_format:H:i,H:i:s',
            'duration_minutes' => 'nullable|integer|min:0',
            'break_start_time' => 'nullable|date_format:H:i,H:i:s',
            'break_end_time' => 'nullable|date_format:H:i,H:i:s',
            'break_duration_minutes' => 'nullable|integer|min:0',
            'working_days' => 'nullable|array',
            'working_days.*' => 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'color' => 'nullable|string|max:7',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        // Auto-calculate duration if not provided
        if (! $validated['duration_minutes']) {
            $validated['duration_minutes'] = $shift->calculateDurationMinutes();
        }

        // Auto-calculate break duration if not provided
        if (! $validated['break_duration_minutes'] && $validated['break_start_time'] && $validated['break_end_time']) {
            $validated['break_duration_minutes'] = $shift->calculateBreakDurationMinutes();
        }

        $shift->update($validated);

        return redirect()
            ->route('hr.shifts.show', $shift)
            ->with('success', 'تم تحديث الوردية بنجاح');
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        $this->authorize('hr.shifts.delete');
        // Check if shift can be deleted
        if (! $shift->canBeDeleted()) {
            return redirect()
                ->route('hr.shifts.show', $shift)
                ->with('error', 'لا يمكن حذف الوردية لوجود موظفين مُعينين عليها');
        }

        $shift->delete();

        return redirect()
            ->route('hr.shifts.index')
            ->with('success', 'تم حذف الوردية بنجاح');
    }

    /**
     * Assign employee to shift
     */
    public function assignEmployee(Request $request, Shift $shift): JsonResponse
    {
        $this->authorize('hr.shifts.edit');
        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after:effective_from',
        ]);

        $user = User::findOrFail($validated['user_id']);

        $from = Carbon::parse($validated['effective_from'])->toDateString();
        $to = $validated['effective_to'] ?? null;

        // تعيين يبدأ في نفس التاريخ أو بعده تعارض؛ الأقدم منه يُغلق ليحتفظ الحضور السابق بورديته
        $overlapping = EmployeeShift::where('user_id', $user->id)
            ->where('is_active', true)
            ->whereDate('effective_from', '>=', $from)
            ->when($to, fn ($q) => $q->whereDate('effective_from', '<=', $to))
            ->exists();

        if ($overlapping) {
            throw ValidationException::withMessages([
                'effective_from' => 'الموظف لديه وردية أخرى في هذه الفترة',
            ]);
        }

        EmployeeShift::where('user_id', $user->id)
            ->where('is_active', true)
            ->whereDate('effective_from', '<', $from)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            ->update(['effective_to' => Carbon::parse($from)->subDay()->toDateString()]);

        // Create new assignment
        $assignment = EmployeeShift::create([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'effective_from' => $validated['effective_from'],
            'effective_to' => $to,
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'تم تعيين الموظف للوردية بنجاح',
            'assignment' => $assignment->load(['user', 'shift']),
        ]);
    }

    /**
     * Remove employee from shift
     */
    public function removeEmployee(Request $request, Shift $shift): JsonResponse
    {
        $this->authorize('hr.shifts.edit');
        $validated = $request->validateForm([
            'user_id' => 'required|exists:users,id',
            'end_date' => 'nullable|date',
        ]);

        $assignment = EmployeeShift::where('shift_id', $shift->id)
            ->where('user_id', $validated['user_id'])
            ->where('is_active', true)
            ->first();

        if (! $assignment) {
            return response()->json([
                'message' => 'الموظف غير مُعين لهذه الوردية',
            ], 404);
        }

        // Set end date and deactivate
        $assignment->update([
            'effective_to' => $validated['end_date'] ?? now()->toDateString(),
            'is_active' => false,
        ]);

        return response()->json([
            'message' => 'تم إلغاء تعيين الموظف من الوردية بنجاح',
        ]);
    }

    /**
     * Get available employees for shift assignment
     */
    public function getAvailableEmployees(Shift $shift): JsonResponse
    {
        $employees = User::whereIn('role', ['admin', 'employee', 'staff'])
            ->where('status', 'active')
            ->whereDoesntHave('shifts', function ($query) {
                $query->wherePivot('is_active', true);
            })
            ->select('id', 'name', 'email', 'employee_code')
            ->get();

        return response()->json($employees);
    }

    /**
     * Get shift assignments for a specific date range
     */
    public function getAssignments(Request $request, Shift $shift): JsonResponse
    {
        $validated = $request->validateForm([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $query = $shift->employeeShifts()->with('user');

        if ($validated['start_date']) {
            $query->overlapping(
                Carbon::parse($validated['start_date']),
                $validated['end_date'] ? Carbon::parse($validated['end_date']) : null
            );
        }

        $assignments = $query->get();

        return response()->json($assignments);
    }

    /**
     * Update shift assignment
     */
    public function updateAssignment(Request $request, Shift $shift, EmployeeShift $assignment): JsonResponse
    {
        $validated = $request->validateForm([
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after:effective_from',
            'is_active' => 'boolean',
        ]);

        // Check for overlapping assignments (excluding current assignment)
        if ($validated['is_active'] ?? $assignment->is_active) {
            $overlapping = EmployeeShift::where('user_id', $assignment->user_id)
                ->where('id', '!=', $assignment->id)
                ->where('is_active', true)
                ->overlapping(
                    Carbon::parse($validated['effective_from']),
                    $validated['effective_to'] ? Carbon::parse($validated['effective_to']) : null
                )
                ->exists();

            if ($overlapping) {
                throw ValidationException::withMessages([
                    'effective_from' => 'الموظف لديه وردية أخرى في هذه الفترة',
                ]);
            }
        }

        $assignment->update($validated);

        return response()->json([
            'message' => 'تم تحديث تعيين الوردية بنجاح',
            'assignment' => $assignment->load(['user', 'shift']),
        ]);
    }

    /**
     * Get shift statistics
     */
    public function getStatistics(Shift $shift): JsonResponse
    {
        $stats = [
            'total_employees' => $shift->employees()->count(),
            'active_employees' => $shift->activeEmployees()->count(),
            'total_working_hours' => $shift->total_working_hours,
            'shift_type' => $shift->shift_type,
            'is_overnight' => $shift->isOvernightShift(),
            'working_days_count' => count($shift->working_days ?? []),
        ];

        return response()->json($stats);
    }
}
