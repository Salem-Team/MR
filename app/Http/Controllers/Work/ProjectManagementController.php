<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\ClientAssignment;
use App\Models\ClientMaterialReturn;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\Finance\Expense;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\ProjectBoq;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * صفحات «إدارة المشاريع»: قراءة فقط. كل استعلام يبدأ من المشاريع المرئية للمستخدم،
 * ولا تُرسل أي مبالغ لمن لا يملك عرضها.
 * shortcut: المشاريع المرئية تُحمَّل كاملة ثم تُرقَّم (عددها صغير)، رقّم الاستعلام نفسه عند تجاوز بضع مئات.
 * all_ids كسولة مثل قوائم CRM: «تحديد الكل» حتى 500 صف للتصدير.
 */
class ProjectManagementController extends Controller
{
    private const CLOSED = ['completed', 'cancelled'];

    public function overview(): Response
    {
        $this->authorize('work.projects.view');
        $user = auth()->user();
        $projects = $this->projects($user);
        $rows = $projects->map(fn (Project $p) => $this->row($p));
        $tasks = $user->can('work.tasks.view') ? $this->tasks($projects) : null;

        return Inertia::render('Work/ProjectManagement/Overview', [
            'kpis' => [
                'total' => $rows->count(),
                'design' => $rows->where('status', 'planning')->count(),
                'execution' => $rows->where('status', 'in_progress')->count(),
                'completed' => $rows->where('status', 'completed')->count(),
                'late' => $rows->where('late', true)->count(),
            ],
            'statusCounts' => $rows->countBy('status'),
            'performance' => [
                'avg_progress' => $rows->isEmpty() ? null : (int) round($rows->where('status', '!=', 'cancelled')->avg('progress') ?? 0),
                'tasks_total' => $tasks ? (clone $tasks)->where('status', '!=', 'cancelled')->count() : null,
                'tasks_completed' => $tasks ? (clone $tasks)->where('status', 'completed')->count() : null,
                'tasks_overdue' => $tasks ? (clone $tasks)->whereNotIn('status', self::CLOSED)->whereDate('due_date', '<', now())->count() : null,
            ],
            'monthly' => $tasks ? $this->monthlyCompleted(clone $tasks) : null,
            'lateProjects' => $rows->where('late', true)->sortBy('end_date')->take(8)->values(),
            'canCreate' => $user->can('work.projects.create'),
        ]);
    }

    /** تبويبا «المراحل» و«المخطط الزمني»؛ «القائمة» هي صفحة المشاريع الأصلية. */
    public function board(Request $request): Response
    {
        $this->authorize('work.projects.view');
        $tab = $request->get('tab') === 'gantt' ? 'gantt' : 'phases';
        $projects = $this->projects(auth()->user());
        $rows = $projects->map(fn (Project $p) => $this->row($p));

        if ($tab === 'phases') {
            $page = $this->paginate($rows, $request);
            $rows = collect($page->items());
            $done = ClientAssignment::query()
                ->whereIn('client_id', $projects->pluck('client_id')->filter()->unique())
                ->whereNotNull('completed_at')
                ->get(['client_id', 'stage'])
                ->groupBy('client_id')
                ->map(fn (Collection $g) => $g->pluck('stage')->all());
            $rows = $page->setCollection($rows->map(fn (array $r) => [...$r, 'phases' => $this->phases($r, $done->get($r['client_id'], []))]))->withQueryString();
        }

        return Inertia::render('Work/ProjectManagement/Board', [
            'tab' => $tab,
            'projects' => $rows,
            'today' => now()->toDateString(),
            'projectCan' => $this->rowCan(auth()->user(), 'work.projects'),
        ]);
    }

    public function execution(Request $request): Response
    {
        $this->authorize('work.projects.view');
        $user = auth()->user();
        $tabs = array_values(array_filter([
            $user->can('work.tasks.view') ? 'tasks' : null,
            $user->can('assets.main.view') || $user->can('warehouses.movements.view') ? 'resources' : null,
            'partners',
        ]));
        $tab = in_array($request->get('tab'), $tabs, true) ? $request->get('tab') : $tabs[0];
        $projects = $this->projects($user);
        $data = [];

        if ($tab === 'tasks') {
            $projectId = $request->integer('project_id') ?: null;
            $query = $this->tasks($projects)->when($projectId, fn ($q) => $q->where('project_id', $projectId));
            $data['taskCounts'] = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $data['tasks'] = $query->with('project:id,name,code', 'assignedUser:id,name')
                ->orderByDesc('updated_at')->orderByDesc('id')
                ->paginate($this->perPage($request, 15))->withQueryString()
                ->through(fn (Task $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'status' => $t->status,
                    'project' => $t->project?->name,
                    'assignee' => $t->assignedUser?->name,
                    'due_date' => $t->due_date?->toDateString(),
                    'overdue' => $t->is_overdue,
                ]);
            $data['taskCan'] = $this->rowCan($user, 'work.tasks');
            $data['projectId'] = $projectId;
            $data['projectOptions'] = $this->options($projects);
            if ($user->can('work.tasks.create')) {
                $data['taskProjects'] = Project::query()->whereIn('id', $projects->pluck('id'))
                    ->with('teamMembers:id,name,email', 'projectManager:id,name,email')
                    ->orderBy('name')->get(['id', 'name', 'project_manager_id'])
                    ->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'assignable_users' => $p->assignableUsersForTasksPayload()]);
            }
        }

        if ($tab === 'resources') {
            // لا يوجد ربط أصل بمشروع: المعروض عهد مديري وأعضاء المشاريع
            if ($user->can('assets.main.view')) {
                $userIds = $projects->pluck('project_manager_id')
                    ->merge($projects->flatMap(fn (Project $p) => $p->teamMembers->pluck('id')))
                    ->filter()->unique();
                $data['assets'] = Asset::with('inventoryItem:id,name', 'assignedUser:id,name')
                    ->whereIn('assigned_to', $userIds)->latest('assigned_at')->latest('id')
                    ->paginate($this->perPage($request, 15), ['*'], 'assets_page')->withQueryString()
                    ->through(fn (Asset $a) => [
                        'id' => $a->id,
                        'name' => $a->inventoryItem?->name,
                        'tag' => $a->asset_tag,
                        'status' => $a->status_label,
                        'holder' => $a->assignedUser?->name,
                        'since' => $a->assigned_at?->toDateString(),
                    ]);
                $data['assetCan'] = $this->rowCan($user, 'assets.main') + ['return' => $user->can('assets.main.assign')];
                if ($user->can('assets.main.assign')) {
                    $data['assignForm'] = [
                        'assets' => Asset::available()->with('inventoryItem:id,name')->get()
                            ->map(fn (Asset $a) => ['id' => $a->id, 'name' => trim($a->inventoryItem?->name.' '.$a->asset_tag)]),
                        'holders' => User::query()->whereIn('id', $userIds)->orderBy('name')->get(['id', 'name']),
                    ];
                }
            }
            if ($user->can('warehouses.movements.view')) {
                $ids = $projects->pluck('id');
                // الصرف على مشروع مرئي (ومرتجعاته)، والصرف القديم بلا مشروع يظهر بالعميل؛ المعكوس لا يُعرض
                $materials = StockMovement::with('item:id,name,unit', 'client:id,name,company', 'project:id,name')
                    ->where(fn ($q) => $q
                        ->where(fn ($w) => $w->whereIn('project_id', $ids)
                            ->where(fn ($t) => $t->where('type', 'out')->orWhere('reference_type', ClientMaterialReturn::class)))
                        ->orWhere(fn ($w) => $w->whereNull('project_id')->where('type', 'out')
                            ->whereIn('client_id', $projects->pluck('client_id')->filter())))
                    ->whereNotIn('id', StockMovement::query()->where('reference_type', 'stock_movement')->select('reference_id'))
                    ->latest('movement_date')->latest('id');
                $data['all_ids'] = Inertia::lazy(fn () => (clone $materials)->limit(500)->pluck('id'));
                $data['materials'] = $materials->paginate($this->perPage($request, 15))->withQueryString()
                    ->through(fn (StockMovement $m) => [
                        'id' => $m->id,
                        'item' => $m->item?->name,
                        'unit' => $m->item?->unit,
                        'quantity' => abs($m->quantity),
                        'kind' => $m->reference_type === ClientMaterialReturn::class ? ($m->quantity > 0 ? 'مرتجع' : 'تعديل مرتجع') : 'صرف',
                        'project' => $m->project?->name,
                        'client' => $m->client?->company ?: $m->client?->name,
                        'date' => $m->movement_date?->toDateString(),
                        // نفس شرط العكس في StockMovementController: صرف بلا مرجع
                        'reversible' => $m->type === 'out' && $m->reference_type === null,
                    ]);
                // مسارا الصرف والتصدير داخل مجموعة تشترط عرض المخازن
                $data['canExportMovements'] = $user->can('warehouses.main.view');
                $data['canReverse'] = $user->can('warehouses.main.view') && $user->can('warehouses.movements.create');
                if ($user->can('warehouses.main.view') && $user->can('warehouses.movements.create')) {
                    $data['issueForm'] = [
                        'projects' => $projects->whereNotNull('client_id')
                            ->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name, 'client_id' => $p->client_id])->values(),
                        'items' => InventoryItem::orderBy('name')->get(['id', 'name', 'unit']),
                    ];
                }
            }
        }

        if ($tab === 'partners' && $user->can('warehouses.suppliers.view')) {
            $suppliers = SupplyOrder::with('supplier')
                ->whereNotNull('supplier_id')
                ->whereIn('client_id', $projects->pluck('client_id')->filter())
                ->get(['id', 'supplier_id', 'client_id', 'status'])
                ->groupBy('supplier_id')
                ->filter(fn (Collection $orders) => $orders->first()->supplier)
                ->map(fn (Collection $orders) => [
                    'id' => $orders->first()->supplier->id,
                    'name' => $orders->first()->supplier->name,
                    'category' => $orders->first()->supplier->category,
                    'phone' => $orders->first()->supplier->phone,
                    'status' => $orders->first()->supplier->status,
                    'orders' => $orders->count(),
                    'projects' => $projects->whereIn('client_id', $orders->pluck('client_id'))->pluck('name')->values(),
                ])->values();
            $data['all_ids'] = Inertia::lazy(fn () => $suppliers->take(500)->pluck('id'));
            $data['suppliers'] = $this->paginate($suppliers, $request)->withQueryString();
            $data['canCreateSupplier'] = $user->can('warehouses.suppliers.create');
            $data['canEditSupplier'] = $user->can('warehouses.suppliers.edit');
        }

        return Inertia::render('Work/ProjectManagement/Execution', ['tab' => $tab, 'tabs' => $tabs] + $data);
    }

    public function costs(Request $request): Response
    {
        $this->authorize('work.projects.view');
        $user = auth()->user();
        $moneyBlind = $user->isMoneyBlind();
        $tabs = array_values(array_filter([
            $moneyBlind ? null : 'costs',
            ! $moneyBlind && $user->can('work.contracts.view') ? 'contracts' : null,
            'documents',
        ]));
        $tab = in_array($request->get('tab'), $tabs, true) ? $request->get('tab') : $tabs[0];
        $projects = $this->projects($user);
        $projectId = $request->integer('project_id') ?: null;
        $selected = $projectId ? $projects->where('id', $projectId) : $projects;
        $data = [];

        if ($tab === 'costs') {
            $page = $this->paginate($selected->values(), $request);
            $data['rows'] = $page->setCollection($this->costRows(collect($page->items()), $user))->withQueryString();
            // مجموعة مسارات المالية تشترط لوحة المالية أيضاً
            $data['canCreateExpense'] = $user->can('finance.dashboard.view') && $user->can('finance.expenses.view') && $user->can('finance.expenses.create');
            $data['canApproveExpense'] = $user->can('finance.expenses.approve');
            $data['showEstimate'] = $user->canBoq('view');
            $data['showActual'] = $user->can('finance.expenses.view');
            $data['projectCan'] = $this->rowCan($user, 'work.projects');
        }

        if ($tab === 'contracts') {
            $contracts = $this->contractsOf($selected, $user)->with('project:id,name,code')->latest('id');
            $data['all_ids'] = Inertia::lazy(fn () => (clone $contracts)->limit(500)->pluck('id'));
            $data['canCreateContract'] = $user->can('work.contracts.create');
            $data['canExport'] = $user->can('work.contracts.export');
            $data['contractCan'] = $this->rowCan($user, 'work.contracts');
            $data['contracts'] = $contracts->paginate($this->perPage($request, 15))->withQueryString()
                ->through(fn (Contract $c) => [
                    'id' => $c->id,
                    'number' => $c->contract_number,
                    'subject' => $c->subject ?: $c->title,
                    'project' => $c->project?->name,
                    'value' => (float) $c->value,
                    'currency' => $c->currency,
                    'status' => $c->status_label,
                    'end_date' => $c->end_date?->toDateString(),
                ]);
        }

        if ($tab === 'documents') {
            $data['documents'] = $this->documentsOf($selected, $user);
            $data['canUpload'] = $user->can('work.projects.edit');
        }

        return Inertia::render('Work/ProjectManagement/Costs', [
            'tab' => $tab,
            'tabs' => $tabs,
            'projectId' => $projectId,
            'projectOptions' => $this->options($projects),
        ] + $data);
    }

    public function reports(Request $request): Response
    {
        $this->authorize('work.projects.view');
        $user = auth()->user();
        $all = $this->projects($user);
        $projectId = $request->integer('project_id') ?: null;
        $status = (string) $request->get('status', '');
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $from = (string) $request->get('from', '');
        $to = (string) $request->get('to', '');
        $selected = $all
            ->when($projectId, fn (Collection $c) => $c->where('id', $projectId))
            ->when($status !== '', fn (Collection $c) => $c->where('status', $status))
            // المشروع ضمن الفترة: بدأ قبل نهايتها، وإن كان مغلقاً فلم ينتهِ قبل بدايتها
            ->when($to !== '', fn (Collection $c) => $c->filter(fn (Project $p) => ($p->start_date ?? $p->created_at)->toDateString() <= $to))
            ->when($from !== '', fn (Collection $c) => $c->reject(fn (Project $p) => in_array($p->status, self::CLOSED, true) && $p->end_date && $p->end_date->toDateString() < $from))
            ->values();

        $taskStatus = $resources = null;
        if ($user->can('work.tasks.view')) {
            $tasks = $this->tasks($selected)->with('assignedUser:id,name')->get(['id', 'status', 'assigned_to', 'project_id', 'created_at']);
            $taskStatus = $tasks->countBy('status');
            $resources = $tasks->whereNotIn('status', self::CLOSED)
                ->countBy(fn (Task $t) => $t->assignedUser?->name ?? 'غير مسند')
                ->sortDesc()->take(15)
                ->map(fn (int $count, string $name) => ['name' => $name, 'count' => $count])->values();
        }

        return Inertia::render('Work/ProjectManagement/Reports', [
            'filters' => ['project_id' => $projectId, 'status' => $status, 'from' => $from, 'to' => $to],
            'projectOptions' => $this->options($all),
            'progress' => $selected->map(fn (Project $p) => $this->row($p))->values(),
            'costs' => $user->isMoneyBlind() ? null : $this->costRows($selected, $user),
            'showEstimate' => ! $user->isMoneyBlind() && $user->canBoq('view'),
            'taskStatus' => $taskStatus,
            'monthly' => $user->can('work.tasks.view') ? $this->monthlyCompleted($this->tasks($selected), $from, $to) : null,
            'resources' => $resources,
        ]);
    }

    /** المهام المكتملة في كل شهر: شهور الفترة (بحد 12)، وإلا آخر 6 أشهر. */
    private function monthlyCompleted(Builder $tasks, string $from = '', string $to = ''): Collection
    {
        $end = ($to !== '' ? Carbon::parse($to) : now())->startOfMonth();
        $start = $from !== '' ? Carbon::parse($from)->startOfMonth() : $end->copy()->subMonths(5);
        $count = min(12, max(1, (int) $start->diffInMonths($end) + 1));

        $done = $tasks->where('status', 'completed')
            ->whereDate('completed_at', '>=', $from !== '' ? $from : $start->toDateString())
            ->when($to !== '', fn ($q) => $q->whereDate('completed_at', '<=', $to))
            ->pluck('completed_at')
            ->countBy(fn ($d) => $d->format('Y-m'));

        return collect(range($count - 1, 0))->map(function (int $back) use ($done, $end) {
            $month = $end->copy()->subMonths($back)->format('Y-m');

            return ['month' => $month, 'count' => (int) $done->get($month, 0)];
        });
    }

    /** المشاريع التي يراها المستخدم، مع ما تحتاجه الصفحات. */
    private function projects(User $user): Collection
    {
        return Project::query()
            ->visibleTo($user)
            ->with([
                'client:id,name,company',
                'teamMembers:users.id',
                'tasks' => fn ($q) => $q->where('status', '!=', 'cancelled')->select(['id', 'project_id', 'status', 'progress']),
            ])
            ->withExists('contracts')
            ->latest('id')
            ->get();
    }

    public static function isPmPage(string $url): bool
    {
        return (bool) preg_match('#/projects/(overview|phases|execution|costs|reports)(\\?|$)#', $url);
    }

    /** أزرار تعديل/حذف الصف؛ حساب العميل للعرض فقط. */
    private function rowCan(User $user, string $prefix): array
    {
        $staff = $user->role !== 'client';

        return ['edit' => $staff && $user->can("$prefix.edit"), 'delete' => $staff && $user->can("$prefix.delete")];
    }

    private function tasks(Collection $projects)
    {
        return Task::query()->whereIn('project_id', $projects->pluck('id'));
    }

    /** ملفات المشاريع + مستندات عملائها (للعرض فقط، بنفس صلاحيات صفحة العميل). */
    private function documentsOf(Collection $projects, User $user): LengthAwarePaginator
    {
        $files = ProjectAttachment::with('project:id,name', 'uploader:id,name')
            ->whereIn('project_id', $projects->pluck('id'))->get()
            ->map(fn (ProjectAttachment $a) => [
                'id' => $a->id,
                'source' => 'project',
                'name' => $a->original_filename,
                'size' => $a->formatted_file_size,
                'project' => $a->project?->name,
                'uploader' => $a->uploader?->name,
                'date' => $a->created_at?->toDateString(),
                'at' => $a->created_at?->getTimestamp(),
                'view_url' => route('work.projects.attachments.view', ['project' => $a->project_id, 'attachment' => $a->id]),
                'download_url' => route('work.projects.attachments.download', ['project' => $a->project_id, 'attachment' => $a->id]),
                'delete_url' => $user->role !== 'client' && $user->can('work.projects.edit')
                    ? route('work.projects.attachments.destroy', ['project' => $a->project_id, 'attachment' => $a->id]) : null,
            ]);

        $clients = Client::query()
            ->whereIn('id', $projects->pluck('client_id')->filter()->unique())
            ->when($user->role === 'client', fn ($q) => $q->whereKey($user->resolveLinkedClientId()))
            ->get()
            ->filter(fn (Client $c) => $user->can('view', $c))
            ->keyBy('id');
        $hidden = ClientDocument::hiddenTypesFor($user);

        // shortcut: الدمج والترقيم في الذاكرة؛ يتحول لـ UNION لو المستندات بقت بالآلاف
        $all = $files->concat(ClientDocument::with('uploader:id,name')
            ->whereIn('client_id', $clients->keys())
            ->when($hidden, fn ($q) => $q->where(fn ($q) => $q->whereNull('file_type')->orWhereNotIn('file_type', $hidden)))
            ->get()
            ->map(fn (ClientDocument $d) => [
                'id' => $d->id,
                'source' => 'client',
                'name' => $d->name ?: $d->original_filename,
                'size' => $d->formatted_file_size,
                'project' => 'مستندات العميل: '.($clients[$d->client_id]->company ?: $clients[$d->client_id]->name),
                'uploader' => $d->uploader?->name,
                'date' => $d->created_at?->toDateString(),
                'at' => $d->created_at?->getTimestamp(),
                'view_url' => $d->download_url,
                'download_url' => $d->download_url,
                'delete_url' => $user->role !== 'client' && $user->can('update', $clients[$d->client_id])
                    ? route('clients.documents.delete', ['client' => $d->client_id, 'document' => $d->id]) : null,
            ]))->sortByDesc('at')->values();

        return $this->paginate($all, request())->withQueryString();
    }

    private function contractsOf(Collection $projects, User $user)
    {
        return Contract::query()
            ->whereIn('project_id', $projects->pluck('id'))
            ->when($user->role === 'client', fn ($q) => $q->where('client_id', $user->resolveLinkedClientId()));
    }

    /** صف بلا أي مبالغ. */
    private function row(Project $p): array
    {
        $end = $p->end_date?->toDateString();

        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'client_id' => $p->client_id,
            'client' => $p->client?->company ?: $p->client?->name,
            'status' => $p->status,
            'progress' => $p->status === 'completed' ? 100 : $p->progressFromLoadedTasks(),
            'start_date' => $p->start_date?->toDateString(),
            'end_date' => $end,
            'late' => $end !== null && $end < now()->toDateString() && ! in_array($p->status, self::CLOSED, true),
        ];
    }

    /** مراحل من مصادر مسجلة فقط: رحلة العميل للمعاينة والتصميم، وحالة المشروع للتنفيذ والتسليم. */
    private function phases(array $row, array $doneStages): array
    {
        $completed = $row['status'] === 'completed';
        $state = fn (bool $done, bool $current = false) => $done ? 'done' : ($current ? 'current' : 'none');

        return [
            'data' => $state($row['client_id'] !== null),
            'visit' => $state(in_array('visit', $doneStages, true)),
            'design' => $state((bool) array_intersect(['design2d', 'design3d'], $doneStages)),
            'execution' => $state($completed, $row['status'] === 'in_progress'),
            'delivery' => $state($completed),
        ];
    }

    /**
     * التكلفة التقديرية = من أحدث مقايسة مجمدة (بصلاحية عرض المقايسة)؛ قيمة العقد = العقود الموقعة وإلا ميزانية المشروع؛
     * الفعلي = المصروفات المعتمدة (والمدفوعة بعد الاعتماد). الفرق = التقديرية - الفعلي.
     * لا يُستدعى إلا لمن يرى الأرقام.
     */
    private function costRows(Collection $projects, User $user): Collection
    {
        $contracts = $user->can('work.contracts.view')
            ? $this->contractsOf($projects, $user)->whereIn('status', Contract::SIGNED_STATUSES)
                ->selectRaw('project_id, SUM(value) as total')->groupBy('project_id')->pluck('total', 'project_id')
            : collect();
        $expenses = $user->can('finance.expenses.view')
            ? Expense::query()->whereIn('project_id', $projects->pluck('id'))->whereIn('status', ['approved', 'paid'])
                ->selectRaw('project_id, SUM(amount) as total')->groupBy('project_id')->pluck('total', 'project_id')
            : null;

        $showEstimate = $user->canBoq('view');
        $estimates = $showEstimate
            ? ProjectBoq::query()->whereIn('id', ProjectBoq::query()->whereIn('project_id', $projects->pluck('id'))->selectRaw('MAX(id)')->groupBy('project_id'))
                ->pluck('estimated_cost', 'project_id')
            : collect();

        return $projects->map(function (Project $p) use ($user, $contracts, $expenses, $showEstimate, $estimates) {
            $hidden = $p->hidesBudgetFrom($user);
            $contract = $hidden ? null : ((float) ($contracts->get($p->id) ?: $p->budget_total) ?: null);
            $estimate = $hidden || $estimates->get($p->id) === null ? null : (float) $estimates->get($p->id);
            $actual = $expenses === null ? null : (float) $expenses->get($p->id, 0);

            return [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'currency' => $p->currency,
                'contract' => $contract,
                'actual' => $actual,
                // المفتاح غائب = محجوبة، null = لم تُحدد
            ] + (! $showEstimate || $hidden ? [] : [
                'estimate' => $estimate,
                'remaining' => $estimate !== null && $actual !== null ? $estimate - $actual : null,
                'spend_pct' => $estimate && $actual !== null ? (int) round($actual / $estimate * 100) : null,
            ]);
        })->values();
    }

    private function paginate(Collection $items, Request $request): LengthAwarePaginator
    {
        $perPage = $this->perPage($request, 15);
        $page = min(max(1, $request->integer('page', 1)), max(1, (int) ceil($items->count() / $perPage)));

        return new LengthAwarePaginator($items->forPage($page, $perPage)->values(), $items->count(), $perPage, $page, ['path' => $request->url()]);
    }

    private function options(Collection $projects): Collection
    {
        return $projects->map(fn (Project $p) => ['id' => $p->id, 'name' => $p->name])->values();
    }
}
