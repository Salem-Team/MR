<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientJourneyStage;
use App\Models\CrmOption;
use App\Models\LeadStatus;
use App\Models\LeadSubStatus;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Services\ClientDocumentRenewalCalendarService;
use App\Services\ClientPortalAccountService;
use App\Services\ClientService;
use App\Services\ClientWorkflowService;
use App\Services\StageFieldsService;
use App\Services\NotificationService;
use App\Support\ClientForm;
use App\Support\Exports\CsvExporter;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\LeadForm;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ClientController extends Controller
{
    use AuthorizesCrud;

    public function __construct(
        private readonly ClientService $clientService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        $this->authorize('viewAny', Client::class);
        abort_if($request->filled('potential') && ! $request->user()->can('leads.view'), 403);
        if ($request->query('potential') !== '1' && ! $request->user()->seesClientsPage()) {
            abort_unless($request->user()->can('leads.view'), 403);
            $request->session()->reflash();

            return redirect()->route('clients.index', [...$request->query(), 'potential' => 1]);
        }
        $data = $this->clientService->getIndexData($request);
        $data['can'] = $this->crudCan($request, [
            'create' => 'clients.create',
            'edit' => 'clients.edit',
            'delete' => 'clients.delete',
        ]);
        // crudCan يعيد create/edit/delete فقط
        $data['can']['assign'] = $data['can']['edit'] && $this->mayReassign($request->user());
        $data['can']['helpers'] = $this->mayReassign($request->user());
        $data['areas'] = $this->clientService->areaOptions();
        $data['client_form'] = ($request->query('potential') === '1' ? LeadForm::class : ClientForm::class)::get($request->user()->tenant_id);
        // نفس قاعدة التوزيع عند الحفظ، ليظهر المودريتور محدداً في فورم العميل الجديد
        $data['default_assignee_id'] = app(ClientWorkflowService::class)
            ->assignee('data', new Client(['tenant_id' => $request->user()->tenant_id]))?->id;

        $data['edit_form'] = $request->filled('edit')
            ? $this->editFormPayload(Client::findOrFail($request->integer('edit')))
            : null;

        $data['stage_options'] = collect(WorkflowStage::flow($request->user()->tenant_id))->map(fn (array $s, string $k) => ['title' => $s['name'], 'value' => $k])->values()->all();

        return Inertia::render('Clients/Index', $data);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): RedirectResponse
    {
        $this->authorize('create', Client::class);

        return redirect()->route('clients.index', ['new' => 1]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreClientRequest $request): RedirectResponse
    {
        $this->authorize('create', Client::class);

        [$client, $portalProvisioned, $plainPortalPassword] = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $createPortal = ! empty($data['create_portal_account']);
            $portalPassword = $data['portal_password'] ?? null;
            $forcePasswordChange = array_key_exists('portal_force_password_change', $data)
                ? (bool) $data['portal_force_password_change']
                : true;
            $portalProvisioned = false;

            unset(
                $data['create_portal_account'],
                $data['portal_force_password_change'],
                $data['portal_password'],
                $data['portal_password_confirmation'],
            );

            $authUser = $request->user();
            if ($authUser && $authUser->shouldScopeQueriesToBranch()) {
                $data['branch_id'] = $authUser->branch_id;
            }

            if (! empty($data['pipeline']) && empty($data['lead_status_id'])) {
                $data['lead_status_id'] = LeadStatus::query()->where('is_default', true)->value('id');
            }
            $helperIds = $this->mayReassign($request->user()) ? ($data['helper_ids'] ?? null) : null;
            // اختيار البداية للأدمن ومن يملك إعادة التعيين؛ غيرهم يبدأ من البيانات
            $entry = $this->mayReassign($request->user()) && ! empty($data['journey_entry'])
                ? [$data['journey_entry'], $data['journey_entry'] === '2d3d' ? $data['journey_cost_type'] : null] : [null, null];
            unset($data['pipeline'], $data['helper_ids'], $data['journey_entry'], $data['journey_cost_type']);

            $client = new Client($data);
            $client->journeyEntry = $entry;
            $client->save();
            ClientActivity::log($client->id, auth()->id(), 'client_created', 'تم إنشاء بيانات العميل');
            $this->syncAssignees($client, $helperIds, $client->assigned_to);
            if ($client->follow_up_at) {
                ClientActivity::log(
                    $client->id,
                    auth()->id(),
                    'follow_up_changed',
                    'موعد متابعة: '.$client->follow_up_at->timezone(config('app.timezone'))->format('Y-m-d H:i')
                );
            }

            if ($createPortal && is_string($portalPassword) && $portalPassword !== '') {
                app(ClientPortalAccountService::class)->provision($client, $portalPassword, auth()->id(), $forcePasswordChange);
                $portalProvisioned = true;
                ClientActivity::log(
                    $client->id,
                    auth()->id(),
                    'client_portal_created',
                    'تم إنشاء حساب دخول للعميل (دور عميل — الصلاحيات من إعدادات الدور ويمكن تعديلها)'
                );
            }

            return [$client, $portalProvisioned, $portalProvisioned ? (string) $portalPassword : null];
        });

        NotificationService::notifyUsersWithPermission(
            'leads.view',
            'activity',
            'عميل جديد',
            $client->name.($client->company ? ' – '.$client->company : ''),
            route('clients.show', $client),
            'عرض العميل'
        );

        ClientService::forgetIndexStatsCache();
        Cache::forget('clients_dropdown');

        $success = 'تم إنشاء العميل بنجاح.';
        if ($request->boolean('create_portal_account')) {
            $success .= ' تم تفعيل حساب الدخول للبوابة باسم الدخول: '.$client->portalUser()?->email.'.';
        }

        $redirect = redirect()
            ->route('clients.show', $client)
            ->with('success', $success);

        if ($portalProvisioned
            && is_string($plainPortalPassword)
            && $plainPortalPassword !== ''
            && $this->userMayViewClientPortalCredentials($request->user())) {
            $redirect->with('portal_credentials', [
                'email' => $client->portalUser()->email,
                'has_password' => true,
            ]);
        }

        return $redirect;
    }

    /**
     * Display the specified resource (Client Profile: full data, projects, invoices, contracts, documents, tickets).
     */
    public function show(Request $request, Client $client): InertiaResponse
    {
        $this->authorize('view', $client);

        $user = $request->user();
        $blind = (bool) $user?->isMoneyBlind(); // الأدوار العمياء مالياً: لا أرقام ولا مفاتيح مالية في الـprops

        $hiddenFileTypes = ClientDocument::hiddenTypesFor($user, $client);
        $client->loadCount([
            'projects',
            ...($blind ? [] : ['invoices', 'contracts']),
            'tickets',
            'documents' => fn ($q) => $q->where(fn ($q) => $q->whereNull('file_type')->orWhereNotIn('file_type', $hiddenFileTypes)),
        ]);
        $client->loadMissing(['leadStatus', 'qualifier:id,name', 'assignee:id,name', 'helpers:users.id,users.name']);
        $tasksCount = Task::whereHas('project', fn ($q) => $q->where('client_id', $client->id))->count();

        // رقم النسخة = ترتيب ملف التصميم بين ملفات نوعه (id)؛ آخر نسخة وحدها تقبل رد العميل
        $designs = [];
        foreach (['2d' => 'design2d', ClientWorkflowService::LABELS['design3d'] => 'design3d'] as $type => $stage) {
            $ids = $client->documents()->where('file_type', $type)->reorder('id')->pluck('id');
            $can = app(ClientWorkflowService::class)->mayReviewDesign($client, $user, $stage);
            foreach ($ids as $i => $id) {
                $designs[$id] = ['version' => $i + 1, 'can_review' => $can && $i === $ids->count() - 1];
            }
        }

        $documents = $client->documents()->with('uploader:id,name')
            ->when($blind, fn ($q) => $q->where(fn ($q) => $q->whereNull('file_type')->orWhereNotIn('file_type', $hiddenFileTypes)))
            ->latest()->limit(100)->get()->map(function ($doc) use ($designs) {
            return [
                'id' => $doc->id,
                'name' => $doc->name,
                'filename' => $doc->filename,
                'original_filename' => $doc->original_filename,
                'file_size' => $doc->file_size,
                'mime_type' => $doc->mime_type,
                'file_type' => $doc->file_type,
                'version' => $designs[$doc->id]['version'] ?? null,
                'review_status' => $doc->review_status,
                'review_note' => $doc->review_note,
                'can_review' => $designs[$doc->id]['can_review'] ?? false,
                'notes' => $doc->notes,
                'renew_at' => $doc->renew_at?->format('Y-m-d'),
                'renewal_title' => $doc->renewal_title,
                'renewal_description' => $doc->renewal_description,
                'has_calendar_reminder' => $doc->calendar_event_id !== null,
                'created_at' => $doc->created_at,
                'download_url' => $doc->download_url,
                'formatted_file_size' => $doc->formatted_file_size,
                'uploader' => $doc->uploader ? ['name' => $doc->uploader->name] : null,
            ];
        });

        $projects = $client->projects()->latest()->limit(50)->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'status' => $p->status,
                'status_label' => $p->status_label ?? $p->status,
                'progress' => $p->progress ?? 0,
                'start_date' => $p->start_date?->format('Y-m-d'),
                'end_date' => $p->end_date?->format('Y-m-d'),
                'url' => '/projects/'.$p->id,
                'edit_url' => '/projects/'.$p->id.'/edit',
            ];
        });

        $tasks = Task::with('project')
            ->whereHas('project', function ($q) use ($client) {
                $q->where('client_id', $client->id);
            })
            ->latest()
            ->limit(50)
            ->get()
            ->map(function ($task) {
                return [
                    'id' => $task->id,
                    'name' => $task->name,
                    'status' => $task->status,
                    'status_label' => $task->status_label ?? $task->status,
                    'priority' => $task->priority,
                    'progress' => $task->calculated_progress,
                    'due_date' => $task->due_date?->format('Y-m-d'),
                    'project' => $task->project ? [
                        'id' => $task->project->id,
                        'name' => $task->project->name,
                    ] : null,
                    'url' => '/work/tasks/'.$task->id,
                    'edit_url' => '/work/tasks/'.$task->id.'/edit',
                ];
            });

        $invoices = $blind ? null : $client->invoices()->latest('invoice_date')->limit(50)->get()->map(function ($inv) {
            return [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'total' => $inv->total,
                'currency' => $inv->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP'),
                'status' => $inv->status,
                'status_label' => $inv->status_label ?? $inv->status,
                'invoice_date' => $inv->invoice_date?->format('Y-m-d'),
                'due_date' => $inv->due_date?->format('Y-m-d'),
                'url' => '/finance/invoices/'.$inv->id,
                'edit_url' => '/finance/invoices/'.$inv->id.'/edit',
            ];
        });

        $contracts = $blind ? null : $client->contracts()->latest()->limit(50)->get()->map(function ($c) {
            return [
                'id' => $c->id,
                'contract_number' => $c->contract_number,
                'subject' => $c->subject,
                'value' => $c->value,
                'currency' => $c->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP'),
                'status' => $c->status,
                'status_label' => $c->status_label ?? $c->status,
                'start_date' => $c->start_date?->format('Y-m-d'),
                'end_date' => $c->end_date?->format('Y-m-d'),
                'url' => '/work/contracts/'.$c->id,
                'edit_url' => '/work/contracts/'.$c->id.'/edit',
            ];
        });

        $tickets = $client->tickets()->latest()->limit(50)->get()->map(function ($t) {
            return [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'subject' => $t->subject,
                'status' => $t->status,
                'status_label' => $t->status_label ?? $t->status,
                'priority' => $t->priority,
                'created_at' => $t->created_at?->toIso8601String(),
                'url' => '/tickets/'.$t->id,
            ];
        });

        $canCostQuotes = (bool) $user?->can('finance.price_quotes.view');
        $canEstimates = ! $blind && $user?->can('finance.estimates.view');
        $canBoq = ! $blind && $user?->canBoq();
        $canDeals = ! $blind && $user?->can('crm.deals.view');
        $extraProps = $blind
            ? ($canCostQuotes ? ['can_price_quotes' => true] : [])
            : ['can_price_quotes' => $canCostQuotes, 'can_estimates' => $canEstimates || $canBoq, 'can_deals' => (bool) $canDeals];
        $extraStats = [];

        if ($canDeals) {
            $extraStats['deals_count'] = $client->deals()->count();
            $extraProps['deals'] = $client->deals()->with('owner:id,name')->latest()->limit(50)->get()->map(fn ($d) => [
                'id' => $d->id,
                'title' => $d->title,
                'stage' => $d->stage,
                'stage_label' => $d->stage_label,
                'value' => $d->value,
                'currency' => $d->currency,
                'owner_name' => $d->owner?->name,
                'expected_close_date' => $d->expected_close_date?->format('Y-m-d'),
                'url' => route('crm.deals.show', $d->id),
            ]);
        }

        if ($canCostQuotes) {
            $extraStats['price_quotes_count'] = $client->priceQuotes()->count();
            $extraProps['priceQuotes'] = $client->priceQuotes()->latest()->limit(50)->get()->map(fn ($q) => [
                'id' => $q->id,
                'quote_number' => $q->quote_number,
                'status' => $q->status,
                'total' => $q->total,
                'currency' => $q->currency,
                'created_at' => $q->created_at?->toIso8601String(),
                'url' => route('finance.price-quotes.show', $q->id),
            ]);
        }

        if ($canEstimates || $canBoq) {
            // مقايسة رحلة العميل (client_boqs) أولًا ثم مقايسات المالية القديمة
            $boq = $canBoq ? $client->boq()->with('items')->first() : null;
            $extraStats['estimates_count'] = ($canEstimates ? $client->estimates()->count() : 0) + ($boq ? 1 : 0);
            $extraProps['estimates'] = collect($boq ? [[
                'id' => $boq->id,
                'number' => $boq->number,
                'status' => $boq->status,
                'status_label' => $boq->status === 'issued' ? 'نهائية' : 'مبدئية',
                'total' => $boq->totals()['total'],
                'currency' => 'EGP',
                'created_at' => $boq->created_at?->toIso8601String(),
                'url' => route('clients.boq.show', $client),
            ]] : [])->concat(! $canEstimates ? [] : $client->estimates()->latest()->limit(50)->get()->map(fn ($e) => [
                'id' => $e->id,
                'number' => $e->estimate_number,
                'status' => $e->status,
                'total' => $e->total,
                'currency' => $e->currency,
                'created_at' => $e->created_at?->toIso8601String(),
                'url' => route('finance.estimates.show', $e->id),
            ]));
        }

        $stats = [
            ...$extraStats,
            'projects_count' => $client->projects_count,
            'tasks_count' => $tasksCount,
            ...($blind ? [] : ['invoices_count' => $client->invoices_count, 'contracts_count' => $client->contracts_count]),
            'tickets_count' => $client->tickets_count,
            'documents_count' => $client->documents_count,
        ];

        $canHistory = $request->user()->isSuperAdminOrAdmin() || $request->user()->hasPermission('clients.history.view');
        $activities = ! $canHistory ? [] : $client->activities()->where('action', '!=', 'note')->when($blind, fn ($q) => $q->withoutFinance())->with('user:id,name')->orderBy('created_at', 'desc')->limit(100)->get()->map(fn ($a) => [
            'id' => $a->id,
            'action' => $a->action,
            'description' => $a->description,
            'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name] : null,
            'created_at' => $a->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Clients/Show', [
            'can_history' => $canHistory,
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'company' => $client->company,
                'activity_type' => $client->activity_type,
                'email' => $client->email,
                'phone' => $client->phone,
                'address' => $client->address,
                'website' => $client->website,
                'whatsapp' => $client->whatsapp,
                'facebook' => $client->facebook,
                'instagram' => $client->instagram,
                'tax_number' => $client->tax_number,
                'status' => $client->status,
                'notes' => $client->notes,
                'unit_type' => $client->unit_type,
                'unit_location' => $client->unit_location,
                'unit_finishing' => $client->unit_finishing,
                'unit_area' => $client->unit_area,
                'unit_labels' => ClientForm::for($client)::unitLabels($client->tenant_id),
                'custom_values' => $user->isPortalClient() ? [] : $this->customValues($client),
                'needs_data' => ClientWorkflowService::missingData($client),
                'project_names' => $client->project_names ?? [],
                'follow_up_at' => $client->follow_up_at?->toIso8601String(),
                'branch' => $client->branch ? ['id' => $client->branch->id, 'name' => $client->branch->name] : null,
                'initials' => $client->initials,
                'status_label' => $client->status_label,
                'status_color' => $client->status_color,
                'lead_status_id' => $client->lead_status_id,
                'loss_reason' => $client->loss_reason,
                'lead_sub_status' => $client->leadSubStatus?->name,
                'lead_status' => $client->leadStatus ? ['id' => $client->leadStatus->id, 'key' => $client->leadStatus->key, 'name' => $client->leadStatus->name, 'color' => $client->leadStatus->color] : null,
                'is_qualified' => $client->is_qualified,
                'qualified_at' => $client->qualified_at?->toIso8601String(),
                'qualifier_name' => $client->qualifier?->name,
                'source' => $client->source,
                'priority' => $client->priority,
                'assigned_to' => $client->assigned_to,
                'assignee_name' => $client->assignee?->name,
                'helper_ids' => $client->helperIds(),
                'helper_names' => $client->helpers->whereIn('id', $client->helperIds())->pluck('name')->values(),
                'creator_name' => $client->activities()->where('action', 'client_created')->with('user:id,name')->first()?->user?->name,
                'created_at' => $client->created_at,
                'updated_at' => $client->updated_at,
                'signed' => $client->isSigned(),
                'potential' => $user->can('leads.view') && ClientService::isPotential($client), // زر الرجوع لصفحته
                'read_only' => $client->isReadOnlyFor($request->user()),
                // ملاحظات ومعلومات داخلية لا تُرسل لحساب العميل
                ...($user->isPortalClient() ? ['notes' => null, 'priority' => null, 'loss_reason' => null, 'lead_sub_status' => null, 'assigned_to' => null, 'assignee_name' => null, 'helper_ids' => [], 'helper_names' => [], 'creator_name' => null, 'qualifier_name' => null] : []),
            ],
            'portal_credentials_view' => $this->portalCredentialsViewPayload($client),
            'edit_form' => $request->boolean('edit') && Gate::allows('update', $client) ? $this->editFormPayload($client) : null,
            'documents' => $documents,
            'projects' => $projects,
            'tasks' => $tasks,
            ...($blind ? [] : ['invoices' => $invoices, 'contracts' => $contracts]),
            'tickets' => $tickets,
            'stats' => $stats,
            'activities' => $activities,
            // استعلام مستقل حتى لا تسقط الملاحظات خارج آخر 100 نشاط
            'note_history' => $client->activities()->where('action', 'note')->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()->map(fn ($a) => [
                'id' => $a->id,
                'note' => $a->description,
                'user_name' => $a->user?->name,
                'created_at' => $a->created_at?->toIso8601String(),
            ]),
            'lead_statuses' => LeadStatus::ordered(LeadStatus::query()->where('is_active', true)->with('subStatuses:id,lead_status_id,name')),
            'activity_types' => CrmOption::names('activity_type'),
            'loss_reasons' => CrmOption::names('loss_reason'),
            'sources' => CrmOption::names('lead_source'),
            'priorities' => CrmOption::names('priority'),
            'journey' => $this->journeyPayload($client, $blind),
            'workflow' => $this->workflowPayload($client, $user),
            'visible_stages' => $this->visibleStagesFor($client, $user),
            'can_workflow' => $user->isSuperAdminOrAdmin() || $client->assignments()->whereNull('completed_at')->heldBy($user)->get()->contains(fn ($a) => $user->canStageFor($client, $a->stage, 'act')),
            'stage_permissions' => collect(WorkflowStage::forClient($client))->mapWithKeys(fn ($v, $k) => [$k => array_values(array_filter(['view', 'act', 'note', 'reassign', 'rewind'], fn ($a) => $user->canStageFor($client, $k, $a)))])->all(),
            'can_assign' => Gate::allows('update', $client) && $this->mayReassign($user),
            'can_manage_workflow' => (bool) $user->isSuperAdminOrAdmin(),
            'can_set_entry' => $this->mayReassign($user),
            'can_start_journey' => $user->isSuperAdminOrAdmin() && ! $client->assignments()->exists(),
            'sales_owners' => Gate::allows('update', $client) ? $this->salesOwners($client) : [],
            ...($user->isPortalClient() ? ['note_history' => [], 'activities' => [], 'sales_owners' => []] : []),
            ...$extraProps,
        ]);
    }

    /** حقول الفورمين معاً: ما كُتب والعميل محتمل يبقى ظاهراً بعد تحوله لعميل، والعكس. */
    private function customValues(Client $client): array
    {
        $form = ClientForm::for($client);
        $other = $form === LeadForm::class ? ClientForm::class : LeadForm::class;

        return collect([...$form::customValues($client), ...$other::customValues($client)])->unique('key')
            ->map(fn (array $row) => \Illuminate\Support\Arr::except($row, 'key'))->values()->all();
    }

    /** التعديل يتم في فورم العميل نفسه فوق صفحة العميل. */
    public function edit(Client $client): RedirectResponse
    {
        $this->authorize('update', $client);

        return redirect()->route('clients.show', ['client' => $client, 'edit' => 1]);
    }

    /** بيانات فورم تعديل العميل (نفس أسماء خصائص ClientCreateDialog). */
    private function editFormPayload(Client $client): array
    {
        $this->authorize('update', $client);
        $user = auth()->user();
        $locked = (bool) ($user?->shouldScopeQueriesToBranch() ?? false);

        return [
            // بتوقيت التطبيق لا UTC: الفورم يعيد إرسال الوقت بدون منطقة زمنية
            'client' => [...$client->toArray(), 'helper_ids' => $client->helperIds(), 'follow_up_at' => $client->follow_up_at?->toIso8601String()],
            'branches' => Branch::query()->select('id', 'name', 'code')->orderBy('name')->get(),
            'client_form' => ClientForm::for($client)::get($user?->tenant_id),
            ...$this->leadStageFormData(),
            'branch_selection_locked' => $locked,
            'locked_branch_id' => $locked ? $user?->branch_id : null,
            'can_helpers' => $this->mayReassign($user),
        ];
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateClientRequest $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);

        $validated = $request->validated();
        $portalPassword = $validated['portal_password'] ?? null;
        $portalForcePasswordChange = array_key_exists('portal_force_password_change', $validated)
            ? (bool) $validated['portal_force_password_change']
            : null;
        unset(
            $validated['portal_password'],
            $validated['portal_password_confirmation'],
            $validated['portal_force_password_change'],
        );

        if ($request->user()?->shouldScopeQueriesToBranch()) {
            $validated['branch_id'] = $request->user()->branch_id;
        }

        $portalUpdated = false;
        $portalPasswordUpdated = false;

        $helperIds = $this->mayReassign($request->user()) ? ($validated['helper_ids'] ?? null) : null;
        unset($validated['helper_ids']);

        DB::transaction(function () use ($client, $validated, $helperIds) {
            $previousAssignee = $client->assigned_to;
            $client->update($validated);
            $this->syncAssignees($client, $helperIds, $previousAssignee);
            ClientActivity::log($client->id, auth()->id(), 'client_updated', 'تم تحديث بيانات العميل');
            if ($client->wasChanged('follow_up_at')) {
                $msg = $client->follow_up_at
                    ? 'تم تحديد موعد متابعة: '.$client->follow_up_at->timezone(config('app.timezone'))->format('Y-m-d H:i')
                    : 'تم إلغاء موعد المتابعة';
                ClientActivity::log($client->id, auth()->id(), 'follow_up_changed', $msg);
            }
            $client->refresh();
        });

        DB::transaction(function () use ($client, $portalPassword, $portalForcePasswordChange, &$portalUpdated, &$portalPasswordUpdated): void {
            $hasPassword = is_string($portalPassword) && $portalPassword !== '';
            if ($hasPassword) {
                abort_unless($this->userMayViewClientPortalCredentials(), 403);
            }
            $portalUser = $client->portalUser();
            if ($portalUser === null) {
                if ($hasPassword) {
                    app(ClientPortalAccountService::class)->provision($client, $portalPassword, auth()->id(), $portalForcePasswordChange ?? true);
                    ClientActivity::log($client->id, auth()->id(), 'client_portal_created', 'تم إنشاء حساب دخول للعميل');
                    $portalUpdated = $portalPasswordUpdated = true;
                }

                return;
            }

            $portalPatch = [];
            if (is_string($portalPassword) && $portalPassword !== '') {
                $portalPatch['password'] = Hash::make($portalPassword);
                $portalPatch['portal_password_recoverable'] = $portalPassword;
                $portalForcePasswordChange ??= true;
                $portalPasswordUpdated = true;
            }
            if ($portalForcePasswordChange !== null) {
                $portalPatch['must_change_password'] = $portalForcePasswordChange;
            }
            if ($portalPatch === []) {
                return;
            }

            $portalUser->forceFill($portalPatch)->save();
            $portalUpdated = true;
        });

        ClientService::forgetIndexStatsCache();
        Cache::forget('clients_dropdown');

        $success = 'تم تحديث العميل بنجاح.';
        if ($portalUpdated && $portalPasswordUpdated) {
            $success .= ' تم تحديث إعدادات بوابة العميل وكلمة المرور.';
        } elseif ($portalUpdated) {
            $success .= ' تم تحديث إعدادات بوابة العميل.';
        }

        return redirect()
            ->route('clients.show', $client)
            ->with('success', $success);
    }

    /** @return array{lead_statuses: mixed, sales_users: mixed, crm_options: array<string, array<int, string>>} */
    /** نفس شرط مسار الإسناد؛ يُستخدم لإظهار الزر ولحماية الطلب. */
    private function mayReassign(User $user): bool
    {
        return $user->isSuperAdminOrAdmin() || $user->hasPermission('workflow.reassign');
    }

    private function leadStageFormData(): array
    {
        return [
            'lead_statuses' => LeadStatus::ordered(LeadStatus::query()->where('is_active', true)->with('subStatuses:id,lead_status_id,name')),
            'sales_users' => User::flagSales(User::query()->select('id', 'name')->orderBy('name')->limit(500)->get()),
            'crm_options' => [
                'lead_source' => CrmOption::names('lead_source'),
                'loss_reason' => CrmOption::names('loss_reason'),
                'priority' => CrmOption::names('priority'),
                'area' => $this->clientService->areaOptions(),
                'unit_type' => CrmOption::names('unit_type'),
                'unit_finishing' => CrmOption::names('unit_finishing'),
            ],
        ];
    }

    public function updateLeadStatus(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $data = $request->validate([
            'lead_status_id' => ['required', 'integer', LeadStatus::activeRule($client->lead_status_id)],
            'loss_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => $request->integer('lead_status_id') !== (int) $client->lead_status_id
                && LeadStatus::requiresLossReason($request->integer('lead_status_id') ?: null))],
        ], ['lead_status_id.required' => 'مرحلة المتابعة مطلوبة', 'loss_reason.required' => 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة']);
        $client->update(array_filter($data));
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث مرحلة المتابعة');
    }

    public function assign(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        abort_unless($this->mayReassign($request->user()), 403); // نفس قيد إعادة تعيين الرحلة
        $this->applyAssignee($client, $request->validate($this->assigneeRules($request)));
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث المسؤول');
    }

    public function bulkAssign(Request $request): RedirectResponse
    {
        abort_unless($this->mayReassign($request->user()), 403);
        $rules = $this->assigneeRules($request);
        $data = $request->validate($request->input('mode') === 'distribute'
            ? ['user_ids' => ['required', 'array', 'min:1'], 'user_ids.*' => ['integer', 'distinct', ...$rules['helper_ids.*']]]
            : [...$rules, 'assigned_to' => ['present', ...$rules['assigned_to']]]);
        // التوزيع بالدور يتبع ترتيب ids كما أُرسلت
        $order = array_flip(array_map('intval', (array) $request->input('ids')));
        $clients = $this->bulkClients($request, 'update')->sortBy(fn (Client $client) => $order[$client->id])->values();

        DB::transaction(fn () => $clients->each(fn (Client $client, int $i) => $this->applyAssignee($client, isset($data['user_ids'])
            ? ['assigned_to' => (int) $data['user_ids'][$i % count($data['user_ids'])], 'helper_ids' => []]
            : $data)));
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث المسؤول لـ '.$clients->count().' عميل');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $clients = $this->bulkClients($request, 'delete');

        DB::transaction(fn () => $clients->each(fn (Client $client) => $this->softDelete($client)));
        ClientService::forgetIndexStatsCache();
        Cache::forget('clients_dropdown');

        return back()->with('success', 'تم حذف '.$clients->count().' عميل');
    }

    /** العملاء المحددون؛ أي عميل خارج صلاحية المستخدم يرفض العملية كلها. */
    private function bulkClients(Request $request, string $ability): \Illuminate\Support\Collection
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $clients = Client::query()->whereIn('id', $ids)->get();
        $clients->each(fn (Client $client) => $this->authorize($ability, $client));

        return $clients;
    }

    private function assigneeRules(Request $request): array
    {
        $exists = Rule::exists('users', 'id')->where('tenant_id', $request->user()->tenant_id);

        return [
            'assigned_to' => ['nullable', $exists],
            'helper_ids' => ['sometimes', 'array'],
            'helper_ids.*' => ['integer', $exists],
        ];
    }

    private function applyAssignee(Client $client, array $data): void
    {
        $previous = $client->assigned_to;
        $client->update(\Illuminate\Support\Arr::except($data, 'helper_ids'));
        $this->syncAssignees($client, $data['helper_ids'] ?? null, $previous);
    }

    /** يزامن المساعدين بعد حفظ العميل ويسجل أي تغيير في الإسناد. */
    private function syncAssignees(Client $client, ?array $helperIds, int|string|null $previous): void
    {
        $primaryChanged = (int) $previous !== (int) $client->assigned_to;
        if (! $client->syncHelpers($helperIds, $primaryChanged) && ! $primaryChanged) {
            return;
        }

        $assigneeName = $client->assigned_to
            ? (User::query()->whereKey($client->assigned_to)->value('name') ?? '#'.$client->assigned_to)
            : 'غير مسند';
        $helpers = $client->helpers()->whereKeyNot($client->assigned_to ?? 0)->pluck('name')->implode('، ');
        ClientActivity::log(
            $client->id,
            auth()->id(),
            'assignment_changed',
            'تم إسناد العميل إلى: '.$assigneeName.($helpers !== '' ? " (مساعدين: {$helpers})" : '')
        );
    }

    public function updateClassification(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $client->update($request->validate([
            'priority' => ['sometimes', 'nullable', 'string', CrmOption::activeRule('priority', $client->priority)],
            'source' => ['sometimes', 'nullable', 'string', CrmOption::activeRule('lead_source', $client->source)],
        ]));
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تحديث بيانات العميل');
    }

    /** "خلصت": الخدمة تفرض المسؤول والشروط (403/422)؛ stage اختياري لمنع الضغط المكرر. */
    public function completeStage(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $data = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(WorkflowStage::forClient($client)))],
            'visit_at' => ['nullable', 'date_format:Y-m-d H:i'],
            'visit_location' => ['nullable', 'string', 'max:2048'],
        ]);

        $openStage = $data['stage'] ?? \App\Models\ClientAssignment::query()->where('client_id', $client->id)->whereNull('completed_at')->value('stage');
        $this->authorizeStage($client, $openStage, 'act');

        $meta = ($data['stage'] ?? 'booking') === 'booking' && ! empty($data['visit_at']) ? ['visit_at' => $data['visit_at']] : [];
        $next = $workflow->complete($client, auth()->user(), $data['stage'] ?? null, $meta);
        if ($openStage === 'visit') {
            // بعد الرد: التوليد قد يأخذ دقيقة فلا ينتظره المهندس
            defer(fn () => app(\App\Services\InspectionCardService::class)->generateQuietly($client, $request->user()));
        }
        if ($openStage === 'booking' && ! empty($data['visit_location'])) {
            $client->update(['visit_location' => $data['visit_location']]);
        }
        ClientService::forgetIndexStatsCache();

        return $this->afterStageMove($request, $client)->with('success', 'تم إنهاء المرحلة'.($next?->user_id ? ' وإسناد «'.($to = $workflow->handover($client, $next->stage))['label'].'» إلى '.($to['department'] ?? $to['receiver']) : ''));
    }

    public function saveStageFields(Request $request, Client $client, StageFieldsService $fields): RedirectResponse
    {
        $this->authorize('view', $client);
        $stage = $request->validate(['stage' => ['required', Rule::in($this->visibleStagesFor($client, $request->user()))]])['stage'];
        $this->authorizeStage($client, $stage, 'act');
        $fields->save($client, $stage, $request->all(), $request->user());

        return back()->with('success', 'تم حفظ بيانات المرحلة');
    }

    /** مراحل صلاحيته، ومعها المرحلة المسندة إليه على هذا العميل. */
    private function visibleStagesFor(Client $client, User $user): array
    {
        $workflow = app(ClientWorkflowService::class);

        $all = WorkflowStage::forClient($client);
        $active = array_keys(array_filter($all, fn (array $s) => $s['active']));
        $visible = [...array_intersect($active, $workflow->visibleStages($user, $client->tenant_id)), ...$workflow->heldStages($client, $user)];

        return array_values(array_intersect(array_keys($all), $visible));
    }

    /** إجراء على مرحلة بصلاحيتها (clients.stage.<key>.<action>). */
    private function authorizeStage(Client $client, ?string $stage, string $action): void
    {
        abort_if($stage && ! auth()->user()->canStageFor($client, $stage, $action), 403, 'لا تملك صلاحية هذا الإجراء في المرحلة');
    }

    /** لا نعيده لصفحة لم تعد متاحة له (مبيعات بعد الاتفاق، المكتب الفني بعد مرحلته). */
    private function afterStageMove(Request $request, Client $client): RedirectResponse
    {
        return match (true) {
            ! $client->isVisibleTo($request->user()), $client->isReadOnlyFor($request->user()) => redirect()->route('clients.index'),
            $request->user()->hasRestriction('clients.profile.hidden') => redirect('/technical-office'),
            default => back(),
        };
    }

    public function updateVisitLocation(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('view', $client);
        abort_unless($this->maySetVisitLocation($client, $request->user()), 403);
        $data = $request->validate(['visit_location' => ['required', 'string', 'max:2048']], ['visit_location.required' => 'اللوكيشن مطلوب']);

        $client->update($data);
        ClientActivity::log($client->id, $request->user()->id, 'workflow_updated', 'لوكيشن المعاينة: '.$data['visit_location']);

        return back()->with('success', 'تم حفظ اللوكيشن');
    }

    /** الإدارة دائماً، أو صاحب مرحلة الاتفاق/المعاينة المفتوحة. */
    private function maySetVisitLocation(Client $client, User $user): bool
    {
        return $user->isSuperAdminOrAdmin() || $user->hasPermission('workflow.reassign')
            || $client->assignments()->whereNull('completed_at')->whereIn('stage', ['booking', 'visit'])->heldBy($user)->exists();
    }

    public function recordVisitFee(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'visit', 'act');
        $data = $request->validate(['amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999']]);
        $workflow->recordVisitFee($client, (float) $data['amount'], $request->user());

        return back()->with('success', 'تم تسجيل رسوم المعاينة');
    }

    public function recordMeeting(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'meeting', 'act');
        $workflow->recordMeeting($client, $request->validate([
            'meeting_at' => ['sometimes', 'nullable', 'date_format:Y-m-d H:i'],
            'meeting_mode' => ['sometimes', 'nullable', Rule::in(['online', 'offline'])],
            'cost_type' => ['sometimes', 'nullable', Rule::in(array_keys(ClientWorkflowService::COST_TYPES))],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'outcome' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'held' => ['sometimes', 'boolean'],
            'attendee_id' => ['sometimes', 'nullable', 'integer', Rule::in($workflow->meetingAttendees($client->tenant_id)->pluck('id'))],
        ]), $request->user());

        return back()->with('success', 'تم حفظ بيانات الاجتماع');
    }

    public function recordPrice3d(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'price3d', 'act');
        $data = $request->validate(['amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999']]);
        $workflow->recordPrice3d($client, (float) $data['amount'], $request->user());

        return back()->with('success', 'تم تسجيل عرض سعر 3D');
    }

    public function payPrice3d(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'price3d', 'act');
        $data = $request->validate(['amount' => ['required', 'numeric']] + \App\Services\Finance\BankAccountChoice::collectRules($request->string('payment_method')->toString()));
        $workflow->payPrice3d($client, (float) $data['amount'], $request->user(), $data);

        return back()->with('success', 'تم تأكيد استلام المبلغ');
    }

    public function waiveVisitFee(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'visit', 'act');
        $workflow->waiveVisitFee($client, $request->user());

        return back()->with('success', 'تم تسجيل المعاينة مجانية');
    }

    public function offerSent(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $this->authorizeStage($client, 'offer', 'act');
        $data = $request->validate(['channel' => ['nullable', 'in:email,whatsapp']]);
        $workflow->markOfferSent($client, $request->user(), $data['channel'] ?? 'email');

        return back()->with('success', 'تم تأكيد الإرسال للعميل');
    }

    public function reassignStage(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $data = $request->validate(['user_id' => ['required', 'integer']] + \Illuminate\Support\Arr::except($this->assigneeRules($request), 'assigned_to'));
        $previous = $client->assigned_to;
        $open = $client->assignments()->whereNull('completed_at')->latest('id')->first();
        // مدير القسم يختار مسؤول المرحلة فقط، بلا مساعدين
        $managerOnly = $open && $workflow->departmentCandidates($client, $open, auth()->user()) !== null;

        $workflow->reassign($client, User::query()->withoutGlobalScope('tenant')->where('tenant_id', $client->tenant_id)->findOrFail($data['user_id']), auth()->user());
        // الصلاحية داخل reassign: الأدمن أو صلاحية إعادة التعيين أو مدير قسم المرحلة
        $this->syncAssignees($client->refresh(), $managerOnly ? null : ($data['helper_ids'] ?? null), $previous);
        ClientService::forgetIndexStatsCache();

        return $this->afterStageMove($request, $client)->with('success', 'تم تغيير المسؤول');
    }

    public function rewindStage(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(WorkflowStage::forClient($client)))]]);

        $workflow->rewind($client, $data['stage'], auth()->user());
        ClientService::forgetIndexStatsCache();

        return $this->afterStageMove($request, $client)->with('success', 'تم إرجاع العميل للمرحلة');
    }

    public function endJourney(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        abort_unless($this->mayEndJourney($request->user()), 403);
        $data = $request->validate(['stage' => ['required', 'string'], 'reason' => ['nullable', 'string', 'max:500']]);

        $workflow->end($client, $request->user(), $data['stage'], $data['reason'] ?? null);
        ClientService::forgetIndexStatsCache();

        return $this->afterStageMove($request, $client)->with('success', 'تم إنهاء رحلة العميل');
    }

    private function mayEndJourney(User $user): bool
    {
        return $user->isSuperAdminOrAdmin() || $user->hasPermission('clients.end_journey');
    }

    /** بدء الرحلة (مرحلة البيانات): للأدمن ومن يملك clients.create (المودريتور). */
    public function startJourney(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $request->validate(['stage' => ['nullable', Rule::in(['data'])]]);
        $user = auth()->user();
        abort_unless($user->isSuperAdminOrAdmin() || $user->can('clients.create'), 403);

        $workflow->start($client);
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم بدء رحلة العميل');
    }

    /** «العميل معاه إيه؟» لعميل قائم: للأدمن ومن يملك إعادة التعيين. */
    public function enterJourney(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        abort_unless($this->mayReassign($request->user()), 403);
        $data = $request->validate([
            'entry' => ['required', Rule::in(array_keys(ClientWorkflowService::ENTRIES))],
            'cost_type' => ['nullable', 'required_if:entry,2d3d', Rule::in(array_keys(ClientWorkflowService::COST_TYPES))],
        ], ['cost_type.required_if' => 'اختر طريقة التسعير']);

        $workflow->enter($client, $data['entry'], $data['entry'] === '2d3d' ? $data['cost_type'] : null, $request->user());
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم نقل العميل');
    }

    /** مخرجات المرحلة (ملفات التصميم، تواريخها) لمسؤول المرحلة المفتوحة أو الأدمن؛ العميل بلا رحلة كما كان. */
    /** ملف مرحلة: تسمية مرحلة من الرحلة أو سير العمل أو 2d/3d. */
    private function isStageFileType(?string $type): bool
    {
        return in_array($type, [...ClientJourneyStage::STAGES, ...ClientWorkflowService::LABELS, '2d', '3d'], true);
    }

    private function authorizeStageOutputs(Client $client, ?string $fileType = null): void
    {
        $user = auth()->user();
        abort_if(in_array($fileType, ClientDocument::hiddenTypesFor($user), true), 403);
        $open = $client->assignments()->whereNull('completed_at')->latest('id')->first();
        // ملف مرحلة سير العمل يخص المرحلة المفتوحة فقط (الأدمن مستثنى)
        $stage = array_search($fileType, ClientWorkflowService::LABELS, true) ?: null;
        abort_if($stage && $open && $open->stage !== $stage
            && ! in_array($stage, \App\Models\WorkflowStage::mergedKeys($client, $open->stage), true) && ! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('workflow.reassign'), 403, 'هذه المرحلة ليست مفتوحة');
        abort_if($open && ! $user->isSuperAdminOrAdmin() && ! $user->hasPermission('workflow.reassign') && ! app(ClientWorkflowService::class)->holds($open, $user), 403, 'هذه المرحلة ليست مسؤوليتك');
    }

    /** مستخدمو نفس المستأجر النشطون (دون حسابات بوابة العملاء). */
    private function salesOwners(Client $client): \Illuminate\Support\Collection
    {
        return User::query()->where('tenant_id', $client->tenant_id ?? auth()->user()->tenant_id)
            ->where('status', 'active')->where('role', '!=', 'client')
            ->with('roles:roles.id,name,name_ar')->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->roles->isEmpty() ? $u->name : $u->name.' — '.$u->roles->map(fn ($r) => $r->name_ar ?: $r->name)->join('، ')]);
    }

    public function storeActivity(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $data = $request->validate([
            'type' => ['required', 'string', CrmOption::activeRule('activity_type')],
            'note' => ['required', 'string', 'max:2000'],
            'follow_up_at' => ['nullable', 'date'],
            'no_follow_up' => ['boolean'],
            'lead_status_id' => ['nullable', 'integer', LeadStatus::activeRule($client->lead_status_id)],
            'lead_sub_status_id' => ['nullable', 'integer', LeadSubStatus::belongsToStageRule($request->integer('lead_status_id') ?: $client->lead_status_id)],
            'loss_reason' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => LeadStatus::requiresLossReason($request->integer('lead_status_id') ?: null))],
        ], ['loss_reason.required' => 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة', 'type.required' => 'نوع النشاط مطلوب', 'note.required' => 'الملاحظة مطلوبة']);

        DB::transaction(function () use ($client, $data) {
            // النص يُحفظ في الملاحظات؛ النشاط يسجل الإجراء فقط
            ClientActivity::log($client->id, auth()->id(), $data['type'], '');
            $client->addNote($data['note']);
            // الحقول الفارغة لا تمسح القيم الحالية
            $client->update(array_filter([
                'follow_up_at' => $data['follow_up_at'] ?? null,
                'lead_status_id' => $data['lead_status_id'] ?? null,
                'lead_sub_status_id' => $data['lead_sub_status_id'] ?? null,
                'loss_reason' => $data['loss_reason'] ?? null,
            ]));
            // «لم يحدد» اختيار صريح: يمسح الموعد السابق حتى لا يظهر العميل كمتأخر
            if ($data['no_follow_up'] ?? false) {
                $client->update(['follow_up_at' => null]);
            }
            if ($client->wasChanged('follow_up_at')) {
                ClientActivity::log($client->id, auth()->id(), 'follow_up_changed', $client->follow_up_at
                    ? 'تم تحديد موعد متابعة: '.$client->follow_up_at->timezone(config('app.timezone'))->format('Y-m-d H:i')
                    : 'تم إلغاء موعد المتابعة');
            }
        });
        ClientService::forgetIndexStatsCache();

        return back()->with('success', 'تم تسجيل النشاط');
    }

    public function storeNote(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']], ['note.required' => 'الملاحظة مطلوبة']);

        DB::transaction(fn () => $client->addNote($data['note']));

        return back()->with('success', 'تمت إضافة الملاحظة');
    }

    /** ملاحظة أي موظف على مرحلة في رحلة العميل؛ سجل لا يُستبدل. */
    public function storeStageNote(Request $request, Client $client, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        $data = $request->validate([
            'stage' => ['required', \Illuminate\Validation\Rule::in($this->visibleStagesFor($client, $request->user()))],
            'note' => ['required', 'string', 'max:2000'],
        ], ['note.required' => 'الملاحظة مطلوبة']);
        $this->authorizeStage($client, $data['stage'], 'note');
        if ($request->user()->hasRestriction('clients.profile.hidden')) {
            abort_unless(in_array($data['stage'], $workflow->heldStages($client, $request->user()), true), 403, 'هذه المرحلة ليست مسؤوليتك');
        }

        ClientActivity::log($client->id, $request->user()->id, 'stage_note', '«'.ClientWorkflowService::logLabel($client->tenant_id, $data['stage']).'»: '.$data['note'], oldValue: $data['note'], newValue: $data['stage']);

        return back()->with('success', 'تمت إضافة الملاحظة');
    }

    public function updateJourneyStage(Request $request, Client $client, string $stage): RedirectResponse
    {
        $this->authorize('update', $client);
        abort_unless(isset(ClientJourneyStage::STAGES[$stage]), 404);
        // المراحل الثابتة القديمة تقابل مراحل سير العمل
        $this->authorizeStage($client, ['site_visit' => 'visit', 'design' => 'design2d', 'drawings' => 'design3d', 'pricing' => 'price3d', 'boq' => 'materials'][$stage] ?? null, 'act');
        $this->authorizeStageOutputs($client);
        $data = $request->validate([
            'completed_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($client, $stage, $data) {
            $row = $client->journeyStages()->updateOrCreate(['stage' => $stage], $data);
            if (! $row->wasRecentlyCreated && ! $row->wasChanged()) {
                return;
            }
            $description = ClientJourneyStage::STAGES[$stage].': '
                .($row->completed_at ? 'تم الإنجاز بتاريخ '.$row->completed_at->format('Y-m-d') : 'لم تنجز بعد')
                .($row->note ? ' — '.$row->note : '');
            ClientActivity::log($client->id, auth()->id(), 'journey_updated', $description);
        });

        return back()->with('success', 'تم تحديث رحلة العميل');
    }

    /** @return array<int, array{key: string, label: string, completed_at: ?string, note: ?string}> */
    private function workflowPayload(Client $client, User $user): array
    {
        $visible = $this->visibleStagesFor($client, $user);
        $all = WorkflowStage::forClient($client);
        $last = array_key_last(array_filter($all, fn (array $s) => $s['active']));
        $open = $client->assignments()->whereNull('completed_at')->latest('id')->first();
        $privileged = $user->isSuperAdminOrAdmin() || $user->hasPermission('workflow.reassign');
        // الرجوع والإنجاز يعلّمان meta.returned؛ الصفوف الأقدم من العلامة تُستنتج من ترتيب المراحل الأصلي (لا يتأثر بإعادة الترتيب)
        $rows = $client->assignments()->with('user:id,name')->orderBy('id')->get();
        $order = array_flip(array_keys(ClientWorkflowService::STAGES));
        $returned = $rows->filter(fn ($a, $i) => empty($a->meta['sent_to_client']) && ($a->meta['returned']
            ?? (isset($rows[$i + 1]) && ($order[$rows[$i + 1]->stage] ?? 99) < ($order[$a->stage] ?? 0))))->pluck('id')->flip();

        // المدمج يتبع هدفه في الرؤية، ومرحلتا التسعير والعرض تبقيان محجوبتين عمّن لا يرى الأرقام
        $merged = collect($visible)->mapWithKeys(fn (string $k) => [$k => array_values(array_diff(
            WorkflowStage::mergedKeys($client, $k), $user->seesOffer() ? [] : ClientWorkflowService::HIDDEN_FROM_BLIND
        ))]);
        // مفاتيح ملفات المرحلة: المعاينة و2D ترفع بأنواع غير اسمها
        $fileTypes = fn (string $k) => isset(ClientWorkflowService::LABELS[$k])
            ? [ClientWorkflowService::LABELS[$k], ...match ($k) { 'visit' => ['فيديو', 'رسم كروكي'], 'design2d' => ['2d'], default => [] }]
            : [];
        $can = WorkflowStageController::abilities($user);
        $passed = app(ClientWorkflowService::class)->passedByEntry($client);
        $roleTitles = \App\Models\Role::query()->get(['slug', 'name', 'name_ar'])->mapWithKeys(fn ($r) => [$r->slug => $r->name_ar ?: $r->name]);

        $fieldDocs = $client->documents()->whereKey($rows->flatMap(fn ($a) => collect($a->meta['fields'] ?? [])->filter(fn ($v) => is_array($v))->flatten())->all())->get()->keyBy('id');
        // قيم الحقول لمن له عرض المرحلة؛ الملفات تصل بأسمائها وروابطها
        $fieldValues = fn (ClientAssignment $a) => $user->canStageFor($client, $a->stage, 'view') ? StageFieldsService::values($client->tenant_id, $a, $fieldDocs, $user) : [];

        return [
            // label للعرض؛ file_type ثابت للمراحل الأساسية (null للمضافة: بلا ملفات)
            'steps' => array_map(fn (string $k) => [
                'key' => $k, 'own' => $all[$k]['client_id'] !== null, 'label' => $all[$k]['name'], 'icon' => $all[$k]['icon'], 'role' => $all[$k]['role'], 'department' => $all[$k]['department'], 'role_title' => $roleTitles[$all[$k]['role']] ?? null, 'last' => $k === $last,
                'passed' => in_array($k, $passed, true),
                'file_type' => ClientWorkflowService::LABELS[$k] ?? null,
                'fields' => StageFieldsService::fields($client->tenant_id, $k),
                'off' => StageFieldsService::off($client->tenant_id, $k),
                'can_fill' => $open && $open->stage === $k && $user->canStageFor($client, $k, 'act') && ($user->isSuperAdminOrAdmin() || app(ClientWorkflowService::class)->holds($open, $user)),
                'merged_keys' => $merged[$k],
                'file_types' => collect([$k, ...$merged[$k]])->flatMap($fileTypes)->all(),
                'can_upload' => isset(ClientWorkflowService::LABELS[$k]) && ($privileged || ($open && $open->stage === $k && app(ClientWorkflowService::class)->holds($open, $user))),
            ], $visible),
            'stage_admin' => in_array(true, $can, true) ? [
                'can' => $can,
                'types' => StageFieldsService::choices(StageFieldsService::TYPES),
                'states' => StageFieldsService::choices(StageFieldsService::STATES),
                'departments' => collect(ClientWorkflowService::DEPARTMENTS)->map(fn (array $d, string $k) => ['value' => $k, 'title' => $d['label']])->values()->all(),
                'roles' => ClientWorkflowService::roleChoices(),
                // المضافة المحذوفة لا تُعرض: حذفها نهائي أمام المستخدم
                'removed' => collect($all)->reject(fn (array $s, string $k) => $s['active'] || ! isset(ClientWorkflowService::STAGES[$k]))->map(fn (array $s, string $k) => ['key' => $k, 'label' => $s['name']])->values()->all(),
            ] : null,
            'assignments' => $rows->whereIn('stage', $visible)->values()->map(fn ($a) => [
                'stage' => $a->stage,
                'user' => $a->user?->name,
                'assigned_at' => $a->assigned_at?->toIso8601String(),
                'completed_at' => $a->completed_at?->toIso8601String(),
                'sent' => ! empty($a->meta['sent_to_client']),
                'returned' => $returned->has($a->id),
                'values' => (object) $fieldValues($a),
            ])->all(),
            'stage_notes' => $client->activities()->where('action', 'stage_note')->whereIn('new_value', [...$visible, ...$merged->flatten()->all()])->with('user:id,name')->orderByDesc('id')->get()->map(fn ($a) => [
                'id' => $a->id,
                'stage' => $a->new_value,
                'note' => $a->old_value,
                'user' => $a->user?->name,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->all(),
            'can_end' => $open && $this->mayEndJourney($user),
            'current_stage' => $stage = ClientWorkflowService::currentStage($client->assignments()->get()),
            'current_stage_label' => $stage === 'done' ? 'مكتمل' : ($all[$stage]['name'] ?? null),
            'next_stage' => $open && $user->canStageFor($client, $open->stage, 'act') ? app(ClientWorkflowService::class)->nextStage($client, $open->stage) : null,
            // أسماء موظفي القسم لمديره فقط
            'assign_candidates' => $open ? app(ClientWorkflowService::class)->departmentCandidates($client, $open, $user)?->map->only(['id', 'name'])->values()->all() : null,
            'visit_at' => $client->assignments()->where('stage', 'booking')->latest('id')->first()?->meta['visit_at'] ?? null,
            'visit_location' => $client->visit_location,
            'can_set_location' => $this->maySetVisitLocation($client, $user),
            'visit_fee' => $this->visitFeePayload($client, $user),
            'price3d' => $this->price3dPayload($client, $user, $open?->stage === 'price3d'),
            'meeting' => app(ClientWorkflowService::class)->meetingMeta($client) + [
                'can_record' => $open?->stage === 'meeting' && ($privileged || app(ClientWorkflowService::class)->holds($open, $user)),
                'attendees' => $open?->stage === 'meeting' ? app(ClientWorkflowService::class)->meetingAttendees($client->tenant_id) : [],
                'attendee_name' => ($id = app(ClientWorkflowService::class)->meetingMeta($client)['attendee_id'] ?? null) ? \App\Models\User::withoutGlobalScope('tenant')->find($id)?->name : null,
            ],
            // آخر مرحلة: زر «عرض العقد» (لعميل BOQ بدل «عرض السعر»، ولعميل Cost Plus بجانبه)
            'contract_url' => in_array($stage, ['offer', 'done'], true) && isset(ClientWorkflowService::COST_TYPES[app(ClientWorkflowService::class)->meetingMeta($client)['cost_type'] ?? ''])
                && \App\Http\Controllers\Work\BoqContractController::entryUrl($user, $client) ? route('work.boq-contract.start', $client) : null,
            'offer_ready' => in_array('offer', $visible, true) ? ['quote' => app(ClientWorkflowService::class)->offerDocument($client) !== null, 'boq' => app(ClientWorkflowService::class)->isBoq($client), 'contracted' => app(ClientWorkflowService::class)->hasActiveContract($client)] : null,
        ];
    }

    /** المبلغ لا يصل لمن لا يرى الأرقام. */
    private function price3dPayload(Client $client, User $user, bool $isOpen): array
    {
        $workflow = app(ClientWorkflowService::class);
        $m = $workflow->price3dRow($client)?->meta ?? [];
        $quote = $client->priceQuotes()->whereNotNull('offer')->latest('id')->first(['id', 'total']);
        // قبل تسجيل المبلغ يملأ إجمالي عرض 3D الحقل حتى لا يُكتب السعر مرتين
        $amount = $m['price_amount'] ?? ((float) $quote?->total ?: null);

        return [
            'recorded' => isset($m['price_amount']),
            'paid' => ! empty($m['paid_at']),
            'amount' => ! $user->isMoneyBlind() && $amount !== null ? (float) $amount : null,
            'can_record' => $isOpen && empty($m['paid_at']) && $workflow->mayConfirmVisitFee($user),
            // عرض الـ3D هو عرض السعر الذي يحمل محتوى التصميم (offer)
            'quote_id' => $user->hasPermission('finance.price_quotes.view') ? $quote?->id : null,
            'can_create_quote' => $user->hasPermission('finance.price_quotes.create') && $user->canOffer3d(),
        ];
    }

    /** المبلغ لا يصل لمن لا يرى الأرقام إلا المهندس الذي حصّله أو سجّله. */
    private function visitFeePayload(Client $client, User $user): array
    {
        $workflow = app(ClientWorkflowService::class);
        $m = $workflow->visitFeeRow($client)?->meta ?? [];
        $seesAmount = ! $user->isMoneyBlind() || in_array($user->id, [$m['fee_holder'] ?? null, $m['fee_by'] ?? null], true);

        return [
            'recorded' => isset($m['fee_amount']),
            'confirmed' => ! empty($m['fee_confirmed_at']),
            'free' => ! empty($m['fee_free']),
            'amount' => $seesAmount && isset($m['fee_amount']) ? (float) $m['fee_amount'] : null,
            'can_record' => empty($m['fee_confirmed_at']) && (empty($m['fee_free']) || $user->isSuperAdminOrAdmin()) && $workflow->mayReviewDesign($client, $user),
            'can_waive' => empty($m['fee_confirmed_at']) && empty($m['fee_free']) && $user->isSuperAdminOrAdmin(),
        ];
    }

    private function journeyPayload(Client $client, bool $blind = false): array
    {
        $rows = $client->journeyStages()->get()->keyBy('stage');
        $stages = ClientJourneyStage::STAGES;
        if (! (request()->user()?->seesOffer() ?? true)) {
            unset($stages['pricing']);
        }
        $canBoq = (bool) request()->user()?->canBoq();
        if ($blind && ! $canBoq) {
            unset($stages['boq']);
        }

        return collect($stages)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'completed_at' => $rows->get($key)?->completed_at?->format('Y-m-d'),
            'note' => $rows->get($key)?->note,
            'boq_url' => $key === 'boq' && $canBoq ? route('clients.boq.show', $client) : null,
        ])->values()->all();
    }

    public function qualify(Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $client->qualify(auth()->id());

        return back()->with('success', 'تم تأهيل العميل');
    }

    public function unqualify(Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $client->unqualify(auth()->id());

        return back()->with('success', 'تم إلغاء تأهيل العميل');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Client $client): RedirectResponse
    {
        $this->authorize('delete', $client);

        DB::transaction(fn () => $this->softDelete($client));

        ClientService::forgetIndexStatsCache();
        Cache::forget('clients_dropdown');

        return redirect()
            ->route('clients.index')
            ->with('success', 'تم حذف العميل بنجاح');
    }

    private function softDelete(Client $client): void
    {
        ClientActivity::log($client->id, auth()->id(), 'client_deleted', 'تم حذف العميل');
        $client->delete();
    }

    /**
     * Upload a document for a client
     */
    public function uploadDocument(Request $request, Client $client): JsonResponse|RedirectResponse
    {
        $this->authorize('uploadDocuments', $client);
        $isAjax = ! $request->header('X-Inertia') && ($request->ajax() || $request->expectsJson());
        // CAD/3D files have no reliable MIME type, so journey-stage uploads check the extension instead
        $isStageFile = $this->isStageFileType($request->input('file_type'));
        if ($request->user()->hasRestriction('clients.profile.hidden')) {
            // يرفع على المرحلة التي يمسكها (وما دُمج فيها) فقط
            $types = app(ClientWorkflowService::class)->heldFileTypes($client, $request->user());
            abort_unless(in_array($request->input('file_type'), $types, true), 403, 'هذه المرحلة ليست مسؤوليتك');
            $isStageFile = true;
        }
        if ($isStageFile) {
            $stage = array_search($request->input('file_type'), ClientWorkflowService::LABELS, true) ?: null;
            // ملف مرحلة مدموجة: صلاحية المرحلة التي استقبلتها هي المطلوبة
            $all = WorkflowStage::forClient($client);
            while ($stage && ($next = $all[$stage]['merged_into'] ?? null)) {
                $stage = $next;
            }
            $this->authorizeStage($client, $stage, 'act');
            $this->authorizeStageOutputs($client, $request->input('file_type'));
        }
        // ملفات تبويب «متطلبات العميل» (فيديو/كروكي/صور/2d/3d)
        $isRequirement = in_array($request->input('file_type'), ClientDocument::REQUIREMENT_TYPES, true);
        $stageExtensions = ClientDocument::STAGE_EXTENSIONS;
        $request->validateForm([
            'file' => [
                'required',
                'file',
                ...match (true) {
                    $isRequirement => ['extensions:'.$stageExtensions.',gif,mp4,mov,webm,m4v', 'max:'.config('uploads.max_file_kb')],
                    $isStageFile => ['extensions:'.$stageExtensions, 'max:51200'],
                    default => ['mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,zip', 'max:10240'],
                },
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'file_type' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'renew_at' => ['nullable', 'date'],
            'renewal_title' => ['nullable', 'string', 'max:255'],
            'renewal_description' => ['nullable', 'string', 'max:5000'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            return redirect()
                ->back()
                ->withErrors(['file' => 'الملف مطلوب']);
        }

        $originalFilename = $file->getClientOriginalName();
        $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
        $filePath = $file->storeAs('clients/documents', $filename, 'public');

        ClientDocument::create([
            'client_id' => $client->id,
            'name' => $request->input('name') ?: $originalFilename,
            'filename' => $filename,
            'original_filename' => $originalFilename,
            'file_path' => $filePath,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'file_type' => $request->input('file_type'),
            'uploaded_by' => Auth::id(),
            'notes' => $request->input('notes'),
        ]);

        $docLabel = $request->input('name') ?: $originalFilename;

        ClientActivity::log(
            $client->id,
            Auth::id(),
            'document_uploaded',
            'تم رفع مستند: '.$docLabel,
            'ClientDocument',
            null,
            null,
            $originalFilename
        );

        $user = Auth::user();
        if ($user) {
            NotificationService::notify(
                $user,
                'success',
                'تم رفع مستند',
                $docLabel.' — '.$client->name,
                route('clients.show', $client),
                'عرض العميل',
                [
                    'category' => 'client',
                    'event' => 'client_document_uploaded',
                ],
            );
        }

        if ($isAjax) {
            return response()->json([
                'ok' => true,
                'message' => 'تم رفع المستند بنجاح.',
            ]);
        }

        return redirect()
            ->route('clients.show', $client)
            ->with('success', 'تم رفع المستند بنجاح');
    }

    /**
     * تحديث موعد تجديد المستند وعنوان/وصف التذكير (يُزامن مع التقويم).
     */
    public function updateDocument(Request $request, Client $client, ClientDocument $document): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $client);
        if ($document->client_id !== $client->id) {
            abort(403, 'المستند لا ينتمي لهذا العميل.');
        }

        $validated = $request->validateForm([
            'renew_at' => ['nullable', 'date'],
            'renewal_title' => ['nullable', 'string', 'max:255'],
            'renewal_description' => ['nullable', 'string', 'max:5000'],
            'reset_renewal_notifications' => ['nullable', 'boolean'],
        ]);

        $renewRaw = $validated['renew_at'] ?? null;
        $renewAt = ($renewRaw !== null && $renewRaw !== '') ? $renewRaw : null;

        $updates = [
            'renew_at' => $renewAt,
            'renewal_title' => $validated['renewal_title'] ?? null,
            'renewal_description' => $validated['renewal_description'] ?? null,
        ];
        if (! empty($validated['reset_renewal_notifications'])) {
            $updates['renewal_week_before_notified_at'] = null;
            $updates['renewal_due_notified_at'] = null;
        }

        $document->update($updates);
        $document->loadMissing('client');
        app(ClientDocumentRenewalCalendarService::class)->sync($document->fresh(['client']));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => 'تم حفظ موعد التجديد. يظهر في التقويم عند تعيين تاريخ.',
            ]);
        }

        return redirect()
            ->back()
            ->with('success', 'تم حفظ موعد التجديد والتذكير في التقويم');
    }

    /** رد العميل على آخر نسخة من تصميم 2D أو 3D. */
    public function reviewDocument(Request $request, Client $client, ClientDocument $document, ClientWorkflowService $workflow): RedirectResponse
    {
        $this->authorize('view', $client);
        abort_if($document->client_id !== $client->id, 403, 'المستند لا ينتمي لهذا العميل.');
        $is3d = $document->file_type === ClientWorkflowService::LABELS['design3d'];
        abort_unless($workflow->mayReviewDesign($client, $request->user(), $is3d ? 'design3d' : 'design2d'), 403, 'هذه المرحلة ليست مسؤوليتك');
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'revision'])],
            'note' => ['nullable', 'required_if:status,revision', 'string', 'max:2000'],
        ], ['note.required_if' => 'اكتب التعديل المطلوب']);

        $kind = $is3d ? '3D' : '2D';
        $versions = $client->documents()->where('file_type', $is3d ? $document->file_type : '2d')->reorder('id')->pluck('id');
        if ($versions->last() !== $document->id) {
            throw ValidationException::withMessages(['status' => 'يمكن تسجيل الرد على آخر نسخة '.$kind.' فقط']);
        }

        $note = $data['status'] === 'revision' ? $data['note'] : null;
        $document->update(['review_status' => $data['status'], 'review_note' => $note, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        ClientActivity::log($client->id, $request->user()->id, 'document_reviewed', ($note ? 'العميل طلب تعديل' : 'العميل وافق').' على تصميم '.$kind.' v'.$versions->count().($note ? ' — '.$note : ''), 'ClientDocument', $document->id);

        return back()->with('success', 'تم تسجيل رد العميل');
    }

    /**
     * Delete a client document
     */
    public function deleteDocument(Client $client, ClientDocument $document): RedirectResponse
    {
        $this->authorize('update', $client);
        if ($document->client_id !== $client->id) {
            abort(403, 'المستند لا ينتمي لهذا العميل.');
        }

        if ($this->isStageFileType($document->file_type)) {
            $this->authorizeStageOutputs($client, $document->file_type);
        }

        app(ClientDocumentRenewalCalendarService::class)->deleteLinkedEvent($document->loadMissing('client'));

        // Delete file from storage
        if (Storage::disk('public')->exists($document->file_path)) {
            Storage::disk('public')->delete($document->file_path);
        }

        $documentName = $document->name;
        ClientActivity::log(
            $client->id,
            auth()->id(),
            'document_deleted',
            'تم حذف مستند: '.$documentName,
            'ClientDocument',
            $document->id,
            $documentName,
            null
        );
        $document->delete();

        return redirect()
            ->back()
            ->with('success', 'تم حذف المستند بنجاح');
    }

    /**
     * Restore a soft deleted client
     */
    public function restore($id): RedirectResponse
    {
        $client = Client::withTrashed()->findOrFail($id);
        $this->authorize('restore', $client);
        $client->restore();

        return redirect()
            ->route('clients.index')
            ->with('success', 'تم استعادة العميل بنجاح');
    }

    /**
     * Force delete a client
     */
    public function forceDelete($id): RedirectResponse
    {
        $client = Client::withTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $client);
        $client->forceDelete();

        return redirect()
            ->route('clients.index')
            ->with('success', 'تم حذف العميل نهائياً');
    }

    /**
     * Export clients list (PDF/Excel).
     */
    public function export(Request $request)
    {
        $this->authorize('clients.export');
        abort_if($request->filled('potential') && ! $request->user()->can('leads.view'), 403);
        abort_if($request->query('potential') !== '1' && ! $request->user()->seesClientsPage(), 403);

        return StructuredListExportResponder::respond(
            $request,
            'clients',
            ['search', 'status', 'lead_status_id', 'branch_id', 'government_entity', 'segment', 'assigned_to', 'source', 'priority', 'created', 'sort', 'direction', 'potential'],
            'تقرير العملاء',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Export single client full data (PDF/Excel).
     * Limits applied to prevent memory exhaustion on large datasets.
     */
    public function exportClient(Request $request, Client $client)
    {
        $this->authorize('clients.export');
        abort_if($request->user()->isMoneyBlind(), 403); // التصدير يشمل الفواتير والعقود
        $this->authorize('view', $client);

        try {
            $maxExport = (int) min(1000, config('performance.max_per_page', 100) * 5);
            $documents = $client->documents()->with('uploader')->latest()->limit($maxExport)->get();
            $projects = $client->projects()->with(['projectManager', 'teamMembers'])->latest()->limit($maxExport)->get();
            $tasks = Task::with(['project', 'assignedUser', 'tags'])
                ->whereHas('project', fn ($q) => $q->where('client_id', $client->id))
                ->latest()
                ->limit($maxExport)
                ->get();
            $invoices = $client->invoices()->latest('invoice_date')->limit($maxExport)->get();
            $contracts = $client->contracts()->latest()->limit($maxExport)->get();
            $tickets = $client->tickets()->latest()->limit($maxExport)->get();
            $activities = $client->activities()->with('user')->limit($maxExport)->get();

            $stats = [
                'projects_count' => $projects->count(),
                'tasks_count' => $tasks->count(),
                'invoices_count' => $invoices->count(),
                'contracts_count' => $contracts->count(),
                'tickets_count' => $tickets->count(),
                'documents_count' => $documents->count(),
            ];

            $format = strtolower((string) $request->get('format', 'pdf'));

            $exportPayload = [
                'client' => [
                    'id' => $client->id,
                    'name' => $client->name,
                    'company' => $client->company,
                    'activity_type' => $client->activity_type,
                    'email' => $client->email,
                    'phone' => $client->phone,
                    'address' => $client->address,
                    'website' => $client->website,
                    'whatsapp' => $client->whatsapp,
                    'facebook' => $client->facebook,
                    'instagram' => $client->instagram,
                    'tax_number' => $client->tax_number,
                    'status' => $client->status,
                    'status_label' => $client->status_label,
                    'notes' => $client->notes,
                ],
                'stats' => $stats,
                'projects' => $projects->map(fn ($p) => [
                    'code' => $p->code,
                    'name' => $p->name,
                    'status' => $p->status,
                    'status_label' => $p->status_label ?? $p->status,
                    'progress' => $p->calculateProgressFromTasks(),
                    'project_manager' => $p->projectManager?->name,
                    'start_date' => $p->start_date?->format('Y-m-d'),
                    'end_date' => $p->end_date?->format('Y-m-d'),
                    'budget_total' => $p->hidesBudgetFrom(auth()->user()) ? null : $p->budget_total,
                    'currency' => $p->currency,
                ])->all(),
                'tasks' => $tasks->map(fn ($t) => [
                    'name' => $t->name,
                    'project' => $t->project?->name,
                    'assigned_to' => $t->assignedUser?->name,
                    'status' => $t->status,
                    'status_label' => $t->status_label ?? $t->status,
                    'priority' => $t->priority,
                    'progress' => $t->calculated_progress,
                    'due_date' => $t->due_date?->format('Y-m-d'),
                ])->all(),
                'invoices' => $invoices->map(fn ($inv) => [
                    'invoice_number' => $inv->invoice_number,
                    'total' => $inv->total,
                    'currency' => $inv->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP'),
                    'status' => $inv->status,
                    'status_label' => $inv->status_label ?? $inv->status,
                    'invoice_date' => $inv->invoice_date?->format('Y-m-d'),
                    'due_date' => $inv->due_date?->format('Y-m-d'),
                ])->all(),
                'contracts' => $contracts->map(fn ($c) => [
                    'contract_number' => $c->contract_number,
                    'subject' => $c->subject,
                    'value' => $c->value,
                    'currency' => $c->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP'),
                    'status' => $c->status,
                    'status_label' => $c->status_label ?? $c->status,
                    'start_date' => $c->start_date?->format('Y-m-d'),
                    'end_date' => $c->end_date?->format('Y-m-d'),
                ])->all(),
                'tickets' => $tickets->map(fn ($t) => [
                    'ticket_number' => $t->ticket_number,
                    'subject' => $t->subject,
                    'status' => $t->status,
                    'status_label' => $t->status_label ?? $t->status,
                    'priority' => $t->priority,
                    'created_at' => $t->created_at?->format('Y-m-d H:i'),
                ])->all(),
                'documents' => $documents->map(fn ($d) => [
                    'name' => $d->name,
                    'file_type' => $d->file_type,
                    'formatted_file_size' => $d->formatted_file_size,
                    'uploaded_by' => $d->uploader?->name,
                    'created_at' => $d->created_at?->format('Y-m-d H:i'),
                ])->all(),
                'activities' => $activities->map(fn ($a) => [
                    'action' => ClientActivity::LABELS[$a->action] ?? $a->action,
                    'description' => $a->description,
                    'user' => $a->user?->name,
                    'created_at' => $a->created_at?->format('Y-m-d H:i'),
                ])->all(),
            ];

            if ($format === 'pdf') {
                $filename = 'client_'.$client->id.'_'.now()->format('Y-m-d_H-i-s').'.pdf';

                // PDF بجودة الطباعة: قالب الطباعة عبر Chromium (وDomPDF landscape كخطة بديلة)
                return PdfExportHelper::downloadPrintQualityPdf(
                    'exports.client-full-print',
                    $exportPayload,
                    'exports.client-full-pdf',
                    $filename,
                    ['orientation' => 'landscape'],
                );
            }

            if ($format === 'html') {
                $generatedAt = now()->format('Y-m-d H:i');
                $officeName = (string) branding()->displayName();

                return response()
                    ->view('exports.client-full-print', array_merge($exportPayload, [
                        'generatedAt' => $generatedAt,
                        'office_name' => $officeName,
                        'logo_data_uri' => PdfExportHelper::logoDataUri(),
                    ]))
                    ->header('Content-Type', 'text/html; charset=UTF-8');
            }

            $sections = [
                [
                    'title' => 'بيانات المعلومات الأساسية',
                    'headers' => ['الحقل', 'القيمة'],
                    'rows' => [
                        ['الاسم', $client->name],
                        ['الشركة', $client->company],
                        ['البريد الإلكتروني', $client->email],
                        ['الهاتف', $client->phone],
                        ['العنوان', $client->address],
                        ['الموقع الإلكتروني', $client->website],
                        ['واتساب', $client->whatsapp],
                        ['فيسبوك', $client->facebook],
                        ['إنستغرام', $client->instagram],
                        ['الحالة', $client->status_label],
                        ['نوع النشاط', $client->activity_type],
                        ['الرقم الضريبي', $client->tax_number],
                    ],
                ],
                [
                    'title' => 'المشاريع',
                    'headers' => ['الكود', 'الاسم', 'الحالة', 'التقدم', 'المدير', 'تاريخ البدء', 'تاريخ الانتهاء'],
                    'rows' => $projects->map(fn ($p) => [
                        $p->code,
                        $p->name,
                        $p->status_label ?? $p->status,
                        $p->calculateProgressFromTasks(),
                        $p->projectManager?->name,
                        $p->start_date?->format('Y-m-d'),
                        $p->end_date?->format('Y-m-d'),
                    ])->all(),
                ],
                [
                    'title' => 'المهام',
                    'headers' => ['الاسم', 'المشروع', 'المسؤول', 'الحالة', 'الأولوية', 'التقدم', 'تاريخ الاستحقاق'],
                    'rows' => $tasks->map(fn ($t) => [
                        $t->name,
                        $t->project?->name,
                        $t->assignedUser?->name,
                        $t->status_label ?? $t->status,
                        $t->priority,
                        $t->calculated_progress,
                        $t->due_date?->format('Y-m-d'),
                    ])->all(),
                ],
                [
                    'title' => 'العقود',
                    'headers' => ['رقم العقد', 'الموضوع', 'القيمة', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء'],
                    'rows' => $contracts->map(fn ($c) => [
                        $c->contract_number,
                        $c->subject,
                        $c->value.' '.($c->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP')),
                        $c->status_label ?? $c->status,
                        $c->start_date?->format('Y-m-d'),
                        $c->end_date?->format('Y-m-d'),
                    ])->all(),
                ],
                [
                    'title' => 'الفواتير',
                    'headers' => ['رقم الفاتورة', 'الإجمالي', 'الحالة', 'تاريخ الفاتورة', 'تاريخ الاستحقاق'],
                    'rows' => $invoices->map(fn ($inv) => [
                        $inv->invoice_number,
                        $inv->total.' '.($inv->currency ?? \App\Models\ModuleSetting::get('crm.default_currency', 'EGP')),
                        $inv->status_label ?? $inv->status,
                        $inv->invoice_date?->format('Y-m-d'),
                        $inv->due_date?->format('Y-m-d'),
                    ])->all(),
                ],
                [
                    'title' => 'التذاكر',
                    'headers' => ['رقم التذكرة', 'الموضوع', 'الحالة', 'الأولوية', 'تاريخ الإنشاء'],
                    'rows' => $tickets->map(fn ($t) => [
                        $t->ticket_number,
                        $t->subject,
                        $t->status_label ?? $t->status,
                        $t->priority,
                        $t->created_at?->format('Y-m-d H:i'),
                    ])->all(),
                ],
                [
                    'title' => 'المستندات',
                    'headers' => ['الاسم', 'نوع الملف', 'الحجم', 'الرافع', 'تاريخ الرفع'],
                    'rows' => $documents->map(fn ($d) => [
                        $d->name,
                        $d->file_type,
                        $d->formatted_file_size,
                        $d->uploader?->name,
                        $d->created_at?->format('Y-m-d H:i'),
                    ])->all(),
                ],
                [
                    'title' => 'سجل النشاط',
                    'headers' => ['الإجراء', 'الوصف', 'المستخدم', 'التاريخ'],
                    'rows' => $activities->map(fn ($a) => [
                        ClientActivity::LABELS[$a->action] ?? $a->action,
                        $a->description,
                        $a->user?->name,
                        $a->created_at?->format('Y-m-d H:i'),
                    ])->all(),
                ],
            ];

            $csv = CsvExporter::buildWithSections($sections);
            $filename = branding()->exportFilename(
                'client_'.$client->id.'_'.now()->format('Y-m-d_H-i-s'),
                'csv'
            );

            return CsvExporter::downloadResponse($filename, $csv, 'application/vnd.ms-excel; charset=UTF-8');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Client export failed', ['client_id' => $client->id, 'error' => $e->getMessage()]);

            return redirect()->back()->with('error', 'حدث خطأ أثناء تصدير بيانات العميل. يرجى المحاولة لاحقاً.');
        }
    }

    /**
     * Import clients from Excel file
     */
    public function import(Request $request): RedirectResponse
    {
        $this->authorize('clients.create');

        $request->validateForm([
            // CSV بعناوين عربية يُكتشف كـ text/plain
            'file' => 'required|file|extensions:xlsx,xls,csv|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        $import = new \App\Imports\ClientsImport($request->user());
        try {
            $import->import($request->file('file')->getRealPath());
        } catch (\PhpOffice\PhpSpreadsheet\Exception $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'تعذرت قراءة الملف']);
        }

        ClientService::forgetIndexStatsCache();
        Cache::forget('clients_dropdown');

        $result = $import->result();

        return redirect()
            ->back()
            ->with('import_result', $result)
            ->with('success', 'تم استيراد '.$result['created'].' عميل، ودمج '.$result['merged'].' مكرر'
                .($result['errors'] ? '، وتعذر '.count($result['errors']).' صف' : ''));
    }

    /**
     * Download clients import template
     */
    public function downloadTemplate()
    {
        return app(\App\Http\Controllers\ImportTemplateController::class)->clientsTemplate();
    }

    /**
     * جلب كلمة مرور بوابة العميل (JSON) — لمن يملك clients.copy_portal_credentials فقط؛ لا تُضمَّن في صفحة Inertia.
     */
    public function portalPassword(Request $request, Client $client): JsonResponse
    {
        $this->authorize('view', $client);
        if (! $this->userMayViewClientPortalCredentials($request->user())) {
            abort(403);
        }
        $plain = $this->resolvePortalPlainPassword($client);
        if ($plain === null) {
            return response()->json(['message' => 'لا توجد كلمة مرور محفوظة لحساب البوابة.'], 404);
        }

        return response()->json(['password' => $plain]);
    }

    /**
     * بيانات بوابة العميل للواجهة: البريد + وجود كلمة مرور قابلة للاسترداد (بدون إرسال كلمة المرور في HTML).
     */
    private function portalCredentialsViewPayload(Client $client): ?array
    {
        if (! $this->userMayViewClientPortalCredentials()) {
            return null;
        }
        $portalUser = $client->portalUser();
        if ($portalUser === null) {
            return blank($client->email) ? null : [
                'email' => (string) $client->email,
                'has_password' => false,
                'portal_linked' => false,
            ];
        }
        $plain = $portalUser->portal_password_recoverable;
        $hasRecoverable = is_string($plain) && $plain !== '';

        return [
            'email' => (string) $portalUser->email,
            /** يظهر الشريط في الواجهة؛ النسخ/الكشف يعملان فقط عند true */
            'has_password' => $hasRecoverable,
            'portal_linked' => true,
        ];
    }

    private function resolvePortalPlainPassword(Client $client): ?string
    {
        $portalUser = $client->portalUser();
        if ($portalUser === null) {
            return null;
        }
        $plain = $portalUser->portal_password_recoverable;
        if (! is_string($plain) || $plain === '') {
            return null;
        }

        return $plain;
    }

    /**
     * سوبر أدمن: دائماً؛ غيره: صلاحية clients.copy_portal_credentials من الأدوار.
     */
    private function userMayViewClientPortalCredentials(?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user instanceof User) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        return Gate::forUser($user)->allows('clients.copy_portal_credentials');
    }
}
