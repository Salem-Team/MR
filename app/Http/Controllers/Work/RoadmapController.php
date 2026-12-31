<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RoadmapController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('work.roadmap.view');
        $user = $request->user();
        $query = Roadmap::with('project');

        if ($user && $user->hasRestrictedWorkDataScope()) {
            $ids = $user->assignedRoadmapIds();
            $query->whereIn('id', $ids);
        }

        if ($request->has('type') && $request->get('type') !== '') {
            $query->where('type', $request->get('type'));
        }

        if ($request->has('project_id') && $request->get('project_id') !== '') {
            $query->where('project_id', $request->get('project_id'));
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->where('status', $request->get('status'));
        }

        $roadmaps = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();

        $projectsQuery = Project::select('id', 'name', 'code')->orderBy('name');
        if ($user && $user->hasRestrictedWorkDataScope()) {
            $projectIds = Roadmap::query()
                ->whereIn('id', $user->assignedRoadmapIds())
                ->whereNotNull('project_id')
                ->distinct()
                ->pluck('project_id');
            $projectsQuery->whereIn('id', $projectIds);
        }

        return Inertia::render('Work/Roadmaps/Index', [
            'roadmaps' => $roadmaps,
            'projects' => $projectsQuery->get(),
            'filters' => $request->only(['type', 'project_id', 'status']),
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('work.roadmap.create');
        $projects = Project::select('id', 'name', 'code')->get();

        return Inertia::render('Work/Roadmaps/Create', [
            'projects' => $projects,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('work.roadmap.create');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:company,project',
            'project_id' => 'nullable|required_if:type,project|exists:projects,id',
            'status' => 'required|in:draft,active,completed,cancelled',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
        ]);

        $validated['progress'] = 0;
        $validated['created_by'] = auth()->id();

        Roadmap::create($validated);

        return redirect()
            ->route('work.roadmap.index')
            ->with('success', 'تم إنشاء الخارطة الزمنية بنجاح');
    }

    public function show(Roadmap $roadmap): InertiaResponse
    {
        $this->authorize('work.roadmap.view');
        $user = auth()->user();
        if ($user && $user->hasRestrictedWorkDataScope()) {
            $allowed = in_array($roadmap->id, $user->assignedRoadmapIds(), true);
            if (! $allowed) {
                abort(403);
            }
        }

        // Eager load to avoid N+1; single query for phases with nested tasks and assignees
        $roadmap->load([
            'project:id,name,code',
            'milestones',
            'creator:id,name,email',
            'phases' => fn ($q) => $q->orderBy('order'),
            'phases.tasks' => fn ($q) => $q->whereNull('parent_task_id')->orderBy('order')->with(['assignees:id,name,email', 'subtasks.assignees:id,name,email']),
            'tasks' => fn ($q) => $q->whereNull('phase_id')->whereNull('parent_task_id')->orderBy('order')->with(['assignees:id,name,email', 'subtasks.assignees:id,name,email']),
        ]);

        // Ensure progress is in sync (data-driven, no manual input)
        $roadmap->progress = $roadmap->calculateProgress();
        if ($roadmap->isDirty('progress')) {
            $roadmap->updateStatusFromProgress();
            $roadmap->saveQuietly();
        }

        return Inertia::render('Work/Roadmaps/Show', [
            'roadmap' => [
                'id' => $roadmap->id,
                'name' => $roadmap->name,
                'description' => $roadmap->description,
                'type' => $roadmap->type,
                'type_label' => $roadmap->type_label,
                'project' => $roadmap->project ? ['id' => $roadmap->project->id, 'name' => $roadmap->project->name, 'code' => $roadmap->project->code] : null,
                'status' => $roadmap->status,
                'status_label' => $roadmap->status_label,
                'progress' => $roadmap->progress,
                // تواريخ بلا وقت: الصفحة تعيدها للحفظ كما وصلتها
                'start_date' => $roadmap->start_date?->format('Y-m-d'),
                'end_date' => $roadmap->end_date?->format('Y-m-d'),
                'milestones' => $roadmap->milestones->map(fn ($m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'description' => $m->description,
                    'target_date' => $m->target_date?->format('Y-m-d'),
                    'progress' => $m->progress,
                    'status' => $m->status,
                    'status_label' => $m->status_label,
                ]),
                'phases' => $roadmap->phases->map(fn ($phase) => [
                    'id' => $phase->id,
                    'name' => $phase->name,
                    'description' => $phase->description,
                    'target_date' => $phase->target_date?->format('Y-m-d'),
                    'progress' => $phase->progress,
                    'status' => $phase->status,
                    'status_label' => $phase->status_label,
                    'order' => $phase->order,
                    'tasks' => $phase->tasks->whereNull('parent_task_id')->map(fn ($task) => $this->formatTask($task)),
                ]),
                'tasks' => $roadmap->tasks->whereNull('phase_id')->whereNull('parent_task_id')->map(fn ($task) => $this->formatTask($task)),
                'created_at' => $roadmap->created_at,
                'updated_at' => $roadmap->updated_at,
            ],
            'users' => \App\Models\User::select('id', 'name', 'email')->orderBy('name')->get(),
        ]);
    }

    private function formatTask($task): array
    {
        return [
            'id' => $task->id,
            'name' => $task->name,
            'description' => $task->description,
            'phase_id' => $task->phase_id,
            'progress' => $task->progress,
            'status' => $task->status,
            'status_label' => $task->status_label,
            'priority' => $task->priority,
            'priority_label' => $task->priority_label,
            'start_date' => $task->start_date?->format('Y-m-d'),
            'due_date' => $task->due_date?->format('Y-m-d'),
            'order' => $task->order,
            'parent_task_id' => $task->parent_task_id,
            'assignees' => $task->assignees->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->pivot->role,
            ]),
            'subtasks' => $task->subtasks->map(fn ($subtask) => $this->formatTask($subtask)),
        ];
    }

    public function edit(Roadmap $roadmap): InertiaResponse
    {
        $this->authorize('work.roadmap.edit');
        $projects = Project::select('id', 'name', 'code')->get();

        return Inertia::render('Work/Roadmaps/Edit', [
            'roadmap' => [
                ...$roadmap->toArray(),
                'start_date' => $roadmap->start_date?->format('Y-m-d'),
                'end_date' => $roadmap->end_date?->format('Y-m-d'),
            ],
            'projects' => $projects,
        ]);
    }

    public function update(Request $request, Roadmap $roadmap): RedirectResponse
    {
        $this->authorize('work.roadmap.edit');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:company,project',
            'project_id' => 'nullable|required_if:type,project|exists:projects,id',
            'status' => 'required|in:draft,active,completed,cancelled',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
        ]);

        $roadmap->update($validated);

        return redirect()
            ->route('work.roadmap.show', $roadmap)
            ->with('success', 'تم تحديث الخارطة الزمنية بنجاح');
    }

    public function destroy(Roadmap $roadmap): RedirectResponse
    {
        $this->authorize('work.roadmap.delete');
        $roadmap->delete();

        return redirect()
            ->route('work.roadmap.index')
            ->with('success', 'تم حذف الخارطة الزمنية بنجاح');
    }
}
