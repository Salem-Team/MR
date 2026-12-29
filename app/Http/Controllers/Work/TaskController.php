<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\Work\UpdateTaskRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\Exports\StructuredListExportResponder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TaskController extends Controller
{
    use AuthorizesCrud;

    /**
     * Whitelist sort fields coming from UI/query to avoid SQL errors.
     */
    private function resolveSafeSort(string $requestedField, string $requestedDirection): array
    {
        $allowedSortMap = [
            'id' => 'id',
            'code' => 'id',
            'name' => 'name',
            'project' => 'project_id',
            'project_id' => 'project_id',
            'priority' => 'priority',
            'status' => 'status',
            'progress' => 'progress',
            'due_date' => 'due_date',
            'start_date' => 'start_date',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];

        $field = $allowedSortMap[$requestedField] ?? 'created_at';
        $direction = strtolower($requestedDirection) === 'asc' ? 'asc' : 'desc';

        return [$field, $direction];
    }

    /**
     * فلاتر قائمة المهام المشتركة بين العرض والتصدير وإكمال الكل.
     */
    private function applyTaskListFilters(Request $request, $query, ?User $user = null): void
    {
        if ($user && $user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('subtasks', function ($q) use ($user) {
                        $q->where('assigned_to', $user->id);
                    });
            });
        }

        if ($request->filled('search')) {
            $search = $request->get('search');
            // كود مهمة كامل (TSK-2026-0042) يطابق المهمة مباشرة
            $codeId = Task::idFromCodeSearch((string) $search);
            $query->where(function ($q) use ($search, $codeId) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('project', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('project.client', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('company', 'like', "%{$search}%");
                    })
                    ->orWhereHas('assignedUser', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%");
                    });
                if ($codeId !== null) {
                    $q->orWhere('id', $codeId);
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->get('priority'));
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->get('project_id'));
        }

        if ($request->filled('client_id')) {
            $query->whereHas('project', fn ($q) => $q->where('client_id', (int) $request->get('client_id')));
        }

        if ($request->filled('government_entity')) {
            $ge = trim((string) $request->get('government_entity'));
            $query->where('government_entity', 'like', '%'.$ge.'%');
        }

        if ($request->filled('city')) {
            $city = trim((string) $request->get('city'));
            $query->where('city', 'like', '%'.$city.'%');
        }

        if ($request->boolean('overdue')) {
            $query->overdue();
        }
    }

    // Note: Client access is now controlled via permissions in the navigation
    // The 'work.tasks.view' permission is required to access tasks

    private function canAccessTask(Task $task): bool
    {
        $user = auth()->user();
        if (! $user->hasRestrictedWorkDataScope()) {
            return true;
        }

        return $task->assigned_to === $user->id
            || $task->subtasks()->where('assigned_to', $user->id)->exists()
            || ($task->project && (
                $task->project->project_manager_id === $user->id
                || $task->project->teamMembers()->where('user_id', $user->id)->exists()
            ));
    }

    /**
     * Same scope as {@see edit()} / {@see update()} for task mutation JSON endpoints.
     */
    private function assertCanMutateTaskForUser(Task $task, string $ability = 'work.tasks.edit'): void
    {
        $this->authorize($ability);
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner'], true) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only edit tasks assigned to you or in your projects.');
        }
    }

    /**
     * Same scope as {@see show()} for downloading/viewing task files.
     */
    private function assertCanViewTaskForUser(Task $task): void
    {
        $this->authorize('work.tasks.view');
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner'], true) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only view tasks assigned to you or in your projects.');
        }
    }

    private function assertTaskAttachmentBelongsToTask(Task $task, \App\Models\TaskAttachment $attachment): void
    {
        if ((int) $attachment->task_id !== (int) $task->id) {
            abort(404);
        }
    }

    private function abortUnlessPublicFileExists(string $relativePath): void
    {
        if (! Storage::disk('public')->exists($relativePath)) {
            abort(404);
        }
    }

    /** HEAD preflight must not count as a view (RFC-style; matches UI fetch HEAD before opening tab). */
    private function incrementAttachmentViewCountOnGet(Model $attachment): void
    {
        if (request()->isMethod('GET')) {
            $attachment->increment('view_count');
        }
    }

    /**
     * من يرى شات المهمة: الأدمن + المكلَّف بالمهمة أو بمهمة فرعية + مدير المشروع وأعضاء فريق المشروع (مناقشة جماعية).
     */
    private function canSeeTaskChat(Task $task): bool
    {
        $user = auth()->user();
        if ($user->isSuperAdminOrAdmin()) {
            return true;
        }
        if ($task->assigned_to === $user->id) {
            return true;
        }
        if ($task->subtasks()->where('assigned_to', $user->id)->exists()) {
            return true;
        }
        $project = $task->project;
        if ($project) {
            if ((int) $project->project_manager_id === (int) $user->id) {
                return true;
            }
            if ($project->teamMembers()->where('user_id', $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function logClientTaskActivity(
        Task $task,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $newValue = null,
        ?int $actorUserId = null
    ): void {
        $clientId = $task->project?->client_id;

        if (! $clientId) {
            return;
        }

        ClientActivity::log(
            $clientId,
            $actorUserId ?? auth()->id(),
            $action,
            $description,
            $subjectType ?? 'Task',
            $subjectId ?? $task->id,
            null,
            $newValue
        );
    }

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('work.tasks.view');
        $user = auth()->user();
        $perPage = $this->perPage($request, 15);

        try {
            $query = Task::with([
                'project:id,name,code,client_id',
                'project.client:id,name,company,branch_id',
                'project.client.branch:id,name',
                'assignedUser:id,name',
                'tags',
            ]);

            $this->applyTaskListFilters($request, $query, $user);

            [$sortField, $sortDirection] = $this->resolveSafeSort(
                (string) $request->get('sort', 'created_at'),
                (string) $request->get('direction', 'desc')
            );
            $query->orderBy($sortField, $sortDirection);

            $completableCount = (clone $query)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->count();

            $tasks = $query->paginate($perPage)->withQueryString();

            // البطاقات تتبع فلاتر النطاق فقط — فلاتر الحالة/الأولوية/التأخير تقسّم البطاقات نفسها
            $statsQuery = Task::query();
            $this->applyTaskListFilters(
                $request->duplicate(query: $request->except(['status', 'priority', 'overdue'])),
                $statsQuery,
                $user
            );
            $statsRow = $statsQuery->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as todo,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as review,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN due_date IS NOT NULL AND due_date < ? AND status NOT IN (?, ?) THEN 1 ELSE 0 END) as overdue
            ', ['todo', 'in_progress', 'review', 'completed', now()->toDateString(), 'completed', 'cancelled'])->first();
            $stats = [
                'total' => (int) ($statsRow->total ?? 0),
                'todo' => (int) ($statsRow->todo ?? 0),
                'in_progress' => (int) ($statsRow->in_progress ?? 0),
                'review' => (int) ($statsRow->review ?? 0),
                'completed' => (int) ($statsRow->completed ?? 0),
                'overdue' => (int) ($statsRow->overdue ?? 0),
            ];

            $projectsQuery = Project::select('id', 'name', 'code', 'client_id');
            if ($user->hasRestrictedWorkDataScope()) {
                $projectsQuery->where(function ($q) use ($user) {
                    $q->where('project_manager_id', $user->id)
                        ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id));
                });
            }

            // قائمة العملاء للفلتر — بنفس ترتيب سجل العملاء ونطاق الرؤية الموحد
            $clients = app(\App\Services\ClientService::class)
                ->clientsForPicker($request, $request->integer('client_id', 0) ?: null)
                ->map(fn (Client $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'company' => $c->company,
                    'client_number' => $c->client_number,
                ])
                ->values();

            $can = $this->crudCan($request, [
                'create' => 'work.tasks.create',
                'edit' => 'work.tasks.edit',
                'delete' => 'work.tasks.delete',
            ]);

            $filterBase = Task::query();
            if ($user->hasRestrictedWorkDataScope()) {
                $filterBase->where(function ($q) use ($user) {
                    $q->where('assigned_to', $user->id)
                        ->orWhereHas('subtasks', fn ($q2) => $q2->where('assigned_to', $user->id));
                });
            }
            $governmentEntityFilterOptions = (clone $filterBase)
                ->whereNotNull('government_entity')
                ->where('government_entity', '!=', '')
                ->distinct()
                ->orderBy('government_entity')
                ->limit(400)
                ->pluck('government_entity')
                ->values()
                ->all();
            $cityFilterOptions = (clone $filterBase)
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->distinct()
                ->orderBy('city')
                ->limit(400)
                ->pluck('city')
                ->values()
                ->all();

            return Inertia::render('Work/Tasks/Index', [
                'tasks' => $tasks,
                'stats' => $stats,
                'completableCount' => $completableCount,
                'projects' => $projectsQuery->get(),
                'clients' => $clients,
                'governmentEntityFilterOptions' => $governmentEntityFilterOptions,
                'cityFilterOptions' => $cityFilterOptions,
                'filters' => $request->only(['search', 'status', 'priority', 'project_id', 'client_id', 'government_entity', 'city', 'overdue', 'sort', 'direction']),
                'can' => $can,
            ]);
        } catch (\Throwable $e) {
            Log::warning('TaskController index failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return $this->indexSafeEmpty($request);
        }
    }

    /**
     * استجابة آمنة لصفحة المهام عند أي فشل — لا 500 أبداً.
     */
    private function indexSafeEmpty(Request $request): InertiaResponse
    {
        $perPage = $this->perPage($request, 15);
        $emptyPaginator = new LengthAwarePaginator([], 0, $perPage, 1, ['path' => $request->url(), 'query' => $request->query()]);
        $stats = ['total' => 0, 'todo' => 0, 'in_progress' => 0, 'review' => 0, 'completed' => 0, 'overdue' => 0];
        $can = $this->crudCan($request, [
            'create' => 'work.tasks.create',
            'edit' => 'work.tasks.edit',
            'delete' => 'work.tasks.delete',
        ]);

        return Inertia::render('Work/Tasks/Index', [
            'tasks' => $emptyPaginator,
            'stats' => $stats,
            'completableCount' => 0,
            'projects' => [],
            'clients' => [],
            'governmentEntityFilterOptions' => [],
            'cityFilterOptions' => [],
            'filters' => $request->only(['search', 'status', 'priority', 'project_id', 'client_id', 'government_entity', 'city', 'overdue', 'sort', 'direction']),
            'can' => $can,
        ]);
    }

    /**
     * لوحة Kanban للمهام — أعمدة: جديد، قيد التنفيذ، مراجعة، مكتمل.
     */
    public function kanban(Request $request): InertiaResponse
    {
        $this->authorize('work.tasks.view');
        $user = auth()->user();

        $query = Task::with([
            'project:id,name,code,client_id',
            'project.client:id,name,company,branch_id',
            'project.client.branch:id,name',
            'assignedUser:id,name',
        ])
            ->whereIn('status', ['todo', 'in_progress', 'review', 'completed']);

        if ($user->isSuperAdminOrAdmin()) {
            // All tasks
        } elseif ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('subtasks', fn ($q) => $q->where('assigned_to', $user->id))
                    ->orWhereHas('project', function ($q) use ($user) {
                        $q->where('project_manager_id', $user->id)
                            ->orWhereHas('teamMembers', fn ($q2) => $q2->where('user_id', $user->id));
                    });
            });
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->get('project_id'));
        }

        $tasks = $query->orderBy('updated_at', 'desc')->get();

        $tasksByStatus = [
            'todo' => $tasks->where('status', 'todo')->values()->all(),
            'in_progress' => $tasks->where('status', 'in_progress')->values()->all(),
            'review' => $tasks->where('status', 'review')->values()->all(),
            'completed' => $tasks->where('status', 'completed')->values()->all(),
        ];

        $projectsQuery = Project::select('id', 'name', 'code');
        if ($user->hasRestrictedWorkDataScope()) {
            $projectsQuery->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id));
            });
        }
        $projects = $projectsQuery->get();

        return Inertia::render('Work/Tasks/Kanban', [
            'tasksByStatus' => $tasksByStatus,
            'projects' => $projects,
            'filterProjectId' => $request->get('project_id'),
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('work.tasks.export');

        return StructuredListExportResponder::respond(
            $request,
            'tasks',
            ['search', 'status', 'priority', 'project_id', 'client_id', 'government_entity', 'city', 'overdue', 'sort', 'direction'],
            'تقرير المهام',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(Request $request): InertiaResponse|RedirectResponse
    {
        $this->authorize('work.tasks.create');
        $user = auth()->user();
        $projects = Project::with(['client:id,name', 'teamMembers:id,name,email', 'projectManager:id,name,email'])
            ->select('id', 'name', 'code', 'client_id', 'project_manager_id');
        if ($user->hasRestrictedWorkDataScope()) {
            $projects->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id));
            });
        }
        $preselectedClientId = $request->integer('client_id', 0) ?: null;
        $projects = $projects->orderBy('name')->get()->map(fn (Project $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'code' => $p->code,
            'client_id' => $p->client_id,
            'assignable_users' => $p->assignableUsersForTasksPayload(),
        ]);
        if ($preselectedClientId && $projects->where('client_id', $preselectedClientId)->isEmpty()) {
            $client = Client::findOrFail($preselectedClientId);
            $message = $user->hasRestrictedWorkDataScope()
                ? 'لا توجد لديك مشاريع مرتبطة بهذا العميل ضمن نطاق عملك. اطلب من المسؤول إضافتك لفريق المشروع.'
                : 'أنشئ مشروعاً للعميل أولاً من تبويب «المشاريع» قبل إضافة مهام.';

            return redirect()
                ->route('clients.show', $client)
                ->with('error', $message);
        }
        $preselectedProjectId = $request->integer('project_id', 0) ?: null;
        if ($preselectedProjectId && ! $projects->contains(fn (array $p) => (int) $p['id'] === (int) $preselectedProjectId)) {
            $preselectedProjectId = null;
        }
        $defaultTaskName = '';
        if ($preselectedClientId) {
            $c = Client::query()->select('id', 'name', 'company')->find($preselectedClientId);
            if ($c) {
                $defaultTaskName = 'مهمة — '.($c->company ? trim($c->name.' ('.$c->company.')') : $c->name);
            }
        }
        $tags = Tag::select('id', 'name', 'color', 'icon')->get();

        // قائمة العملاء لاختيار العميل ثم تصفية ملفاته — تقتصر على عملاء لديهم ملفات متاحة للمستخدم
        $projectClientIds = $projects->pluck('client_id')->filter()->unique()->values();
        $clients = app(\App\Services\ClientService::class)
            ->clientsForPicker($request, $preselectedClientId)
            ->filter(fn (Client $c) => $projectClientIds->contains($c->id) || (int) $c->id === (int) $preselectedClientId)
            ->map(fn (Client $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'company' => $c->company,
                'client_number' => $c->client_number,
            ])
            ->values();

        return Inertia::render('Work/Tasks/Create', [
            'projects' => $projects,
            'clients' => $clients,
            'tags' => $tags,
            'preselected_client_id' => $preselectedClientId,
            'preselected_project_id' => $preselectedProjectId,
            'default_task_name' => $defaultTaskName !== '' ? $defaultTaskName : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('work.tasks.create');
        $validated = $request->validateForm([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'project_id' => 'required|exists:projects,id',
            'assigned_to' => 'nullable|exists:users,id',
            'priority' => 'required|in:low,medium,high,urgent',
            'status' => 'required|in:todo,in_progress,review,completed,cancelled',
            'start_date' => 'nullable|date',
            // المقارنة فقط عند وجود تاريخ بدء — وإلا كانت ترفض مهمة لها استحقاق بلا بدء،
            // ويُسمح بمهام اليوم الواحد (الاستحقاق = البدء)
            'due_date' => $request->filled('start_date')
                ? 'nullable|date|after_or_equal:start_date'
                : 'nullable|date',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id',
        ]);

        $validated['progress'] = 0;
        $validated['created_by'] = auth()->id();

        if ($validated['status'] === 'completed') {
            $validated['completed_at'] = now();
        }

        $tags = $validated['tags'] ?? [];
        unset($validated['tags']);

        $project = Project::query()->findOrFail($validated['project_id']);
        $allowedAssigneeIds = $project->assignableUserIdsForTasks();
        if (! empty($validated['assigned_to']) && ! in_array((int) $validated['assigned_to'], $allowedAssigneeIds, true)) {
            throw ValidationException::withMessages([
                'assigned_to' => ['المسند إليه يجب أن يكون من مدير المشروع أو أحد أعضاء الفريق المضافين على المشروع.'],
            ]);
        }

        $task = DB::transaction(function () use ($validated, $tags) {
            $task = Task::create($validated);
            $task->recalculateProgress();
            if (! empty($tags)) {
                $task->tags()->sync($tags);
            }

            return $task;
        });

        // إشعار على مستوى السيستم: كل من لديه صلاحية عرض المهام يرى "مهمة جديدة"
        NotificationService::notifyUsersWithPermission(
            'work.tasks.view',
            'activity',
            'مهمة جديدة',
            $task->name,
            route('work.tasks.show', $task),
            'عرض المهمة'
        );

        if (! empty($validated['assigned_to']) && (int) $validated['assigned_to'] !== (int) auth()->id()) {
            $assignee = User::find($validated['assigned_to']);
            if ($assignee) {
                NotificationService::activity(
                    $assignee,
                    'تم تعيينك لمهمة',
                    $task->name,
                    route('work.tasks.show', $task),
                    'عرض المهمة'
                );
            }
        }

        // stay: نافذة الإضافة داخل صفحة أخرى تبقى في مكانها
        if ($request->boolean('stay')) {
            return back()->with('success', 'تم إنشاء المهمة بنجاح');
        }

        return redirect()
            ->route('work.tasks.show', $task)
            ->with('success', 'تم إنشاء المهمة بنجاح');
    }

    public function show(Task $task): InertiaResponse
    {
        $this->authorize('work.tasks.view');
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner']) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only view tasks assigned to you or in your projects.');
        }
        $task->load([
            'project:id,name,code,client_id,project_manager_id',
            'project.client:id,name,company,branch_id',
            'project.client.branch:id,name',
            'project.teamMembers:id,name,email',
            'assignedUser:id,name',
            'tags:id,name,color,icon',
            'subtasks.assignedUser:id,name',
            'subtasks.attachments',
            'comments.user:id,name',
            'comments.attachments',
            'attachments.uploader:id,name',
            'activities' => fn ($q) => $q->with('user:id,name')->orderBy('created_at', 'desc')->limit(50),
        ]);

        $canSeeChat = $this->canSeeTaskChat($task);

        // Mark other users' comments as read when viewing the task (واتساب: علامة الزرقاء)
        if ($canSeeChat) {
            $userId = auth()->id();
            $task->comments()->where('user_id', '!=', $userId)->whereNull('read_at')->update(['read_at' => now()]);
        }

        $projectTeamUsers = collect();
        if ($task->project) {
            $projectTeamUsers = $task->project->assignableUsersForTasks()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])->values()->all();
        }

        $commentsPayload = $canSeeChat
            ? $task->comments->sortBy('created_at')->values()->map(fn ($c) => [
                'id' => $c->id,
                'content' => $c->content ?? '',
                'type' => $c->type ?? 'text',
                'user' => ['id' => $c->user->id, 'name' => $c->user->name],
                'is_edited' => $c->is_edited,
                'read_at' => $c->read_at?->toIso8601String(),
                'location_lat' => $c->location_lat,
                'location_lng' => $c->location_lng,
                'location_label' => $c->location_label,
                'created_at' => $c->created_at?->toIso8601String() ?? null,
                'created_at_12h' => $c->created_at?->format('g:i a') ?? null,
                'attachments' => $c->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'mime_type' => $a->mime_type,
                    'file_size' => $a->file_size,
                    'type' => $a->type,
                    'download_url' => route('api.tasks.comments.attachments.download', ['task' => $task->id, 'comment' => $c->id, 'commentAttachment' => $a->id]),
                    'view_url' => route('api.tasks.comments.attachments.view', ['task' => $task->id, 'comment' => $c->id, 'commentAttachment' => $a->id]),
                ]),
            ])
            : [];

        return Inertia::render('Work/Tasks/Show', [
            'task' => [
                'id' => $task->id,
                'code' => $task->code,
                'can_see_task_chat' => $canSeeChat,
                'name' => $task->name,
                'description' => $task->description,
                'government_entity' => $task->government_entity,
                'city' => $task->city,
                'project' => $task->project ? [
                    'id' => $task->project->id,
                    'name' => $task->project->name,
                    'code' => $task->project->code,
                    'client' => $task->project->client
                        ? [
                            'id' => $task->project->client->id,
                            'name' => $task->project->client->name,
                            'company' => $task->project->client->company,
                            'branch' => $task->project->client->branch
                                ? [
                                    'id' => $task->project->client->branch->id,
                                    'name' => $task->project->client->branch->name,
                                ]
                                : null,
                        ]
                        : null,
                ] : null,
                'assigned_to' => $task->assignedUser ? ['id' => $task->assignedUser->id, 'name' => $task->assignedUser->name] : null,
                'priority' => $task->priority,
                'status' => $task->status,
                'status_label' => $task->status_label,
                'progress' => $task->calculated_progress,
                'start_date' => $task->start_date,
                'due_date' => $task->due_date,
                'completed_at' => $task->completed_at,
                'tags' => $task->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'icon' => $t->icon]),
                'subtasks' => $task->subtasks->map(fn ($s) => [
                    'id' => $s->id,
                    'title' => $s->title,
                    'government_entity' => $s->government_entity,
                    'city' => $s->city,
                    'is_completed' => $s->is_completed,
                    'assigned_to' => $s->assignedUser ? ['id' => $s->assignedUser->id, 'name' => $s->assignedUser->name] : null,
                    'attachments' => $s->attachments->map(fn ($a) => [
                        'id' => $a->id,
                        'original_filename' => $a->original_filename,
                        'file_size' => $a->file_size,
                        'formatted_file_size' => $a->formatted_file_size,
                        'mime_type' => $a->mime_type,
                        'view_count' => $a->view_count ?? 0,
                        'download_url' => route('api.tasks.subtasks.attachments.download', ['task' => $task->id, 'subtask' => $s->id, 'attachment' => $a->id]),
                        'view_url' => route('api.tasks.subtasks.attachments.view', ['task' => $task->id, 'subtask' => $s->id, 'attachment' => $a->id]),
                    ]),
                ]),
                'comments' => $commentsPayload,
                'attachments' => $task->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'filename' => $a->filename,
                    'original_filename' => $a->original_filename,
                    'file_size' => $a->file_size,
                    'mime_type' => $a->mime_type,
                    'download_url' => $a->download_url,
                    'view_url' => route('api.tasks.attachments.view', ['task' => $task->id, 'attachment' => $a->id]),
                    'view_count' => $a->view_count ?? 0,
                    'is_completed' => (bool) ($a->is_completed ?? false),
                ]),
                'activities' => $task->activities->map(fn ($a) => [
                    'id' => $a->id,
                    'action' => $a->action,
                    'user' => ['id' => $a->user->id, 'name' => $a->user->name],
                    'description' => $a->formatted_description,
                    'created_at' => $a->created_at,
                ]),
                'created_at' => $task->created_at,
                'updated_at' => $task->updated_at,
            ],
            'projectTeamUsers' => $projectTeamUsers,
        ]);
    }

    public function edit(Task $task): InertiaResponse
    {
        $this->authorize('work.tasks.edit');
        $user = auth()->user();
        if (in_array($user->role, ['employee', 'staff', 'partner']) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only edit tasks assigned to you or in your projects.');
        }
        $projectsQuery = Project::with(['teamMembers:id,name,email', 'projectManager:id,name,email'])
            ->select('id', 'name', 'code', 'project_manager_id');
        if ($user->hasRestrictedWorkDataScope()) {
            // Same scope as create(); always include the task's current project so the form stays valid.
            $projectsQuery->where(function ($q) use ($user, $task) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id))
                    ->orWhere('id', $task->project_id);
            });
        }
        $projects = $projectsQuery
            ->orderBy('name')
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'assignable_users' => $p->assignableUsersForTasksPayload(),
            ]);
        $tags = Tag::select('id', 'name', 'color', 'icon')->get();
        $task->load('tags');

        return Inertia::render('Work/Tasks/Edit', [
            'task' => $task,
            'projects' => $projects,
            'tags' => $tags,
            'tag_ids' => $task->tags->pluck('id')->toArray(),
        ]);
    }

    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
    {
        $this->authorize('work.tasks.edit');
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner']) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only update tasks assigned to you or in your projects.');
        }
        $validated = $request->validated();

        if ($validated['status'] === 'completed' && ! $task->completed_at) {
            $validated['completed_at'] = now();
        } elseif ($validated['status'] !== 'completed') {
            $validated['completed_at'] = null;
        }

        $tags = $validated['tags'] ?? [];
        unset($validated['tags']);

        $previousAssigneeId = $task->assigned_to;
        DB::transaction(function () use ($task, $validated, $tags) {
            $task->update($validated);
            $task->recalculateProgress();
            if (isset($tags)) {
                $task->tags()->sync($tags);
            }
        });

        $newAssigneeId = $task->fresh()->assigned_to;
        if ($newAssigneeId && (int) $newAssigneeId !== (int) auth()->id() && (int) $newAssigneeId !== (int) $previousAssigneeId) {
            $assignee = User::find($newAssigneeId);
            if ($assignee) {
                NotificationService::activity(
                    $assignee,
                    'تم تعيينك لمهمة',
                    $task->name,
                    route('work.tasks.show', $task),
                    'عرض المهمة'
                );
            }
        }

        return redirect()
            ->route('work.tasks.show', $task)
            ->with('success', 'تم تحديث المهمة بنجاح');
    }

    public function completeAll(Request $request): RedirectResponse
    {
        $this->authorize('work.tasks.edit');
        $user = auth()->user();

        $query = Task::query();
        $this->applyTaskListFilters($request, $query, $user);

        $updated = $query->whereNotIn('status', ['completed', 'cancelled'])->update([
            'status' => 'completed',
            'completed_at' => now(),
            'progress' => 100,
        ]);

        return redirect()
            ->back()
            ->with('success', "تم إكمال {$updated} مهمة بنجاح");
    }

    public function destroy(Task $task): RedirectResponse
    {
        $this->authorize('work.tasks.delete');
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner']) && ! $this->canAccessTask($task)) {
            abort(403, 'Unauthorized: You can only delete tasks assigned to you or in your projects.');
        }
        $assignee = $task->assigned_to ? User::find($task->assigned_to) : null;
        $projectManager = $task->project?->project_manager_id ? User::find($task->project->project_manager_id) : null;
        $taskName = $task->name;

        DB::transaction(fn () => $task->delete());

        if ($assignee && (int) $assignee->id !== (int) auth()->id()) {
            NotificationService::warning(
                $assignee,
                'تم حذف مهمة',
                'تم حذف المهمة: '.$taskName,
                route('work.tasks.index'),
                'عرض المهام'
            );
        }
        if ($projectManager && (int) $projectManager->id !== (int) auth()->id() && (! $assignee || (int) $projectManager->id !== (int) $assignee->id)) {
            NotificationService::warning(
                $projectManager,
                'تم حذف مهمة',
                'تم حذف المهمة: '.$taskName.' من مشروعك',
                route('work.tasks.index'),
                'عرض المهام'
            );
        }

        // الحذف من صفحات «إدارة المشاريع» أو صفحة المشروع يرجّع لنفس الصفحة
        $previous = url()->previous();
        $redirect = ProjectManagementController::isPmPage($previous) || preg_match('#/projects/\d+(\?|$)#', $previous) ? back() : redirect()->route('work.tasks.index');

        return $redirect->with('success', 'تم حذف المهمة بنجاح');
    }

    /** معرفات المستخدمين المسموح تعيينهم في المهمة الفرعية — مدير الملف + فريق الملف فقط */
    private function allowedSubtaskAssigneeIds(Task $task): array
    {
        if (! $task->project_id) {
            return [];
        }
        $task->loadMissing('project');
        $project = $task->project;
        if (! $project) {
            return [];
        }

        return $project->assignableUserIdsForTasks();
    }

    // Subtask methods
    public function storeSubtask(Request $request, Task $task)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.create');
        $allowedAssignees = $this->allowedSubtaskAssigneeIds($task);
        $validated = $request->validateForm([
            'title' => 'required|string|max:255',
            'assigned_to' => ['nullable', 'exists:users,id', Rule::in($allowedAssignees)],
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
        ]);

        $validated['task_id'] = $task->id;
        $validated['created_by'] = auth()->id();
        $validated['order_index'] = \App\Models\TaskSubtask::getNextOrderIndex($task->id);

        $subtask = \App\Models\TaskSubtask::create($validated);

        if (! empty($validated['assigned_to']) && (int) $validated['assigned_to'] !== (int) auth()->id()) {
            $assignee = User::find($validated['assigned_to']);
            if ($assignee) {
                NotificationService::activity(
                    $assignee,
                    'تم تعيينك لمهمة فرعية',
                    $task->name.' — '.$subtask->title,
                    route('work.tasks.show', $task),
                    'عرض المهمة'
                );
            }
        }

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'subtask_added',
            null,
            null,
            $subtask->title,
            null
        );

        $this->logClientTaskActivity(
            $task,
            'task_subtask_added',
            'تم إضافة مهمة فرعية: '.$subtask->title.' للمهمة: '.$task->name,
            'TaskSubtask',
            $subtask->id,
            $subtask->title
        );

        return redirect()->back()->with('success', 'تم إضافة المهمة الفرعية بنجاح');
    }

    public function updateSubtask(Request $request, Task $task, \App\Models\TaskSubtask $subtask)
    {
        if ((int) $subtask->task_id !== (int) $task->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $allowedAssignees = $this->allowedSubtaskAssigneeIds($task);
        $validated = $request->validateForm([
            'title' => 'required|string|max:255',
            'assigned_to' => ['nullable', 'exists:users,id', Rule::in($allowedAssignees)],
            'government_entity' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
        ]);

        $previousSubtaskAssigneeId = $subtask->assigned_to;
        $subtask->update($validated);
        $newSubtaskAssigneeId = $subtask->fresh()->assigned_to;
        if ($newSubtaskAssigneeId && (int) $newSubtaskAssigneeId !== (int) auth()->id() && (int) $newSubtaskAssigneeId !== (int) $previousSubtaskAssigneeId) {
            $assignee = User::find($newSubtaskAssigneeId);
            if ($assignee) {
                NotificationService::activity(
                    $assignee,
                    'تم تعيينك لمهمة فرعية',
                    $task->name.' — '.$subtask->title,
                    route('work.tasks.show', $task),
                    'عرض المهمة'
                );
            }
        }

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'subtask_updated',
            null,
            null,
            $subtask->title,
            null
        );

        $this->logClientTaskActivity(
            $task,
            'task_subtask_updated',
            'تم تحديث مهمة فرعية: '.$subtask->title.' للمهمة: '.$task->name,
            'TaskSubtask',
            $subtask->id,
            $subtask->title
        );

        return redirect()->back()->with('success', 'تم تحديث المهمة الفرعية بنجاح');
    }

    public function deleteSubtask(Task $task, \App\Models\TaskSubtask $subtask)
    {
        if ((int) $subtask->task_id !== (int) $task->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $subtask->delete();

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'subtask_deleted',
            null,
            null,
            $subtask->title,
            null
        );

        $this->logClientTaskActivity(
            $task,
            'task_subtask_deleted',
            'تم حذف مهمة فرعية: '.$subtask->title.' من المهمة: '.$task->name,
            'TaskSubtask',
            $subtask->id,
            $subtask->title
        );

        return redirect()->back()->with('success', 'تم حذف المهمة الفرعية بنجاح');
    }

    public function toggleSubtask(Task $task, \App\Models\TaskSubtask $subtask)
    {
        if ((int) $subtask->task_id !== (int) $task->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $subtask->toggleCompletion();

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            $subtask->is_completed ? 'subtask_completed' : 'subtask_incomplete',
            null,
            null,
            $subtask->title,
            null
        );

        $this->logClientTaskActivity(
            $task,
            $subtask->is_completed ? 'task_subtask_completed' : 'task_subtask_incomplete',
            ($subtask->is_completed ? 'تم إنجاز مهمة فرعية: ' : 'تم إعادة فتح مهمة فرعية: ').$subtask->title.' للمهمة: '.$task->name,
            'TaskSubtask',
            $subtask->id,
            $subtask->title
        );

        return redirect()->back();
    }

    // Subtask attachment methods
    public function uploadSubtaskAttachment(Request $request, Task $task, \App\Models\TaskSubtask $subtask)
    {
        if ((int) $subtask->task_id !== (int) $task->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');

        $request->validateForm([
            'file' => 'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,gif,zip',
        ]);

        $file = $request->file('file');
        $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs("task-subtask-attachments/{$subtask->id}", $filename, 'public');

        \App\Models\TaskSubtaskAttachment::create([
            'task_subtask_id' => $subtask->id,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'تم رفع الملف بنجاح');
    }

    public function deleteSubtaskAttachment(Task $task, \App\Models\TaskSubtask $subtask, \App\Models\TaskSubtaskAttachment $attachment)
    {
        if ($subtask->task_id !== $task->id || $attachment->task_subtask_id !== $subtask->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');

        $attachment->delete();

        return redirect()->back()->with('success', 'تم حذف الملف بنجاح');
    }

    public function downloadSubtaskAttachment(Task $task, \App\Models\TaskSubtask $subtask, \App\Models\TaskSubtaskAttachment $attachment)
    {
        if ($subtask->task_id !== $task->id || $attachment->task_subtask_id !== $subtask->id) {
            abort(404);
        }
        $this->assertCanViewTaskForUser($task);

        $this->abortUnlessPublicFileExists($attachment->file_path);

        $this->incrementAttachmentViewCountOnGet($attachment);

        return \Illuminate\Support\Facades\Storage::disk('public')->download($attachment->file_path, $attachment->original_filename);
    }

    public function viewSubtaskAttachment(Task $task, \App\Models\TaskSubtask $subtask, \App\Models\TaskSubtaskAttachment $attachment)
    {
        if ($subtask->task_id !== $task->id || $attachment->task_subtask_id !== $subtask->id) {
            abort(404);
        }
        $this->assertCanViewTaskForUser($task);

        $this->abortUnlessPublicFileExists($attachment->file_path);

        $this->incrementAttachmentViewCountOnGet($attachment);

        return \Illuminate\Support\Facades\Storage::disk('public')->response(
            $attachment->file_path,
            $attachment->original_filename,
            ['Content-Disposition' => 'inline']
        );
    }

    // Comment methods — شات واتساب: نص، مرفقات حتى 100 م.ب، صوت، موقع، صورة، فيديو
    private const COMMENT_MAX_FILE_KB = 102400; // 100 MB

    public function storeComment(Request $request, Task $task)
    {
        $this->assertCanViewTaskForUser($task);
        if (! $this->canSeeTaskChat($task)) {
            abort(403, 'غير مصرح لك بعرض أو المشاركة في شات هذه المهمة. الشات متاح لمن كُلّف بالمهمة أو بمهمة فرعية والأدمن فقط.');
        }

        $uid = auth()->id();
        if ($uid === null) {
            abort(401);
        }
        $uid = (int) $uid;

        $wantsJson = $request->expectsJson() || $request->ajax();

        $rawContent = $request->input('content');
        $content = is_string($rawContent) ? $rawContent : '';
        $type = $request->input('type', 'text');
        $latRaw = $request->input('location_lat');
        $lngRaw = $request->input('location_lng');
        $hasLocation = $latRaw !== null && $latRaw !== ''
            && $lngRaw !== null && $lngRaw !== ''
            && is_numeric($latRaw) && is_numeric($lngRaw);
        $locationLat = $hasLocation ? (float) $latRaw : null;
        $locationLng = $hasLocation ? (float) $lngRaw : null;
        $locationLabelRaw = $request->input('location_label');
        $locationLabel = $hasLocation
            ? (is_string($locationLabelRaw) && trim($locationLabelRaw) !== '' ? trim($locationLabelRaw) : null)
            : null;

        $hasContent = is_string($content) && trim($content) !== '';
        $filesField = $request->file('files');
        $hasFiles = false;
        $filesList = [];
        if ($filesField !== null) {
            $filesList = is_array($filesField) ? $filesField : [$filesField];
            foreach ($filesList as $f) {
                if ($f && $f->isValid()) {
                    $hasFiles = true;
                    break;
                }
            }
        }
        $hasVoice = $request->hasFile('voice');
        $hasImage = $request->hasFile('image');
        $hasVideo = $request->hasFile('video');

        if (! $hasContent && ! $hasFiles && ! $hasVoice && ! $hasImage && ! $hasVideo && ! $hasLocation) {
            if ($wantsJson) {
                return response()->json(['message' => 'أضف نصاً أو مرفقاً أو موقعاً.'], 422);
            }

            return redirect()->back()->withErrors(['content' => 'أضف نصاً أو مرفقاً أو موقعاً.']);
        }

        // عمود content في الجدول NOT NULL — الرسائل (موقع/ملف فقط) تُخزَّن كنص فارغ وليس null
        $comment = \App\Models\TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $uid,
            'content' => $hasContent ? trim($content) : '',
            'type' => $type,
            'location_lat' => $locationLat,
            'location_lng' => $locationLng,
            'location_label' => $locationLabel,
        ]);

        $basePath = "task-comment-attachments/{$task->id}/{$comment->id}";

        $saveFile = function ($file, string $attachType) use ($comment, $basePath) {
            $sizeKb = (int) ceil($file->getSize() / 1024);
            if ($sizeKb > self::COMMENT_MAX_FILE_KB) {
                throw new \Illuminate\Validation\ValidationException(
                    validator([], []),
                    response()->json(['message' => 'حجم الملف لا يجب أن يتجاوز 100 م.ب'], 422)
                );
            }
            $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
            $path = $file->storeAs($basePath, $filename, 'public');
            \App\Models\TaskCommentAttachment::create([
                'task_comment_id' => $comment->id,
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'type' => $attachType,
            ]);
        };

        try {
            if ($hasFiles) {
                foreach ($filesList as $file) {
                    if ($file && $file->isValid()) {
                        $saveFile($file, 'file');
                    }
                }
            }
            if ($hasVoice) {
                $saveFile($request->file('voice'), 'voice');
            }
            if ($hasImage) {
                $saveFile($request->file('image'), 'image');
            }
            if ($hasVideo) {
                $saveFile($request->file('video'), 'video');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $comment->delete();
            throw $e;
        }

        \App\Models\TaskActivity::log(
            $task->id,
            $uid,
            'comment_added',
            null,
            null,
            null,
            'تم إضافة تعليق'
        );

        $this->logClientTaskActivity(
            $task,
            'task_comment_added',
            'تم إضافة تعليق على المهمة: '.$task->name,
            'TaskComment',
            $comment->id,
            null,
            $uid
        );

        if ($wantsJson) {
            return response()->json([
                'ok' => true,
                'message' => 'تم إرسال التعليق بنجاح.',
            ]);
        }

        return redirect()->back()->with('success', 'تم إرسال التعليق بنجاح');
    }

    public function downloadCommentAttachment(Task $task, \App\Models\TaskComment $comment, \App\Models\TaskCommentAttachment $commentAttachment): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->assertCanViewTaskForUser($task);
        if (! $this->canSeeTaskChat($task)) {
            abort(403, 'غير مصرح لك بعرض شات هذه المهمة.');
        }
        if ($comment->task_id !== $task->id || $commentAttachment->task_comment_id !== $comment->id) {
            abort(404);
        }
        $path = \Illuminate\Support\Facades\Storage::disk('public')->path($commentAttachment->file_path);
        if (! \Illuminate\Support\Facades\File::exists($path)) {
            abort(404);
        }

        return response()->download($path, $commentAttachment->original_filename);
    }

    public function viewCommentAttachment(Task $task, \App\Models\TaskComment $comment, \App\Models\TaskCommentAttachment $commentAttachment)
    {
        $this->assertCanViewTaskForUser($task);
        if (! $this->canSeeTaskChat($task)) {
            abort(403, 'غير مصرح لك بعرض شات هذه المهمة.');
        }
        if ($comment->task_id !== $task->id || $commentAttachment->task_comment_id !== $comment->id) {
            abort(404);
        }
        $path = \Illuminate\Support\Facades\Storage::disk('public')->path($commentAttachment->file_path);
        if (! \Illuminate\Support\Facades\File::exists($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => $commentAttachment->mime_type,
            'Content-Disposition' => 'inline; filename="'.$commentAttachment->original_filename.'"',
        ]);
    }

    public function updateComment(Request $request, Task $task, \App\Models\TaskComment $comment)
    {
        $this->assertCanViewTaskForUser($task);
        if ((int) $comment->task_id !== (int) $task->id) {
            abort(404);
        }
        if (! $this->canSeeTaskChat($task)) {
            abort(403, 'غير مصرح لك بعرض أو المشاركة في شات هذه المهمة.');
        }
        if ($comment->user_id !== auth()->id() && ! auth()->user()->isSuperAdminOrAdmin()) {
            abort(403);
        }

        $validated = $request->validateForm([
            'content' => 'required|string',
        ]);

        $comment->update($validated);

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'comment_updated',
            null, null, null,
            'تم تعديل تعليق'
        );

        $this->logClientTaskActivity(
            $task,
            'task_comment_updated',
            'تم تعديل تعليق على المهمة: '.$task->name,
            'TaskComment',
            $comment->id
        );

        return redirect()->back()->with('success', 'تم تحديث التعليق بنجاح');
    }

    public function deleteComment(Task $task, \App\Models\TaskComment $comment)
    {
        $this->assertCanViewTaskForUser($task);
        if ((int) $comment->task_id !== (int) $task->id) {
            abort(404);
        }
        if (! $this->canSeeTaskChat($task)) {
            abort(403, 'غير مصرح لك بعرض أو المشاركة في شات هذه المهمة.');
        }
        if ($comment->user_id !== auth()->id() && ! auth()->user()->isSuperAdminOrAdmin()) {
            abort(403);
        }

        $comment->delete();

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'comment_deleted',
            null, null, null,
            'تم حذف تعليق'
        );

        $this->logClientTaskActivity(
            $task,
            'task_comment_deleted',
            'تم حذف تعليق على المهمة: '.$task->name,
            'TaskComment',
            $comment->id
        );

        return redirect()->back()->with('success', 'تم حذف التعليق بنجاح');
    }

    // Attachment methods
    public function uploadAttachment(Request $request, Task $task)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');

        $request->validateForm([
            'file' => 'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,gif,zip',
        ]);

        $file = $request->file('file');
        $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs("task-attachments/{$task->id}", $filename, 'public');

        $attachment = \App\Models\TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => auth()->id(),
        ]);

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'attachment_added',
            null,
            null,
            $attachment->original_filename,
            null
        );

        $this->logClientTaskActivity(
            $task,
            'task_attachment_added',
            'تم إضافة مرفق: '.$attachment->original_filename.' للمهمة: '.$task->name,
            'TaskAttachment',
            $attachment->id,
            $attachment->original_filename
        );

        if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json([
                'message' => 'تم التحميل بنجاح',
                'attachment' => [
                    'id' => $attachment->id,
                    'filename' => $attachment->filename,
                    'original_filename' => $attachment->original_filename,
                    'file_size' => $attachment->file_size,
                    'mime_type' => $attachment->mime_type,
                    'download_url' => route('api.tasks.attachments.download', ['task' => $task->id, 'attachment' => $attachment->id]),
                    'view_url' => route('api.tasks.attachments.view', ['task' => $task->id, 'attachment' => $attachment->id]),
                    'view_count' => 0,
                    'is_completed' => false,
                ],
            ], 201);
        }

        return redirect()->back()->with('success', 'تم رفع الملف بنجاح');
    }

    public function deleteAttachment(Task $task, \App\Models\TaskAttachment $attachment)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $this->assertTaskAttachmentBelongsToTask($task, $attachment);

        $attachment->delete();

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'attachment_deleted',
            null,
            null,
            $attachment->original_filename,
            null
        );

        $this->logClientTaskActivity(
            $task,
            'task_attachment_deleted',
            'تم حذف مرفق: '.$attachment->original_filename.' من المهمة: '.$task->name,
            'TaskAttachment',
            $attachment->id,
            $attachment->original_filename
        );

        return redirect()->back()->with('success', 'تم حذف الملف بنجاح');
    }

    public function downloadAttachment(Task $task, \App\Models\TaskAttachment $attachment)
    {
        $this->assertCanViewTaskForUser($task);
        $this->assertTaskAttachmentBelongsToTask($task, $attachment);

        $this->abortUnlessPublicFileExists($attachment->file_path);

        $this->incrementAttachmentViewCountOnGet($attachment);

        return \Illuminate\Support\Facades\Storage::disk('public')->download($attachment->file_path, $attachment->original_filename);
    }

    public function viewAttachment(Task $task, \App\Models\TaskAttachment $attachment)
    {
        $this->assertCanViewTaskForUser($task);
        $this->assertTaskAttachmentBelongsToTask($task, $attachment);

        $this->abortUnlessPublicFileExists($attachment->file_path);

        $this->incrementAttachmentViewCountOnGet($attachment);

        return \Illuminate\Support\Facades\Storage::disk('public')->response(
            $attachment->file_path,
            $attachment->original_filename,
            ['Content-Disposition' => 'inline']
        );
    }

    public function toggleTaskCompletion(Task $task)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');

        if ($task->status === 'completed') {
            $task->update([
                'status' => 'in_progress',
                'completed_at' => null,
            ]);
        } else {
            $task->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        }

        $task->recalculateProgress();

        return redirect()->back()->with('success', 'تم تحديث حالة المهمة بنجاح');
    }

    public function toggleAttachmentCompletion(Task $task, \App\Models\TaskAttachment $attachment)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $this->assertTaskAttachmentBelongsToTask($task, $attachment);

        $attachment->update(['is_completed' => ! $attachment->is_completed]);

        return redirect()->back();
    }

    // Tag methods
    public function attachTag(Request $request, Task $task)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $validated = $request->validateForm([
            'tag_id' => 'required|exists:tags,id',
        ]);

        $task->tags()->syncWithoutDetaching([$validated['tag_id']]);

        return redirect()->back()->with('success', 'تم إضافة العلامة بنجاح');
    }

    public function detachTag(Task $task, \App\Models\Tag $tag)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $task->tags()->detach($tag->id);

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'tag_detached',
            null, null,
            $tag->name,
            null
        );

        return redirect()->back()->with('success', 'تم إزالة العلامة بنجاح');
    }

    // Dependency methods
    public function addDependency(Request $request, Task $task)
    {
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');
        $validated = $request->validateForm([
            'depends_on_task_id' => 'required|exists:tasks,id',
        ]);

        $dependsOn = Task::query()->findOrFail($validated['depends_on_task_id']);
        if (in_array(auth()->user()->role, ['employee', 'staff', 'partner'], true) && ! $this->canAccessTask($dependsOn)) {
            abort(403, 'Unauthorized: You cannot link a dependency to a task you cannot access.');
        }

        try {
            \App\Models\TaskDependency::create([
                'task_id' => $task->id,
                'depends_on_task_id' => $validated['depends_on_task_id'],
                'created_by' => auth()->id(),
            ]);

            \App\Models\TaskActivity::log(
                $task->id,
                auth()->id(),
                'dependency_added',
                null,
                null,
                null,
                'تم إضافة تبعية'
            );

            return redirect()->back()->with('success', 'تم إضافة التبعية بنجاح');
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function removeDependency(Task $task, \App\Models\TaskDependency $dependency)
    {
        if ((int) $dependency->task_id !== (int) $task->id) {
            abort(404);
        }
        $this->assertCanMutateTaskForUser($task, 'work.tasks.edit');

        $dependency->delete();

        \App\Models\TaskActivity::log(
            $task->id,
            auth()->id(),
            'dependency_removed',
            null,
            null,
            null,
            'تم إزالة التبعية'
        );

        return redirect()->back()->with('success', 'تم إزالة التبعية بنجاح');
    }
}
