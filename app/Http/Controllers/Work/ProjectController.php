<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\Work\StoreProjectRequest;
use App\Http\Requests\Work\UpdateProjectRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\User;
use App\Services\ClientService;
use App\Services\NotificationService;
use App\Services\ProjectChatAuthorizationService;
use App\Services\Work\ProjectInitialInvoiceService;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\Work\ProjectTeamHelper;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProjectController extends Controller
{
    use AuthorizesCrud;

    /**
     * نطاق رؤية الملفات حسب المستخدم — العميل يرى ملفاته فقط،
     * والموظف محدود النطاق يرى ما يديره أو يشارك فيه.
     */
    private function applyVisibilityScope($query, User $user): void
    {
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0'); // no projects if no client record
            } else {
                $query->where('client_id', $clientId);
            }
        } elseif ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($q2) => $q2->where('user_id', $user->id));
            });
        }
    }

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('work.projects.view');
        $user = auth()->user();

        $query = Project::with([
            'client:id,name,company,branch_id',
            'client.branch:id,name',
            'projectManager:id,name',
            'teamMembers:id,name',
            'tasks' => fn ($q) => $q->where('status', '!=', 'cancelled')
                ->select(['tasks.id', 'tasks.project_id', 'tasks.status', 'tasks.progress']),
        ]);

        $this->applyVisibilityScope($query, $user);

        if ($request->has('search') && $request->get('search') !== '') {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('government_entity', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhereHas('client', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('company', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->where('status', $request->get('status'));
        }

        if ($request->filled('government_entity')) {
            $ge = trim((string) $request->get('government_entity'));
            if ($ge !== '') {
                $query->where('government_entity', 'like', '%'.$ge.'%');
            }
        }

        if ($request->filled('city')) {
            $city = trim((string) $request->get('city'));
            if ($city !== '') {
                $query->where('city', 'like', '%'.$city.'%');
            }
        }

        if ($request->filled('branch_id')) {
            $branchId = (int) $request->get('branch_id');
            if ($branchId > 0) {
                $query->whereHas('client', fn ($q) => $q->where('branch_id', $branchId));
            }
        }

        $sortField = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        $sortable = [
            'code' => 'projects.code',
            'name' => 'projects.name',
            'status' => 'projects.status',
            'progress' => 'projects.progress',
            'start_date' => 'projects.start_date',
            'end_date' => 'projects.end_date',
            'created_at' => 'projects.created_at',
            'client' => 'client',
            'branch' => 'branch',
        ];

        if (! array_key_exists($sortField, $sortable)) {
            $sortField = 'created_at';
        }

        if ($sortField === 'client') {
            $query->leftJoin('clients', 'clients.id', '=', 'projects.client_id')
                ->select('projects.*')
                ->orderByRaw('COALESCE(clients.name, clients.company) '.$sortDirection);
        } elseif ($sortField === 'branch') {
            $query->leftJoin('clients', 'clients.id', '=', 'projects.client_id')
                ->leftJoin('branches', 'branches.id', '=', 'clients.branch_id')
                ->select('projects.*')
                ->orderByRaw('branches.name '.$sortDirection);
        } else {
            $query->orderBy($sortable[$sortField], $sortDirection);
        }

        $projects = $query->paginate($this->perPage($request, 15))->withQueryString();
        $projects->through(function (Project $project) {
            $project->progress = $project->progressFromLoadedTasks();

            return $project;
        });

        $statsCacheKey = 'projects_index_stats_'.$user->id;
        $stats = Cache::remember($statsCacheKey, 120, function () use ($user) {
            $statsQuery = Project::query();
            $this->applyVisibilityScope($statsQuery, $user);
            $statsRow = $statsQuery->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as planning,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as on_hold,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled
            ', ['planning', 'in_progress', 'completed', 'on_hold', 'cancelled'])->first();

            return [
                'total' => (int) ($statsRow->total ?? 0),
                'planning' => (int) ($statsRow->planning ?? 0),
                'in_progress' => (int) ($statsRow->in_progress ?? 0),
                'completed' => (int) ($statsRow->completed ?? 0),
                'on_hold' => (int) ($statsRow->on_hold ?? 0),
                'cancelled' => (int) ($statsRow->cancelled ?? 0),
            ];
        });

        $can = $this->crudCan($request, [
            'create' => 'work.projects.create',
            'edit' => 'work.projects.edit',
            'delete' => 'work.projects.delete',
        ]);

        $filterBase = Project::query();
        $this->applyVisibilityScope($filterBase, $user);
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

        $branchOptions = Branch::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])
            ->values()
            ->all();

        return Inertia::render('Work/Projects/Index', [
            'projects' => $projects,
            'stats' => $stats,
            'filters' => $request->only(['search', 'status', 'government_entity', 'city', 'branch_id', 'sort_by', 'sort_direction']),
            'governmentEntityFilterOptions' => $governmentEntityFilterOptions,
            'cityFilterOptions' => $cityFilterOptions,
            'branchOptions' => $branchOptions,
            'can' => $can,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('work.projects.export');

        return StructuredListExportResponder::respond(
            $request,
            'projects',
            ['search', 'status', 'government_entity', 'city', 'branch_id', 'sort_by', 'sort_direction'],
            'تقرير المشاريع',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize('work.projects.create');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create projects.');
        }
        $clients = app(ClientService::class)->clientsForPicker($request);
        $users = User::query()
            ->whereHrEmployeesRoster()
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();
        $preselectedClientId = $request->integer('client_id', 0) ?: null;
        $defaultProjectName = '';
        if ($preselectedClientId) {
            $c = $clients->firstWhere('id', $preselectedClientId);
            if ($c) {
                $defaultProjectName = $c->company
                    ? trim($c->name.' — '.$c->company)
                    : (string) $c->name;
            }
        }

        return Inertia::render('Work/Projects/Create', [
            'clients' => $clients,
            'users' => $users,
            'preselected_client_id' => $preselectedClientId,
            'default_project_name' => $defaultProjectName !== '' ? $defaultProjectName : null,
            'can_optional_honorarium' => $request->user()->can('work.projects.optional_honorarium'),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $this->authorize('work.projects.create');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create projects.');
        }
        $validated = $request->validated();

        $validated['progress'] = 0;
        $validated['created_by'] = auth()->id();

        $files = $request->file('attachments', []);
        $teamMembers = ProjectTeamHelper::mergeProjectManagerIntoTeamIds(
            isset($validated['project_manager_id']) ? (int) $validated['project_manager_id'] : null,
            $validated['team_members'] ?? []
        );
        unset($validated['attachments']);
        unset($validated['team_members']);

        try {
            $project = DB::transaction(function () use ($validated, $teamMembers, $files) {
                $branchId = Client::branchIdForClient(
                    isset($validated['client_id']) ? (int) $validated['client_id'] : null
                );
                $validated['branch_id'] = $branchId;

                if (empty($validated['code'])) {
                    $validated['code'] = Project::allocateNextCode((int) date('Y'), $branchId);
                }

                $project = Project::create($validated);
                $project->syncStatusFromTasks();
                if ($project->client_id) {
                    ClientActivity::log(
                        $project->client_id,
                        auth()->id(),
                        'project_created',
                        'تم إنشاء مشروع: '.$project->name.' ('.$project->code.')',
                        'Project',
                        $project->id,
                        null,
                        $project->name
                    );
                }
                ProjectInitialInvoiceService::createIfBillable($project, auth()->id());
                if ($teamMembers !== []) {
                    $project->teamMembers()->attach($teamMembers);
                }
                foreach ($files as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }
                    $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
                    $disk = (string) config('security.project_attachments_disk', 'local');
                    $path = $file->storeAs("project-attachments/{$project->id}", $filename, $disk);
                    ProjectAttachment::create([
                        'project_id' => $project->id,
                        'filename' => $filename,
                        'original_filename' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'disk' => $disk,
                        'file_size' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'uploaded_by' => auth()->id(),
                    ]);
                }

                return $project;
            });
        } catch (QueryException $e) {
            $converted = $this->convertProjectStoreQueryException($e);
            if ($converted !== null) {
                throw $converted;
            }
            throw $e;
        }

        Cache::forget('projects_index_stats_'.auth()->id());

        try {
            NotificationService::notifyUsersWithPermission(
                'work.projects.view',
                'activity',
                'مشروع جديد',
                $project->name.' ('.$project->code.')',
                route('work.projects.show', $project),
                'عرض المشروع'
            );
        } catch (\Throwable $e) {
            Log::warning('Project store: notification fan-out failed after successful create', [
                'project_id' => $project->id,
                'message' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('work.projects.show', $project)
            ->with('success', 'تم إنشاء المشروع بنجاح');
    }

    /**
     * @deprecated استخدم {@see Project::allocateNextCode()}
     */
    private static function allocateNextProjectCodeWithinTransaction(int $year, ?int $branchId = null): string
    {
        return Project::allocateNextCode($year, $branchId);
    }

    private function convertProjectStoreQueryException(QueryException $e): ?ValidationException
    {
        $msg = strtolower($e->getMessage());
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $isIntegrity = $sqlState === '23000'
            || str_contains($msg, 'unique constraint')
            || str_contains($msg, 'integrity constraint')
            || str_contains($msg, 'duplicate entry');

        if (! $isIntegrity) {
            return null;
        }

        if (
            str_contains($msg, 'projects.code')
            || str_contains($msg, 'projects_code')
            || (str_contains($msg, 'projects') && str_contains($msg, 'code'))
        ) {
            return ValidationException::withMessages([
                'code' => ['هذا الكود مستخدم بالفعل. اتركه فارغاً للتوليد التلقائي أو اختر كوداً مختلفاً.'],
            ]);
        }

        if (str_contains($msg, 'invoice_number') || str_contains($msg, 'invoices_invoice_number')) {
            return ValidationException::withMessages([
                'budget' => ['تعذّر إنشاء الفاتورة التلقائية بسبب تعارض مؤقت. أعد المحاولة مرة واحدة.'],
            ]);
        }

        return ValidationException::withMessages([
            '_form' => ['تعذّر حفظ المشروع بسبب تعارض في البيانات. راجع الحقول ثم أعد المحاولة.'],
        ]);
    }

    public function show(Project $project): InertiaResponse
    {
        $this->authorize('work.projects.view');
        $this->ensureProjectAccess($project);

        $project->load([
            'client:id,name,company,branch_id',
            'client.branch:id,name',
            'projectManager:id,name',
            'teamMembers:id,name',
            'tasks:id,project_id,name,status,progress',
            'tasks.attachments',
            'attachments',
        ]);

        // إحصاءات المهام باستعلام واحد بدل 5 استعلامات COUNT منفصلة
        $statsRow = $project->tasks()->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as review,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as todo
        ', ['completed', 'in_progress', 'review', 'todo'])->first();
        $taskStats = [
            'total' => (int) ($statsRow->total ?? 0),
            'completed' => (int) ($statsRow->completed ?? 0),
            'in_progress' => (int) ($statsRow->in_progress ?? 0),
            'review' => (int) ($statsRow->review ?? 0),
            'todo' => (int) ($statsRow->todo ?? 0),
        ];

        // ملف مكتمل = 100% عرضاً حتى لا يتناقض مع شارة الحالة
        $calculatedProgress = $project->status === 'completed'
            ? 100
            : $project->progressFromLoadedTasks();

        // تحليل المرفقات: كل مرفقات مهام المشروع مع عدد الزيارات وحالة "خلص"
        $attachmentsAnalysis = [];
        foreach ($project->tasks as $task) {
            foreach ($task->attachments as $att) {
                $attachmentsAnalysis[] = [
                    'task_id' => $task->id,
                    'task_name' => $task->name,
                    'attachment_id' => $att->id,
                    'original_filename' => $att->original_filename,
                    'view_count' => $att->view_count ?? 0,
                    'is_completed' => (bool) ($att->is_completed ?? false),
                    'view_url' => route('api.tasks.attachments.view', ['task' => $task->id, 'attachment' => $att->id]),
                    'download_url' => route('api.tasks.attachments.download', ['task' => $task->id, 'attachment' => $att->id]),
                ];
            }
        }

        return Inertia::render('Work/Projects/Show', [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'description' => $project->description,
                'government_entity' => $project->government_entity,
                'city' => $project->city,
                'client' => $project->client ? [
                    'id' => $project->client->id,
                    'name' => $project->client->name,
                    'company' => $project->client->company,
                    'branch' => $project->client->branch ? ['id' => $project->client->branch->id, 'name' => $project->client->branch->name] : null,
                ] : null,
                'status' => $project->status,
                'status_label' => $project->status_label,
                'progress' => $calculatedProgress,
                'start_date' => $project->start_date,
                'end_date' => $project->end_date,
                'renewal_reminder_date' => $project->renewal_reminder_date,
                'renewal_note' => $project->renewal_note,
                'renewal_reminded_at' => $project->renewal_reminded_at,
                'budget' => $project->budget,
                'currency' => $project->currency,
                'project_manager' => $project->projectManager ? ['id' => $project->projectManager->id, 'name' => $project->projectManager->name] : null,
                'team_members' => $project->teamMembers->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->pivot->role]),
                'attachments' => $project->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'file_size' => $a->file_size,
                    'formatted_file_size' => $a->formatted_file_size,
                    'mime_type' => $a->mime_type,
                    'view_url' => route('work.projects.attachments.view', ['project' => $project->id, 'attachment' => $a->id]),
                    'download_url' => route('work.projects.attachments.download', ['project' => $project->id, 'attachment' => $a->id]),
                ]),
                'created_at' => $project->created_at,
                'updated_at' => $project->updated_at,
            ],
            'taskStats' => $taskStats,
            'attachmentsAnalysis' => $attachmentsAnalysis,
            'can' => [
                'edit' => auth()->user()->can('work.projects.edit') && auth()->user()->role !== 'client',
                'upload' => auth()->user()->can('work.projects.edit'),
            ],
        ]);
    }

    public function edit(Request $request, Project $project): InertiaResponse
    {
        $this->authorize('work.projects.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit projects.');
        }
        $clients = app(ClientService::class)->clientsForPicker($request, (int) $project->client_id);
        $users = User::query()
            ->whereHrEmployeesRoster()
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();
        $project->load(['teamMembers', 'attachments']);

        $projectData = [
            'id' => $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'description' => $project->description,
            'government_entity' => $project->government_entity,
            'city' => $project->city,
            'client_id' => $project->client_id,
            'status' => $project->status,
            'start_date' => $project->start_date,
            'end_date' => $project->end_date,
            'budget' => $project->budget,
            'currency' => $project->currency,
            'project_manager_id' => $project->project_manager_id,
            'attachments' => $project->attachments->map(fn ($a) => [
                'id' => $a->id,
                'original_filename' => $a->original_filename,
                'mime_type' => $a->mime_type,
                'view_url' => route('work.projects.attachments.view', ['project' => $project->id, 'attachment' => $a->id]),
                'download_url' => route('work.projects.attachments.download', ['project' => $project->id, 'attachment' => $a->id]),
            ]),
        ];

        return Inertia::render('Work/Projects/Edit', [
            'project' => $projectData,
            'clients' => $clients,
            'users' => $users,
            'team_member_ids' => $project->teamMembers->pluck('id')->toArray(),
            'can_optional_honorarium' => auth()->user()->can('work.projects.optional_honorarium'),
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('work.projects.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit projects.');
        }
        $validated = $request->validated();

        $calculatedProgress = $project->calculateProgressFromTasks();
        $validated['progress'] = $calculatedProgress ?? 0;
        // عند اختيار "مكتمل" نثبت نسبة الإنجاز 100% لتفادي التناقض في الواجهة
        if (($validated['status'] ?? $project->status) === 'completed') {
            $validated['progress'] = 100;
        }

        $files = $request->file('attachments', []);
        $teamMembers = ProjectTeamHelper::mergeProjectManagerIntoTeamIds(
            isset($validated['project_manager_id']) ? (int) $validated['project_manager_id'] : null,
            $validated['team_members'] ?? []
        );
        unset($validated['attachments']);
        unset($validated['team_members']);

        if (array_key_exists('renewal_reminder_date', $validated)) {
            $oldRenewal = $project->renewal_reminder_date?->toDateString();
            $newRenewal = $validated['renewal_reminder_date'] ?? null;
            $newStr = $newRenewal ? (string) $newRenewal : null;
            if ($oldRenewal !== $newStr) {
                $validated['renewal_reminded_at'] = null;
            }
        }

        DB::transaction(function () use ($project, $validated, $files, $teamMembers) {
            $project->update($validated);
            if ($project->client_id) {
                ClientActivity::log(
                    $project->client_id,
                    auth()->id(),
                    'project_updated',
                    'تم تحديث مشروع: '.$project->name.' ('.$project->code.')',
                    'Project',
                    $project->id,
                    null,
                    $project->name
                );
            }
            $project->teamMembers()->sync($teamMembers);
            foreach ($files as $file) {
                if (! $file->isValid()) {
                    continue;
                }
                $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
                $disk = (string) config('security.project_attachments_disk', 'local');
                $path = $file->storeAs("project-attachments/{$project->id}", $filename, $disk);
                ProjectAttachment::create([
                    'project_id' => $project->id,
                    'filename' => $filename,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'disk' => $disk,
                    'file_size' => $file->getSize(),
                    'mime_type' => $file->getMimeType(),
                    'uploaded_by' => auth()->id(),
                ]);
            }
        });

        Cache::forget('projects_index_stats_'.auth()->id());

        NotificationService::notifyUsersWithPermission(
            'work.projects.view',
            'activity',
            'تم تحديث مشروع',
            $project->name.' ('.$project->code.')',
            route('work.projects.show', $project),
            'عرض المشروع',
            null,
            auth()->id()
        );

        return redirect()
            ->route('work.projects.show', $project)
            ->with('success', 'تم تحديث المشروع بنجاح');
    }

    public function uploadAttachment(Request $request, Project $project): RedirectResponse
    {
        $this->ensureProjectAccess($project);
        $request->validateForm([
            'file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx',
        ]);

        $file = $request->file('file');
        $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
        $disk = (string) config('security.project_attachments_disk', 'local');
        $path = $file->storeAs("project-attachments/{$project->id}", $filename, $disk);

        ProjectAttachment::create([
            'project_id' => $project->id,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'disk' => $disk,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()
            ->back()
            ->with('success', 'تم رفع المرفق بنجاح');
    }

    public function downloadAttachment(Project $project, ProjectAttachment $attachment)
    {
        $this->ensureProjectAccess($project);
        if ($attachment->project_id !== $project->id) {
            abort(404);
        }

        return Storage::disk($attachment->storageDisk())->download($attachment->file_path, $attachment->original_filename);
    }

    public function viewAttachment(Project $project, ProjectAttachment $attachment)
    {
        $this->ensureProjectAccess($project);
        if ($attachment->project_id !== $project->id) {
            abort(404);
        }

        return Storage::disk($attachment->storageDisk())->response(
            $attachment->file_path,
            $attachment->original_filename,
            ['Content-Disposition' => 'inline']
        );
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->authorize('work.projects.delete');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot delete projects.');
        }
        $clientId = $project->client_id;
        $projectName = $project->name;

        DB::transaction(function () use ($project, $clientId, $projectName) {
            if ($clientId) {
                ClientActivity::log(
                    $clientId,
                    auth()->id(),
                    'project_deleted',
                    'تم حذف مشروع: '.$projectName,
                    'Project',
                    $project->id,
                    $projectName,
                    null
                );
            }
            $project->delete();
        });

        Cache::forget('projects_index_stats_'.auth()->id());

        return redirect()
            ->route('work.projects.index')
            ->with('success', 'تم حذف المشروع بنجاح');
    }

    private function ensureProjectAccess(Project $project): void
    {
        ProjectChatAuthorizationService::ensureCanAccessProject(auth()->user(), $project);
    }
}
