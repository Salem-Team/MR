<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\Timesheet;
use App\Models\User;
use App\Support\Exports\StructuredListExportResponder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TimesheetController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('work.timesheets.view');
        $user = auth()->user();

        $query = Timesheet::with(['user', 'project', 'task'])->visibleTo($user);

        if ($request->has('status') && $request->get('status') !== '') {
            $query->where('status', $request->get('status'));
        }

        $timesheets = $query->latest('date')->paginate($this->perPage($request, 15))->withQueryString();

        $stats = [
            'total' => Timesheet::visibleTo($user)->count(),
            'pending' => Timesheet::visibleTo($user)->where('status', 'pending')->count(),
            'approved' => Timesheet::visibleTo($user)->where('status', 'approved')->count(),
            'delayed' => Timesheet::visibleTo($user)->where('is_delayed', true)->count(),
        ];

        return Inertia::render('Work/Timesheets/Index', [
            'timesheets' => $timesheets,
            'stats' => $stats,
            'filters' => $request->only(['status']),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('work.timesheets.export');
        $user = auth()->user();

        $params = $request->only(['status', 'user_id']);
        if (! $user->isSuperAdminOrAdmin()) {
            $params['user_id'] = (string) $user->id;
        }

        return StructuredListExportResponder::respondUsingParams(
            $request,
            'timesheets',
            $params,
            'تقرير سجلات الوقت',
            'جاري إعداد تقرير سجلات الوقت PDF؛ ستتلقى إشعاراً عند الانتهاء مع رابط التحميل.',
        );
    }

    public function create(): InertiaResponse
    {
        $this->authorize('work.timesheets.create');
        $user = auth()->user();
        $projects = Project::select('id', 'name', 'code')->get();
        $tasks = Task::select('id', 'name', 'project_id')->get();
        $users = User::select('id', 'name', 'email')->orderBy('name')->get();
        $canAssign = $this->canAssign($user);

        return Inertia::render('Work/Timesheets/Create', [
            'projects' => $projects,
            'tasks' => $tasks,
            'users' => $users,
            'canAssign' => $canAssign,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('work.timesheets.create');
        $user = auth()->user();
        $canAssign = $this->canAssign($user);

        $validated = $request->validateForm([
            'user_id' => $canAssign ? 'nullable|exists:users,id' : 'nullable',
            'project_id' => 'nullable|exists:projects,id',
            'task_id' => 'nullable|exists:tasks,id',
            'date' => 'required|date',
            'due_date' => 'nullable|date',
            'start_time' => 'nullable|required_with:end_time|required_without:hours',
            'end_time' => 'nullable',
            'hours' => 'nullable|required_without:end_time|numeric|min:0|max:24',
            'description' => 'nullable|string',
            'progress_percentage' => 'nullable|integer|min:0|max:100',
            'status' => 'required|in:draft,pending',
            'is_delayed' => 'nullable|boolean',
            'delay_notes' => 'nullable|string|max:1000',
        ]);

        $validated['user_id'] = ($canAssign && $request->filled('user_id')) ? (int) $request->user_id : $user->id;
        $validated['is_delayed'] = (bool) ($validated['is_delayed'] ?? false);
        $validated['hours'] ??= 0;

        Timesheet::create($validated);

        return redirect()
            ->route('work.timesheet.index')
            ->with('success', 'تم إنشاء سجل الوقت بنجاح');
    }

    public function show(Timesheet $timesheet): InertiaResponse
    {
        $this->authorize('work.timesheets.view');
        $this->ensureVisible($timesheet);
        $timesheet->load(['user', 'project', 'task', 'approver']);

        return Inertia::render('Work/Timesheets/Show', [
            'timesheet' => [
                'id' => $timesheet->id,
                'user' => $timesheet->user ? ['id' => $timesheet->user->id, 'name' => $timesheet->user->name] : null,
                'project' => $timesheet->project ? ['id' => $timesheet->project->id, 'name' => $timesheet->project->name] : null,
                'task' => $timesheet->task ? ['id' => $timesheet->task->id, 'name' => $timesheet->task->name] : null,
                // أيام بلا وقت: نموذج التعديل يعيدها للحفظ كما وصلته
                'date' => $timesheet->date?->format('Y-m-d'),
                'due_date' => $timesheet->due_date?->format('Y-m-d'),
                'start_time' => $timesheet->start_time?->format('H:i'),
                'end_time' => $timesheet->end_time?->format('H:i'),
                'hours' => $timesheet->hours,
                'description' => $timesheet->description,
                'progress_percentage' => $timesheet->progress_percentage,
                'status' => $timesheet->status,
                'is_delayed' => (bool) $timesheet->is_delayed,
                'delay_notes' => $timesheet->delay_notes,
                'approver' => $timesheet->approver ? ['id' => $timesheet->approver->id, 'name' => $timesheet->approver->name] : null,
                'approved_at' => $timesheet->approved_at,
                'created_at' => $timesheet->created_at,
                'updated_at' => $timesheet->updated_at,
            ],
            'canApprove' => $timesheet->status === 'pending' && $timesheet->canBeApprovedBy(auth()->user()),
        ]);
    }

    public function edit(Timesheet $timesheet): InertiaResponse
    {
        $this->authorize('work.timesheets.edit');
        $this->ensureVisible($timesheet);
        $user = auth()->user();
        $projects = Project::select('id', 'name', 'code')->get();
        $tasks = Task::select('id', 'name', 'project_id')->get();
        $users = User::select('id', 'name', 'email')->orderBy('name')->get();
        $canAssign = $this->canAssign($user);

        return Inertia::render('Work/Timesheets/Edit', [
            'timesheet' => [
                'id' => $timesheet->id,
                'user_id' => $timesheet->user_id,
                'project_id' => $timesheet->project_id,
                'task_id' => $timesheet->task_id,
                // أيام بلا وقت: نموذج التعديل يعيدها للحفظ كما وصلته
                'date' => $timesheet->date?->format('Y-m-d'),
                'due_date' => $timesheet->due_date?->format('Y-m-d'),
                'start_time' => $timesheet->start_time?->format('H:i'),
                'end_time' => $timesheet->end_time?->format('H:i'),
                'hours' => $timesheet->hours,
                'description' => $timesheet->description,
                'progress_percentage' => $timesheet->progress_percentage,
                'status' => $timesheet->status,
                'is_delayed' => (bool) $timesheet->is_delayed,
                'delay_notes' => $timesheet->delay_notes,
            ],
            'projects' => $projects,
            'tasks' => $tasks,
            'users' => $users,
            'canAssign' => $canAssign,
        ]);
    }

    public function update(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $this->authorize('work.timesheets.edit');
        $this->ensureVisible($timesheet);
        $user = auth()->user();
        $canAssign = $this->canAssign($user);

        $validated = $request->validateForm([
            'user_id' => $canAssign ? 'nullable|exists:users,id' : 'nullable',
            'project_id' => 'nullable|exists:projects,id',
            'task_id' => 'nullable|exists:tasks,id',
            'date' => 'required|date',
            'due_date' => 'nullable|date',
            'start_time' => 'nullable|required_with:end_time|required_without:hours',
            'end_time' => 'nullable',
            'hours' => 'nullable|required_without:end_time|numeric|min:0|max:24',
            'description' => 'nullable|string',
            'progress_percentage' => 'nullable|integer|min:0|max:100',
            'status' => 'required|in:draft,pending',
            'is_delayed' => 'nullable|boolean',
            'delay_notes' => 'nullable|string|max:1000',
        ]);

        if ($canAssign && $request->filled('user_id')) {
            $validated['user_id'] = (int) $request->user_id;
        } elseif (! $canAssign) {
            unset($validated['user_id']);
        } else {
            unset($validated['user_id']);
        }
        $validated['is_delayed'] = (bool) ($validated['is_delayed'] ?? false);
        $validated['hours'] ??= 0;

        if ($error = $this->lockedError($timesheet)) {
            return back()->with('error', $error);
        }
        // أي تعديل يعيد السجل للاعتماد
        $timesheet->update($validated + ['approved_by' => null, 'approved_at' => null]);

        return redirect()
            ->route('work.timesheet.show', $timesheet)
            ->with('success', 'تم تحديث سجل الوقت بنجاح');
    }

    public function destroy(Timesheet $timesheet): RedirectResponse
    {
        $this->authorize('work.timesheets.delete');
        $this->ensureVisible($timesheet);
        if ($error = $this->lockedError($timesheet)) {
            return back()->with('error', $error);
        }
        $timesheet->delete();

        return redirect()
            ->route('work.timesheet.index')
            ->with('success', 'تم حذف سجل الوقت بنجاح');
    }

    public function approve(Timesheet $timesheet): RedirectResponse
    {
        abort_unless($timesheet->canBeApprovedBy(auth()->user()), 403);
        if ($timesheet->status !== 'pending') {
            return back()->with('error', 'تم البت في السجل');
        }
        if (Timesheet::payrollClosed($timesheet->user_id, $timesheet->date)) {
            return back()->with('error', self::PAID);
        }
        $timesheet->update([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return redirect()->back()->with('success', 'تم الموافقة على سجل الوقت');
    }

    public function reject(Timesheet $timesheet): RedirectResponse
    {
        abort_unless($timesheet->canBeApprovedBy(auth()->user()), 403);
        if ($timesheet->status !== 'pending') {
            return back()->with('error', 'تم البت في السجل');
        }
        $timesheet->update([
            'status' => 'rejected',
        ]);

        return redirect()->back()->with('success', 'تم رفض سجل الوقت');
    }

    private const PAID = 'راتب هذا الشهر مصروف وقيده موزع على المشاريع، فلا يمكن تغيير ساعاته المعتمدة';

    private function lockedError(Timesheet $timesheet): ?string
    {
        return $timesheet->status === 'approved' && Timesheet::payrollClosed($timesheet->user_id, $timesheet->date) ? self::PAID : null;
    }

    private function ensureVisible(Timesheet $timesheet): void
    {
        abort_unless(Timesheet::visibleTo(auth()->user())->whereKey($timesheet->id)->exists(), 403);
    }

    /** يسجل ساعات غيره: المدير وصاحب صلاحية الاعتماد. */
    private function canAssign(User $user): bool
    {
        return $user->isSuperAdminOrAdmin() || $user->hasPermission('work.timesheets.approve');
    }
}
