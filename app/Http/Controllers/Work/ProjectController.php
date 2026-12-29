<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Http\Requests\Work\StoreProjectRequest;
use App\Http\Requests\Work\UpdateProjectRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\CrmOption;
use App\Models\Contract;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Models\Supplier;
use App\Models\Finance\ProgressClaim;
use App\Models\ProjectAttachment;
use App\Models\Task;
use App\Models\User;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Finance\InventoryPostingService;
use App\Services\Finance\ReportService;
use App\Services\ClientService;
use App\Services\NotificationService;
use App\Services\ProjectChatAuthorizationService;
use App\Services\ProjectDesignService;
use App\Services\Work\ProjectInitialInvoiceService;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\ProjectForm;
use App\Support\ProjectStages;
use App\Support\Work\ProjectTeamHelper;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
        $query->visibleTo($user);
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
                // projects. صراحةً: الترتيب بالعميل أو الفرع يضم جدولاً فيه نفس الأسماء
                $q->where('projects.name', 'like', "%{$search}%")
                    ->orWhere('projects.code', 'like', "%{$search}%")
                    ->orWhere('projects.government_entity', 'like', "%{$search}%")
                    ->orWhere('projects.city', 'like', "%{$search}%")
                    ->orWhereHas('client', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('company', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->byStatus($request->get('status'));
        }

        if ($request->filled('government_entity')) {
            $ge = trim((string) $request->get('government_entity'));
            if ($ge !== '') {
                $query->where('projects.government_entity', 'like', '%'.$ge.'%');
            }
        }

        if ($request->filled('city')) {
            $city = trim((string) $request->get('city'));
            if ($city !== '') {
                $query->where('projects.city', 'like', '%'.$city.'%');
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
            'dates' => 'projects.start_date',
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
        } elseif ($sortField === 'progress') {
            // المكتمل يُعرض 100%
            $query->orderByRaw("CASE WHEN projects.status = 'completed' THEN 100 ELSE projects.progress END ".$sortDirection);
        } else {
            $query->orderBy($sortable[$sortField], $sortDirection);
        }

        // لـ«تحديد الكل» في القائمة (كسولة، حتى 500) قبل الترقيم
        $filtered = clone $query;

        $projects = $query->withExists('contracts')->paginate($this->perPage($request, 15))->withQueryString();
        $projects->through(function (Project $project) {
            $project->progress = $project->progressFromLoadedTasks();

            return $project;
        });

        // أرقام التكلفة بنفس مصدر تبويب التكاليف وبنفس شرط ظهوره، دفعة واحدة للصفحة
        $costs = ! $user->isMoneyBlind() && $user->can('finance.expenses.view')
            ? app(ProjectManagementController::class)->costRows($projects->getCollection(), $user)->keyBy('id')
            : null;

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
        $stats = [
            'total' => (int) ($statsRow->total ?? 0),
            'planning' => (int) ($statsRow->planning ?? 0),
            'in_progress' => (int) ($statsRow->in_progress ?? 0),
            'completed' => (int) ($statsRow->completed ?? 0),
            'on_hold' => (int) ($statsRow->on_hold ?? 0),
            'cancelled' => (int) ($statsRow->cancelled ?? 0),
        ];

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

        $formProject = $request->filled('edit') && $can['edit']
            ? (clone $filterBase)->find($request->integer('edit'))
            : null;

        return Inertia::render('Work/Projects/Index', [
            'project_form' => $user->role !== 'client' && ($formProject || ($request->filled('create') && $can['create']))
                ? $this->formPayload($request, $formProject)
                : null,
            'all_ids' => Inertia::lazy(fn () => $filtered->limit(500)->pluck('projects.id')),
            'canExport' => $user->can('work.projects.export'),
            'projects' => $projects,
            'costs' => $costs,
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
            ['search', 'status', 'government_entity', 'city', 'branch_id', 'sort_by', 'sort_direction', 'ids'],
            'تقرير المشاريع',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(Request $request): RedirectResponse
    {
        $this->authorize('work.projects.create');
        abort_if($request->user()->role === 'client', 403);

        // الفورم نافذة فوق القائمة؛ الرابط القديم يفتحها
        return redirect()->route('work.projects.index', ['create' => 1, ...$request->only('client_id')]);
    }

    /** بيانات نافذة إضافة/تعديل المشروع (نفس أسماء خصائص ProjectFormDialog). */
    private function formPayload(Request $request, ?Project $project = null): array
    {
        $payload = [
            'clients' => app(ClientService::class)->clientsForPicker($request, (int) $project?->client_id ?: null),
            'users' => User::query()->whereHrEmployeesRoster()->select('id', 'name')->orderBy('name')->get(),
            'definition' => ProjectForm::forUser($request->user(), $project),
            'unit_types' => CrmOption::names('unit_type'),
        ];

        if (! $project) {
            $client = $payload['clients']->firstWhere('id', $request->integer('client_id'));

            return $payload + [
                // بيانات الموقع لمن يرى العملاء فقط
                'client_sites' => $request->user()->can('clients.view') || $request->user()->can('leads.view')
                    ? Client::query()->whereIn('id', $payload['clients']->pluck('id'))->get(['id', 'unit_type', 'unit_area', 'unit_location', 'visit_location'])
                        ->mapWithKeys(fn (Client $c) => [$c->id => Project::siteOf($c)])->filter()
                    : [],
                'preselected_client_id' => $client?->id,
                'default_project_name' => $client ? implode(' — ', array_filter([$client->name, $client->company])) : null,
            ];
        }

        $project->loadMissing(['teamMembers', 'attachments']);
        $hideBudget = $project->hidesBudgetFrom($request->user());

        return $payload + [
            'team_member_ids' => $project->teamMembers->pluck('id')->all(),
            'project' => [
                ...$project->only(['id', 'code', 'name', 'description', 'government_entity', 'city', 'work_type', 'unit_type', 'unit_area', 'site_address', 'client_id', 'status', 'currency', 'project_manager_id', 'renewal_note', 'custom_fields']),
                // نص Y-m-d: التسلسل الافتراضي يحوّله إلى UTC فيتأخر يوماً
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'renewal_reminder_date' => $project->renewal_reminder_date?->toDateString(),
                'budget' => $hideBudget ? null : $project->budget,
                'attachments' => $project->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'view_url' => route('work.projects.attachments.view', ['project' => $project->id, 'attachment' => $a->id]),
                ]),
            ],
        ];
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

    /** خامات المشروع: المنصرف ومرتجعه (بالتكلفة لمن يرى التكلفة الفعلية)، ووارد مخازنه. */
    private function projectMaterials(Project $project, \App\Models\User $user): array
    {
        $movements = StockMovement::with('item:id,name,unit,purchase_price')->notReversed()->latest('movement_date')->latest('id');
        $issued = (clone $movements)->issuedToProjects([$project->id])->get();
        $data = ['incoming' => (clone $movements)->incomingTo(Warehouse::withTrashed()->where('project_id', $project->id)->pluck('id'))->get()
            ->map(fn (StockMovement $m) => $m->materialRow())];

        // نفس شرط «الفعلي» في تكاليف المشاريع
        if ($user->isMoneyBlind() || ! $user->can('finance.expenses.view')) {
            return $data + ['materials' => $issued->map(fn (StockMovement $m) => $m->materialRow())];
        }

        // من القيد المرحّل (سعر وقت الصرف)، وبسعر الشراء الحالي فقط لما لا قيد له؛ المرتجع (كمية موجبة) يُطرح
        $posting = app(InventoryPostingService::class);
        $posted = $posting->postedCosts($issued);
        $rows = $issued->map(function (StockMovement $m) use ($posting, $posted) {
            $cost = $posted[$m->id] ?? ((float) $m->item?->purchase_price > 0 ? ($m->quantity > 0 ? -1 : 1) * $posting->value($m->item, $m->quantity) : null);

            return $m->materialRow() + [
                'unit_cost' => $cost === null ? null : round(abs($cost) / max(1, abs($m->quantity)), 2),
                'cost' => $cost,
            ];
        });

        return $data + ['materials' => $rows, 'materialsCost' => ['total' => round($rows->sum('cost'), 2), 'unpriced' => $rows->whereNull('cost')->count()]];
    }

    private function projectCosts(Project $project, \App\Models\User $user): array
    {
        $center = \App\Models\Finance\CostCenter::query()->where('project_id', $project->id)->first(['code', 'name']);

        return [
            'center' => $center?->only(['code', 'name']),
            'currency' => $project->currency,
        ] + app(ProjectManagementController::class)->costRows(collect([$project]), $user)->first()
            + app(ReportService::class)->projectCostBreakdown($project->id);
    }

    /**
     * مقاولو الباطن على المشروع. المستحق = ما قيّده اعتماد المستخلصات على حساب المقاول،
     * والمدفوع = دفعاته المسجلة على هذا المشروع فقط؛ الدفعة غير المربوطة بمشروع تُعرض منفصلة ولا توزَّع.
     */
    private function projectSubcontractors(Project $project, \App\Models\User $user): array
    {
        $claims = ProgressClaim::where('direction', 'subcontractor')->where('project_id', $project->id)->latest('claim_date')->latest('id')->get();
        $onProject = 'COALESCE(supplier_payments.project_id, (SELECT cc.project_id FROM cost_centers cc WHERE cc.id = supplier_payments.cost_center_id))';
        $suppliers = Supplier::withTrashed()->where('kind', 'subcontractor')->pluck('id');
        $paid = SupplierPayment::whereIn('supplier_id', $suppliers)->whereRaw("{$onProject} = ?", [$project->id])->get(['supplier_id', 'amount'])->groupBy('supplier_id');
        $ids = $claims->pluck('supplier_id')->merge($paid->keys())->unique();
        $unlinked = SupplierPayment::whereIn('supplier_id', $ids)->whereRaw("{$onProject} IS NULL")->get(['supplier_id', 'amount'])->groupBy('supplier_id');
        // التكلفة الدفترية لمن يرى «الفعلي» في تبويب التكاليف فقط
        $costs = $user->can('finance.expenses.view') ? app(ReportService::class)->projectClaimCosts($project->id) : null;

        $rows = Supplier::withTrashed()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])->map(function (Supplier $s) use ($claims, $paid, $unlinked, $costs) {
            $own = $claims->where('supplier_id', $s->id);
            $approved = $own->where('status', 'approved');
            $due = round($approved->sum(fn ($c) => $c->net + $c->advance_deduction + $c->retention_released), 2);
            $settled = round((float) ($paid->get($s->id)?->sum('amount') ?? 0), 2);

            return [
                'id' => $s->id,
                'name' => $s->name,
                'gross' => round($approved->sum('gross'), 2),
                'due' => $due,
                'paid' => $settled,
                'remaining' => round($due - $settled, 2),
                'retention' => round($approved->sum(fn ($c) => $c->retention_amount - $c->retention_released), 2),
                'pending' => round($own->whereIn('status', ['draft', 'submitted'])->sum('gross'), 2),
                'unlinked_paid' => round((float) ($unlinked->get($s->id)?->sum('amount') ?? 0), 2),
                ...($costs ? ['cost' => round($own->sum(fn ($c) => $costs->get($c->id, 0)), 2)] : []),
                'claims' => $own->map(fn ($c) => [
                    'id' => $c->id,
                    'number' => $c->number,
                    'date' => $c->claim_date->toDateString(),
                    'status' => $c->status,
                    'status_label' => ProgressClaim::STATUSES[$c->status],
                    'gross' => $c->gross,
                    'net' => $c->net,
                ])->values(),
            ];
        });

        return [
            'currency' => $project->currency,
            'canCreate' => $user->can('finance.progress_claims.create'),
            'rows' => $rows,
            'totals' => collect(['gross', 'due', 'paid', 'remaining', 'retention', 'pending', 'unlinked_paid', ...($costs ? ['cost'] : [])])
                ->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)]),
        ];
    }

    public function show(Request $request, Project $project): InertiaResponse
    {
        $this->authorize('work.projects.view');
        $this->ensureProjectAccess($project);

        $project->load([
            'client:id,name,company,branch_id',
            'client.branch:id,name',
            'projectManager:id,name',
            'teamMembers:id,name',
            'tasks:id,project_id,name,status,progress,assigned_to,due_date',
            'tasks.assignedUser:id,name',
            'tasks.attachments',
            'attachments',
        ]);

        // إحصاءات المهام باستعلام واحد بدل 5 استعلامات COUNT منفصلة؛ الملغاة لا تُحسب كما في نسبة الإنجاز
        $statsRow = $project->tasks()->where('status', '!=', 'cancelled')->selectRaw('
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

        // مبالغ العقد (ومنها ميزانية المشروع) لمن له عرض العقود ويرى الأرقام
        $user = auth()->user();
        $seesMoney = $user->can('work.contracts.view') && ! $user->isMoneyBlind();
        $contractQuery = $project->contracts()
            ->when($user->role === 'client', fn ($q) => $q->where('client_id', $user->resolveLinkedClientId()));
        $isContractProject = (clone $contractQuery)->exists();
        $contract = $seesMoney ? $contractQuery->with('paymentSchedules', 'priceQuote:id', 'client:id')->latest('id')->first() : null;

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
                ...$project->only(['work_type', 'unit_type', 'unit_area', 'site_address']),
                'client' => $project->client ? [
                    'id' => $project->client->id,
                    'name' => $project->client->name,
                    'company' => $project->client->company,
                    'branch' => $project->client->branch ? ['id' => $project->client->branch->id, 'name' => $project->client->branch->name] : null,
                ] : null,
                'status' => $project->status,
                'status_label' => $project->status_label,
                'progress' => $calculatedProgress,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'renewal_reminder_date' => $project->renewal_reminder_date?->toDateString(),
                'renewal_note' => $project->renewal_note,
                'renewal_reminded_at' => $project->renewal_reminded_at,
                'labels' => ProjectForm::labels($project->tenant_id),
                'custom_values' => $user->isPortalClient() ? [] : ProjectForm::customValues($project),
                'budget' => $project->hidesBudgetFrom($user) ? null : $project->budget,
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
            'stages' => ProjectStages::of($project, $project->client_id ? ProjectStages::clientDone([$project->client_id])->get($project->client_id, []) : []),
            'contract' => $contract ? $this->contractPayload($contract, $user) : null,
            // أسعار المقايسة لا تُرسل أصلاً لمن لا يملك عرضها
            ...($isContractProject && $user->canBoq('view') ? ['projectBoq' => $this->boqPayload($project, $user)] : []),
            ...($user->can('warehouses.movements.view') ? $this->projectMaterials($project, $user) : []),
            // نفس شرط «الفعلي» في صفحة تكاليف المشاريع
            ...(! $user->isMoneyBlind() && $user->can('finance.expenses.view') ? ['costs' => $this->projectCosts($project, $user)] : []),
            ...(! $user->isMoneyBlind() && $user->can('finance.progress_claims.view') ? ['subcontractors' => $this->projectSubcontractors($project, $user)] : []),
            'design' => app(ProjectDesignService::class)->cards($project, $user),
            'designUsers' => $user->role !== 'client' && $user->can('work.projects.edit')
                ? User::query()->whereHrEmployeesRoster()->select('id', 'name')->orderBy('name')->get()
                : [],
            'taskStats' => $taskStats,
            'tasks' => $user->can('work.tasks.view')
                ? $project->tasks->sortBy([fn ($a, $b) => in_array($a->status, ['completed', 'cancelled'], true) <=> in_array($b->status, ['completed', 'cancelled'], true), fn ($a, $b) => ($a->due_date ?? '9999') <=> ($b->due_date ?? '9999')])
                    ->map(fn (Task $t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                        'status' => $t->status,
                        'assignee' => $t->assignedUser?->name,
                        'due_date' => $t->due_date?->toDateString(),
                        'overdue' => $t->is_overdue,
                    ])->values()
                : null,
            'taskAssignees' => $user->role !== 'client' && $user->can('work.tasks.create') ? $project->assignableUsersForTasks()->map->only(['id', 'name']) : null,
            'project_form' => $request->filled('edit') && $user->role !== 'client' && $user->can('work.projects.edit')
                ? $this->formPayload($request, $project)
                : null,
            'attachmentsAnalysis' => $attachmentsAnalysis,
            'can' => [
                'edit' => auth()->user()->can('work.projects.edit') && auth()->user()->role !== 'client',
                'upload' => auth()->user()->can('work.projects.edit'),
                'task_edit' => $user->role !== 'client' && $user->can('work.tasks.edit'),
                'task_delete' => $user->role !== 'client' && $user->can('work.tasks.delete'),
            ],
        ]);
    }

    public function edit(Project $project): RedirectResponse
    {
        $this->authorize('work.projects.edit');
        abort_if(auth()->user()->role === 'client', 403);

        return redirect()->route('work.projects.show', ['project' => $project, 'edit' => 1]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('work.projects.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit projects.');
        }
        $this->ensureProjectAccess($project);
        $validated = $request->validated();

        $files = $request->file('attachments', []);
        $teamMembers = ProjectTeamHelper::mergeProjectManagerIntoTeamIds(
            isset($validated['project_manager_id']) ? (int) $validated['project_manager_id'] : null,
            $validated['team_members'] ?? []
        );
        unset($validated['attachments']);
        unset($validated['team_members']);

        // مشروع العقد أو المستورد ميزانيته إجمالي بلا رسوم/أتعاب؛ الفورم يحسبها صفراً
        if (empty($validated['budget']['fees']) && empty($validated['budget']['honorarium'])
            && ($project->contracts()->exists() || (empty($project->budget['fees']) && empty($project->budget['honorarium'])))) {
            unset($validated['budget']);
        }

        if (array_key_exists('renewal_reminder_date', $validated)) {
            $oldRenewal = $project->renewal_reminder_date?->toDateString();
            $newRenewal = $validated['renewal_reminder_date'] ?? null;
            $newStr = $newRenewal ? (string) $newRenewal : null;
            if ($oldRenewal !== $newStr) {
                $validated['renewal_reminded_at'] = null;
            }
        }

        DB::transaction(function () use ($project, $validated, $files, $teamMembers) {
            $this->saveUpdate($project, $validated);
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

        $this->notifyUpdated($project);

        // stay: التعديل من القائمة يرجع لها بنفس الفلاتر والصفحة
        $redirect = $request->boolean('stay')
            ? redirect()->route('work.projects.index', Arr::except($request->query(), ['stay', 'edit']))
            : redirect()->route('work.projects.show', $project);

        return $redirect->with('success', 'تم تحديث المشروع بنجاح');
    }

    /** تغيير الحالة وحدها من أعلى صفحة المشروع، بنفس آثار الحفظ العادي. */
    public function updateStatus(Request $request, Project $project): RedirectResponse
    {
        abort_if($request->user()->role === 'client', 403);
        $this->ensureProjectAccess($project);
        $data = $request->validate(['status' => 'required|in:planning,in_progress,on_hold,completed,cancelled']);

        if ($data['status'] !== $project->status) {
            DB::transaction(fn () => $this->saveUpdate($project, $data));
            $this->notifyUpdated($project);
        }

        return back()->with('success', 'تم تحديث حالة المشروع');
    }

    private function saveUpdate(Project $project, array $data): void
    {
        // عند اختيار "مكتمل" نثبت نسبة الإنجاز 100% لتفادي التناقض في الواجهة
        $data['progress'] = ($data['status'] ?? $project->status) === 'completed' ? 100 : $project->calculateProgressFromTasks() ?? 0;
        $project->update($data);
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
    }

    private function notifyUpdated(Project $project): void
    {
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
    }

    public function uploadAttachment(Request $request, Project $project): RedirectResponse
    {
        $this->ensureProjectAccess($project);
        $request->validateForm([
            'file' => ProjectAttachment::UPLOAD_RULES,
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

    public function destroyAttachment(Project $project, ProjectAttachment $attachment): RedirectResponse
    {
        $this->ensureProjectAccess($project);
        abort_if($attachment->project_id !== $project->id || auth()->user()->role === 'client', 404);

        // النموذج يحذف الملف من التخزين مع السجل
        $attachment->delete();

        return back()->with('success', 'تم حذف الملف');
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
        $this->ensureProjectAccess($project);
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

        // الحذف من صفحات «إدارة المشاريع» يرجّع لنفس الصفحة
        $redirect = ProjectManagementController::isPmPage(url()->previous()) ? back() : redirect()->route('work.projects.index');

        return $redirect->with('success', 'تم حذف المشروع بنجاح');
    }

    public function freezeBoq(Request $request, Project $project)
    {
        $this->ensureBoqAccess($project);

        $boq = $project->client?->boq()->with('items')->first();
        if (! $boq || $boq->items->isEmpty()) {
            throw ValidationException::withMessages([
                'boq' => $boq ? 'مقايسة العميل بلا بنود: أضف البنود ثم جمّد.' : 'لا توجد مقايسة للعميل: أنشئ المقايسة ثم جمّد.',
            ]);
        }

        $project->boqs()->create([
            'tenant_id' => $project->tenant_id,
            'number' => $boq->number,
            'issued_at' => $boq->issued_at,
            'admin_pct' => $boq->admin_pct,
            'vat_pct' => $boq->vat_pct,
            'discount' => $boq->discount,
            'total' => $boq->totals()['total'],
            'items' => $boq->items->map->only(['group_no', 'group_name', 'code', 'sub_statement', 'description', 'unit', 'qty', 'unit_price', 'notes', 'extra'])->all(),
            // التكلفة التقديرية للمشروع: تنتقل للنسخة الجديدة
            'estimated_cost' => $project->boqs()->latest('id')->first()?->estimated_cost,
            'frozen_by' => $request->user()->id,
            'frozen_at' => now(),
        ]);
        $this->logBoq($project, 'تم تجميد المقايسة لمشروع: ');

        return back()->with('success', 'تم تجميد المقايسة');
    }

    public function updateBoqCost(Request $request, Project $project)
    {
        $this->ensureBoqAccess($project);
        $validated = $request->validate(['estimated_cost' => 'present|nullable|numeric|min:0|max:9999999999999']);

        $snapshot = $project->boqs()->latest('id')->first();
        if (! $snapshot) {
            throw ValidationException::withMessages(['boq' => 'جمّد المقايسة أولاً.']);
        }
        $snapshot->update($validated);
        $this->logBoq($project, 'تم تعديل التكلفة التقديرية لمشروع: ');

        return back()->with('success', 'تم حفظ التكلفة التقديرية');
    }

    private function ensureBoqAccess(Project $project): void
    {
        $this->ensureProjectAccess($project);
        abort_unless(auth()->user()->canBoq('view'), 403);
        abort_unless($project->contracts()->exists(), 404);
    }

    private function logBoq(Project $project, string $message): void
    {
        // بلا مبالغ: سجل العميل يراه من لا يملك عرض المقايسة
        if ($project->client_id) {
            ClientActivity::log($project->client_id, auth()->id(), 'project_updated', $message.$project->name.' ('.$project->code.')', 'Project', $project->id);
        }
    }

    /** @return array<string, mixed> */
    private function boqPayload(Project $project, User $user): array
    {
        $snapshot = $project->boqs()->with('frozenBy:id,name')->latest('id')->first();

        return [
            'canFreeze' => $user->can('work.projects.boq_freeze'),
            'snapshot' => $snapshot ? [
                'number' => $snapshot->number,
                'issued_at' => $snapshot->issued_at?->format('Y-m-d'),
                'total' => $snapshot->total,
                'estimated_cost' => $snapshot->estimated_cost,
                'currency' => $project->currency,
                'frozen_by' => $snapshot->frozenBy?->name,
                'frozen_at' => $snapshot->frozen_at->format('Y-m-d'),
                // الأعمدة المضافة محفوظة في النسخة ولا تُعرض
                'items' => collect($snapshot->items)->map(fn ($item) => Arr::except($item, 'extra'))->values(),
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function contractPayload(Contract $contract, User $user): array
    {
        $clientId = $contract->client_id;
        $seesClient = $clientId && $user->can('viewAny', Client::class);

        return [
            'number' => $contract->contract_number,
            'execution_type' => $contract->execution_type,
            'fee_percent' => $contract->fee_percent !== null ? (float) $contract->fee_percent : null,
            'value' => (float) $contract->value,
            'currency' => $contract->currency,
            'payment_schedules' => $contract->paymentSchedules->map(fn ($row) => [
                'id' => $row->id,
                'title' => $row->title,
                'amount' => $row->amount !== null ? (float) $row->amount : null,
                'due_date' => $row->due_date?->format('Y-m-d'),
                'status' => $row->status,
                'status_label' => $row->status_label,
            ])->values(),
            'links' => [
                'contract' => route('work.contracts.show', $contract->id),
                'price_quote' => $contract->priceQuote && $user->can('finance.price_quotes.view')
                    ? route('finance.price-quotes.show', $contract->priceQuote->id) : null,
                'boq' => $seesClient ? route('clients.boq.show', $clientId) : null,
                'client' => $seesClient ? route('clients.show', $clientId) : null,
            ],
        ];
    }

    private function ensureProjectAccess(Project $project): void
    {
        ProjectChatAuthorizationService::ensureCanAccessProject(auth()->user(), $project);
    }
}
