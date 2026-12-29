<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Mail\ContractMail;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\Finance\PriceQuote;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Work\ContractLocationService;
use App\Services\Work\ContractPaymentScheduleService;
use App\Services\Work\ProjectFromContractService;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\Money\ArabicAmountWords;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ContractController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('work.contracts.view');
        $user = auth()->user();
        // عقود 3D هي عروض السعر التي تحمل بيانات العرض الفني، وتظهر لمن يملك صلاحية عروض السعر
        $canView3d = $user->role !== 'client' && $user->can('finance.price_quotes.view');
        if ($canView3d && $request->get('kind') === '3d') {
            return $this->index3d($request);
        }
        $query = Contract::with(['client', 'partyUser']);

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('client_id', $clientId);
            }
        }

        // تابان فقط: Cost Plus، وكل ما عداه (ومنه القديم بلا نوع) يظهر تحت BOQ دون تعديل بياناته
        $ofKind = fn ($q, string $kind) => $kind === 'cost_plus'
            ? $q->where('execution_type', 'cost_plus')
            : $q->where(fn ($w) => $w->whereNull('execution_type')->orWhere('execution_type', '!=', 'cost_plus'));
        $visible = function () use ($user) {
            $q = Contract::query();
            if ($user->role === 'client') {
                $clientId = $user->resolveLinkedClientId();
                $clientId ? $q->where('client_id', $clientId) : $q->whereRaw('1 = 0');
            }

            return $q;
        };
        // بلا تاب محدد: افتح التاب الذي فيه عقود بالحالة المطلوبة (كارت «العقود السارية»)
        $matching = fn () => $visible()->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')));
        $kind = in_array($request->get('kind'), ['cost_plus', 'boq'], true)
            ? $request->get('kind')
            : ($ofKind($matching(), 'cost_plus')->exists() || ! $matching()->exists() ? 'cost_plus' : 'boq');
        $ofKind($query, $kind);

        if ($request->has('search') && $request->get('search') !== '') {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('contract_number', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhereHas('client', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('company', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->has('status') && $request->get('status') !== '') {
            $query->where('status', $request->get('status'));
        }

        $contracts = $query->paginate($this->perPage($request, 15))->withQueryString();

        $statsQuery = $ofKind($visible(), $kind);
        $stats = [
            'total' => $statsQuery->count(),
            'draft' => (clone $statsQuery)->where('status', 'draft')->count(),
            'active' => (clone $statsQuery)->where('status', 'active')->count(),
            'completed' => (clone $statsQuery)->where('status', 'completed')->count(),
            'expired' => (clone $statsQuery)->where('status', 'expired')->count(),
            'cancelled' => (clone $statsQuery)->where('status', 'cancelled')->count(),
        ];

        $can = $this->crudCan($request, [
            'create' => 'work.contracts.create',
            'edit' => 'work.contracts.edit',
            'delete' => 'work.contracts.delete',
        ]);
        $can['boq_document'] = $user->role !== 'client';

        return Inertia::render('Work/Contracts/Index', [
            'contracts' => $contracts,
            'stats' => $stats,
            'filters' => $request->only(['search', 'status']),
            'can' => $can,
            'kind' => $kind,
            'canView3d' => $canView3d,
            // لاختيار العميل عند «عقد BOQ»؛ تُحمّل عند الطلب فقط
            'boqClients' => Inertia::lazy(fn () => Client::select('id', 'name')->registryOrdered()->get()),
        ]);
    }

    private function index3d(Request $request): InertiaResponse
    {
        $offers = fn () => PriceQuote::query()->whereNotNull('offer');

        $quotes = $offers()
            ->search($request->get('search'))
            ->ofStatus($request->get('status'))
            ->latest('id')
            ->paginate($this->perPage($request, 15))
            ->withQueryString()
            ->through(fn (PriceQuote $q) => [
                'id' => $q->id,
                'contract_number' => $q->quote_number,
                'subject' => ($q->offer['project'] ?? null) ?: ($q->description ?: 'عقد تصميم 3D'),
                'party_display_name' => $q->client_name,
                'type' => '3d',
                'value' => (float) $q->total,
                'currency' => $q->currency,
                'status' => $q->status,
                'start_date' => $q->quote_date?->format('Y-m-d'),
                'end_date' => $q->expiry_date?->format('Y-m-d'),
            ]);

        $stats = ['total' => $offers()->count()];
        foreach (['draft', 'sent', 'accepted', 'rejected', 'expired'] as $status) {
            $stats[$status] = $offers()->where('status', $status)->count();
        }

        return Inertia::render('Work/Contracts/Index', [
            'contracts' => $quotes,
            'stats' => $stats,
            'filters' => $request->only(['search', 'status']),
            'can' => $this->crudCan($request, [
                'create' => 'finance.price_quotes.create',
                'edit' => 'finance.price_quotes.edit',
                'delete' => 'finance.price_quotes.delete',
            ]),
            'kind' => '3d',
            'canView3d' => true,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('work.contracts.export');

        return StructuredListExportResponder::respond(
            $request,
            'contracts',
            ['search', 'status', 'ids'],
            'تقرير العقود',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    public function create(Request $request): InertiaResponse
    {
        $this->authorize('work.contracts.create');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create contracts.');
        }
        $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();
        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();
        $preselectedClientId = $request->integer('client_id', 0) ?: null;
        $defaultContractSubject = '';
        if ($preselectedClientId) {
            $c = Client::query()->select('id', 'name', 'company')->find($preselectedClientId);
            if ($c) {
                $defaultContractSubject = 'عقد خدمات — '.($c->company ? trim($c->name.' — '.$c->company) : $c->name);
            }
        }

        return Inertia::render('Work/Contracts/Create', [
            'clients' => $clients,
            'users' => $users,
            'location_options' => app(ContractLocationService::class)->options(),
            'preselected_client_id' => $preselectedClientId,
            'preselected_execution_type' => in_array($request->get('execution_type'), ['cost_plus', 'boq'], true) ? $request->get('execution_type') : null,
            // اختيار العميل المسجَّل في الاجتماع (آخر تسجيل يغلب)
            'client_cost_types' => \App\Models\ClientAssignment::query()->whereNotNull('meta->cost_type')->orderBy('id')->get(['client_id', 'meta'])
                ->mapWithKeys(fn ($a) => [$a->client_id => $a->meta['cost_type'] ?? null])->filter(),
            'default_contract_subject' => $defaultContractSubject !== '' ? $defaultContractSubject : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('work.contracts.create');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create contracts.');
        }
        $locationService = app(ContractLocationService::class);
        $validated = $request->validateForm([
            'create_mode' => 'nullable|in:upload_only,full',
            'contract_number' => 'nullable|string|max:100|unique:contracts,contract_number',
            'subject' => 'required|string|max:255',
            'title' => 'nullable|string|max:500',
            'location_link' => 'nullable|string|max:1000',
            ...$locationService->validationRules(),
            'client_id' => 'nullable|exists:clients,id',
            'party_type' => 'nullable|in:template,client,employee,other',
            'party_id' => 'nullable|integer',
            'party_name' => 'nullable|string|max:500',
            'type' => 'nullable|in:service,maintenance,consulting,support,other',
            'value' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:draft,active,completed,cancelled,expired',
            'description' => 'nullable|string',
            'terms' => 'nullable|string',
            'execution_type' => 'nullable|in:cost_plus,boq,lump_sum',
            'fee_percent' => 'nullable|numeric|min:0|max:100',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240|mimes:pdf,doc,docx,jpg,jpeg,png,gif,webp',
        ]);

        $createMode = $request->input('create_mode', 'full');

        // المرفقات اختيارية في كل الأوضاع: يمكن حفظ العقد الآن وإرفاق الملفات لاحقاً من صفحة العقد.

        if ($createMode === 'full') {
            $validated['party_type'] = $validated['party_type'] ?? 'client';
            $partyType = $validated['party_type'];
            validate_array(
                $validated,
                match ($partyType) {
                    'client' => ['party_id' => 'required|exists:clients,id'],
                    'employee' => ['party_id' => 'required|exists:users,id'],
                    'other' => ['party_name' => 'required|string|max:500'],
                    'template' => [],
                    default => ['party_id' => 'required|exists:clients,id'],
                } + ($partyType === 'client' ? ['execution_type' => 'required'] : []),
                [
                    'execution_type.required' => 'اختر نوع العقد: Cost Plus أو BOQ.',
                    'party_id.required' => 'يرجى اختيار العميل أو الموظف حسب نوع العقد.',
                    'party_name.required' => 'يرجى إدخال اسم الطرف الخارجي.',
                ],
            );
        }

        $files = $request->file('attachments', []);
        unset($validated['attachments'], $validated['create_mode']);

        $validated = $locationService->normalize($validated);

        if (empty($validated['contract_number'])) {
            $validated['contract_number'] = 'CNT-'.now()->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(6));
        }

        $validated['type'] = $validated['type'] ?? 'other';
        $validated['currency'] = $validated['currency'] ?? 'EGP';
        $validated['status'] = $validated['status'] ?? 'draft';
        $validated['created_by'] = auth()->id();
        if ($createMode !== 'full') {
            $validated['party_type'] = $validated['party_type'] ?? null;
        }

        if (($validated['party_type'] ?? null) === 'client' && ! empty($validated['party_id'])) {
            $validated['client_id'] = $validated['party_id'];
        }
        if (($validated['party_type'] ?? null) === 'employee') {
            $validated['client_id'] = null;
        }
        if (($validated['party_type'] ?? null) === 'other') {
            $validated['client_id'] = null;
            $validated['party_id'] = null;
        }
        if (($validated['party_type'] ?? null) === 'template') {
            $validated['client_id'] = null;
            $validated['party_id'] = null;
            $validated['party_name'] = null;
        }

        $contract = DB::transaction(function () use ($validated, $files) {
            $contract = Contract::create($validated);
            if ($contract->client_id) {
                ClientActivity::log(
                    $contract->client_id,
                    auth()->id(),
                    'contract_created',
                    'تم إنشاء عقد: '.$contract->contract_number.' - '.$contract->subject,
                    'Contract',
                    $contract->id,
                    null,
                    $contract->contract_number
                );
            }
            foreach ($files as $file) {
                if (! $file->isValid()) {
                    continue;
                }
                $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs("contract-attachments/{$contract->id}", $filename, 'public');
                ContractAttachment::create([
                    'contract_id' => $contract->id,
                    'filename' => $filename,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'mime_type' => $file->getMimeType(),
                    'uploaded_by' => auth()->id(),
                ]);
            }

            return $contract;
        });

        NotificationService::notifyUsersWithPermission(
            'work.contracts.view',
            'activity',
            'تم إنشاء عقد جديد',
            $contract->subject.' - '.$contract->contract_number,
            route('work.contracts.show', $contract),
            'عرض العقد'
        );

        // عقد المقايسة و Cost Plus يفتحان على شكل العقد مباشرة
        return redirect()
            ->route(...(isset(BoqContractController::TYPES[$contract->execution_type]) ? ['work.contracts.boq-document.show', $contract] : ['work.contracts.index']))
            ->with('success', 'تم إنشاء العقد بنجاح');
    }

    public function show(Contract $contract): InertiaResponse
    {
        $this->authorize('work.contracts.view');
        $user = auth()->user();
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId || $contract->client_id != $clientId) {
                abort(403, 'Unauthorized: You can only view your own contracts.');
            }
        }
        $contract->load('client', 'partyUser', 'creator', 'attachments', 'priceQuote:id,quote_number,status', 'paymentSchedules');
        $scheduleService = app(ContractPaymentScheduleService::class);
        $scheduleSum = round((float) $contract->paymentSchedules->sum('amount'), 2);
        // عرض السعر المربوط، وإلا أحدث عرض للعميل (ليس عرض 3D)
        $quote = $user->role === 'client' || ! $contract->client_id ? null : ($contract->price_quote_id
            ? \App\Models\Finance\PriceQuote::find($contract->price_quote_id)
            : \App\Models\Finance\PriceQuote::where('client_id', $contract->client_id)->whereNull('offer')->latest('id')->first());
        $value = (float) $contract->value;

        return Inertia::render('Work/Contracts/Show', [
            'quote_mismatch' => $quote && $value > 0 && abs($value - (float) $quote->total) > 0.01
                ? ['quote_number' => $quote->quote_number, 'total' => (float) $quote->total, 'value' => $value]
                : null,
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'subject' => $contract->subject,
                'title' => $contract->title,
                'location_link' => $contract->location_link,
                'location_type' => $contract->location_type,
                'location_source_label' => $contract->location_source_label,
                'client' => $contract->client ? ['id' => $contract->client->id, 'name' => $contract->client->name, 'company' => $contract->client->company] : null,
                'party_type' => $contract->party_type,
                'party_display_name' => $contract->party_display_name,
                'party_context_label' => $contract->party_context_label,
                'party_name' => $contract->party_name,
                'type' => $contract->type,
                'value' => $contract->value,
                'currency' => $contract->currency,
                'start_date' => $contract->start_date?->format('Y-m-d'),
                'end_date' => $contract->end_date?->format('Y-m-d'),
                'status' => $contract->status,
                'status_label' => $contract->status_label,
                'description' => $contract->description,
                'terms' => $contract->terms,
                'execution_type' => $contract->execution_type,
                'fee_percent' => $contract->fee_percent !== null ? (float) $contract->fee_percent : null,
                'project' => $contract->project && request()->user()->can('work.projects.view')
                    ? ['id' => $contract->project->id, 'code' => $contract->project->code]
                    : null,
                'created_at' => $contract->created_at,
                'updated_at' => $contract->updated_at,
                'price_quote' => $contract->priceQuote ? [
                    'id' => $contract->priceQuote->id,
                    'quote_number' => $contract->priceQuote->quote_number,
                ] : null,
                'payment_schedules' => $contract->paymentSchedules->map(fn ($row) => [
                    'id' => $row->id,
                    'title' => $row->title,
                    'percentage' => $row->percentage !== null ? (float) $row->percentage : null,
                    'amount' => $row->amount !== null ? (float) $row->amount : null,
                    'due_date' => $row->due_date?->format('Y-m-d'),
                    'milestone' => $row->milestone,
                    'status' => $row->status,
                    'status_label' => $row->status_label,
                    'sort_order' => $row->sort_order,
                ])->values(),
                'payment_schedule_total' => $scheduleSum,
                'payment_schedule_matches_value' => $scheduleService->scheduleMatchesContractValue($contract),
                'attachments' => $contract->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'file_size' => $a->file_size,
                    'mime_type' => $a->mime_type,
                    'view_url' => route('work.contracts.attachments.view', ['contract' => $contract->id, 'attachment' => $a->id]),
                    'download_url' => route('work.contracts.attachments.download', ['contract' => $contract->id, 'attachment' => $a->id]),
                ]),
            ],
            'can' => [
                'edit' => (bool) request()->user()?->can('work.contracts.edit'),
                'activate' => $contract->status === 'draft'
                    && $user->role !== 'client'
                    && $user->can('work.contracts.edit'),
                'boq_document' => isset(BoqContractController::TYPES[$contract->execution_type]) && $user->role !== 'client',
                'open_project' => $user->role !== 'client'
                    && $user->can('work.projects.create')
                    && app(ProjectFromContractService::class)->isEligible($contract),
            ],
        ]);
    }

    public function activate(Contract $contract): RedirectResponse
    {
        $this->authorize('work.contracts.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit contracts.');
        }

        DB::transaction(function () use ($contract) {
            // القفل يمنع تفعيلاً مزدوجاً (إشعار وسجل مكرران)
            $contract->setRawAttributes(Contract::query()->lockForUpdate()->findOrFail($contract->id)->getAttributes(), true);
            if ($contract->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'لا يمكن تفعيل عقد ليس مسودة.']);
            }
            $contract->update(['status' => 'active']);
            $this->logContractUpdated($contract);
        });
        $this->notifyActivated($contract);

        return redirect()
            ->route('work.contracts.show', $contract)
            ->with('success', 'تم تفعيل العقد');
    }

    private function logContractUpdated(Contract $contract): void
    {
        if (! $contract->client_id) {
            return;
        }
        ClientActivity::log(
            $contract->client_id,
            auth()->id(),
            'contract_updated',
            'تم تحديث عقد: '.$contract->contract_number.' - '.$contract->subject,
            'Contract',
            $contract->id,
            null,
            $contract->contract_number
        );
    }

    private function notifyActivated(Contract $contract): void
    {
        NotificationService::notifyUsersWithPermission(
            'work.contracts.view',
            'success',
            'تم تفعيل العقد',
            $contract->subject.' - '.$contract->contract_number,
            route('work.contracts.show', $contract),
            'عرض العقد'
        );
    }

    public function openProject(Contract $contract, ProjectFromContractService $service): RedirectResponse
    {
        $this->authorize('work.projects.create');
        $this->authorize('work.contracts.view');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create projects.');
        }

        $project = $service->create($contract, auth()->id());

        return redirect()
            ->route('work.projects.show', $project)
            ->with('success', 'تم فتح المشروع بنجاح');
    }

    public function replacePaymentSchedule(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorize('work.contracts.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit contracts.');
        }

        $validated = $request->validateForm([
            'rows' => 'present|array',
            'rows.*.id' => 'nullable|integer',
            'rows.*.title' => 'nullable|string|max:255',
            'rows.*.percentage' => 'nullable|numeric',
            'rows.*.amount' => 'nullable|numeric',
            'rows.*.due_date' => 'nullable|date',
            'rows.*.milestone' => 'nullable|string|max:255',
            'rows.*.status' => 'nullable|string|in:pending,due,paid,cancelled',
            ...collect((array) $request->input('rows'))->filter(fn ($row) => is_array($row) && ($row['status'] ?? null) === 'paid')
                ->flatMap(fn ($row, $i) => \App\Services\Finance\BankAccountChoice::collectRules(is_string($row['payment_method'] ?? null) ? $row['payment_method'] : null, "rows.{$i}."))->all(),
        ]);

        app(ContractPaymentScheduleService::class)->replace($contract, $validated['rows'] ?? []);

        return redirect()
            ->route('work.contracts.show', $contract)
            ->with('success', 'تم حفظ جدول الدفعات بنجاح');
    }

    public function edit(Contract $contract): InertiaResponse
    {
        $this->authorize('work.contracts.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit contracts.');
        }
        $contract->load('attachments');
        $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();
        $users = User::where('status', 'active')->select('id', 'name', 'email')->orderBy('name')->get();

        $partyType = $contract->party_type ?? ($contract->client_id ? 'client' : 'template');
        $partyId = match ($partyType) {
            'client' => $contract->party_id ?: $contract->client_id,
            'employee' => $contract->party_id,
            default => $contract->party_id,
        };

        return Inertia::render('Work/Contracts/Edit', [
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'subject' => $contract->subject,
                'title' => $contract->title,
                'location_link' => $contract->location_link,
                'location_type' => $contract->location_type,
                'location_id' => $contract->location_id,
                'client_id' => $contract->client_id,
                'party_type' => $partyType,
                'party_id' => $partyId,
                'party_name' => $contract->party_name ?? '',
                'type' => $contract->type,
                'value' => $contract->value,
                'currency' => $contract->currency,
                'start_date' => $contract->start_date?->format('Y-m-d'),
                'end_date' => $contract->end_date?->format('Y-m-d'),
                'status' => $contract->status,
                'execution_type' => $contract->execution_type,
                'fee_percent' => $contract->fee_percent,
                'description' => $contract->description,
                'terms' => $contract->terms,
                'attachments' => $contract->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_filename' => $a->original_filename,
                    'mime_type' => $a->mime_type,
                    'view_url' => route('work.contracts.attachments.view', ['contract' => $contract->id, 'attachment' => $a->id]),
                    'download_url' => route('work.contracts.attachments.download', ['contract' => $contract->id, 'attachment' => $a->id]),
                ]),
            ],
            'clients' => $clients,
            'users' => $users,
            'location_options' => app(ContractLocationService::class)->options(),
        ]);
    }

    public function update(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorize('work.contracts.edit');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit contracts.');
        }
        $locationService = app(ContractLocationService::class);
        $validated = $request->validateForm([
            'contract_number' => 'required|string|unique:contracts,contract_number,'.$contract->id,
            'subject' => 'required|string|max:255',
            'title' => 'nullable|string|max:500',
            'location_link' => 'nullable|string|max:1000',
            ...$locationService->validationRules(),
            'client_id' => 'nullable|exists:clients,id',
            'party_type' => 'required|in:template,client,employee,other',
            'party_id' => 'nullable|integer',
            'party_name' => 'nullable|string|max:500',
            'type' => 'required|in:service,maintenance,consulting,support,other',
            'value' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'required|in:draft,active,completed,cancelled,expired',
            'description' => 'nullable|string',
            'terms' => 'nullable|string',
            'execution_type' => 'nullable|in:cost_plus,boq,lump_sum',
            'fee_percent' => 'nullable|numeric|min:0|max:100',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,gif,webp',
        ]);

        $partyType = $validated['party_type'];
        validate_array(
            $validated,
            match ($partyType) {
                'client' => ['party_id' => 'required|exists:clients,id'],
                'employee' => ['party_id' => 'required|exists:users,id'],
                'other' => ['party_name' => 'required|string|max:500'],
                'template' => [],
                default => [],
            } + ($partyType === 'client' ? ['execution_type' => 'sometimes|required'] : []),
            [
                'execution_type.required' => 'اختر نوع العقد: Cost Plus أو BOQ.',
                'party_id.required' => 'يرجى اختيار العميل أو الموظف.',
                'party_name.required' => 'يرجى إدخال اسم الطرف الخارجي.',
            ],
        );

        if ($partyType === 'client' && ! empty($validated['party_id'])) {
            $validated['client_id'] = $validated['party_id'];
        } elseif ($partyType === 'employee') {
            $validated['client_id'] = null;
        } elseif ($partyType === 'other') {
            $validated['client_id'] = null;
            $validated['party_id'] = null;
        } elseif ($partyType === 'template') {
            $validated['client_id'] = null;
            $validated['party_id'] = null;
            $validated['party_name'] = null;
        }

        $validated = $locationService->normalize($validated);

        $files = $request->file('attachments', []);
        unset($validated['attachments']);
        $oldStatus = $contract->status;

        DB::transaction(function () use ($contract, $validated, $files) {
            $contract->update($validated);
            $this->logContractUpdated($contract);
            foreach ($files as $file) {
                if (! $file->isValid()) {
                    continue;
                }
                $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs("contract-attachments/{$contract->id}", $filename, 'public');
                ContractAttachment::create([
                    'contract_id' => $contract->id,
                    'filename' => $filename,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'mime_type' => $file->getMimeType(),
                    'uploaded_by' => auth()->id(),
                ]);
            }
        });

        $contract->load('creator');
        if ($oldStatus !== 'active' && $contract->status === 'active') {
            $this->notifyActivated($contract);
        }

        return redirect()
            ->route('work.contracts.show', $contract)
            ->with('success', 'تم تحديث العقد بنجاح');
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        $this->authorize('work.contracts.delete');
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot delete contracts.');
        }
        DB::transaction(fn () => $contract->delete());

        // الحذف من صفحات «إدارة المشاريع» يرجّع لنفس الصفحة
        $redirect = ProjectManagementController::isPmPage(url()->previous()) ? back() : redirect()->route('work.contracts.index');

        return $redirect->with('success', 'تم حذف العقد بنجاح');
    }

    public function uploadAttachment(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorize('work.contracts.edit');
        $request->validateForm([
            'file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,gif,webp',
        ]);

        $file = $request->file('file');
        $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs("contract-attachments/{$contract->id}", $filename, 'public');

        ContractAttachment::create([
            'contract_id' => $contract->id,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()
            ->back()
            ->with('success', 'تم رفع المرفق بنجاح');
    }

    public function deleteAttachment(Contract $contract, ContractAttachment $attachment): RedirectResponse
    {
        $this->authorize('work.contracts.edit');
        if ($attachment->contract_id !== $contract->id) {
            abort(404);
        }
        $attachment->delete();

        return redirect()
            ->back()
            ->with('success', 'تم حذف المرفق بنجاح');
    }

    public function downloadAttachment(Contract $contract, ContractAttachment $attachment)
    {
        $this->authorize('work.contracts.view');
        if ($attachment->contract_id !== $contract->id) {
            abort(404);
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->original_filename);
    }

    public function viewAttachment(Contract $contract, ContractAttachment $attachment)
    {
        $this->authorize('work.contracts.view');
        if ($attachment->contract_id !== $contract->id) {
            abort(404);
        }

        return Storage::disk('public')->response(
            $attachment->file_path,
            $attachment->original_filename,
            ['Content-Disposition' => 'inline']
        );
    }

    /**
     * بيانات العلامة والطرفين لقالب الطباعة / PDF.
     *
     * @return array<string, mixed>
     */
    private function contractPrintViewData(Contract $contract): array
    {
        $contract->loadMissing(['client', 'creator', 'partyUser', 'attachments', 'paymentSchedules']);

        $logoDataUri = PdfExportHelper::logoDataUri() ?? '';

        $org = config('seo.organization', []);
        $officeName = branding()->displayName();
        $contactParts = array_filter([
            $org['telephone'] ?? null,
            $org['email'] ?? null,
        ]);

        $secondPartyValue = match ($contract->party_type) {
            'template' => '— يُحدَّد عند ربط القالب بطرف تعاقدي —',
            'employee' => $contract->partyUser?->name ?? '—',
            'other' => $contract->party_name ?: '—',
            default => $contract->client?->company ?: $contract->client?->name ?: ($contract->party_display_name ?? '—'),
        };

        $secondSignerCaption = match ($contract->party_type) {
            'template' => 'الطرف الثاني (يُحدد لاحقاً)',
            'employee' => 'توقيع الموظف — الطرف الثاني',
            'other' => 'توقيع الطرف الخارجي',
            default => 'توقيع العميل — الطرف الثاني',
        };

        $docTitle = $contract->party_type === 'template' ? 'قالب عقد' : 'وثيقة تعاقدية';

        $typeLabels = [
            'service' => 'خدمة',
            'maintenance' => 'صيانة',
            'consulting' => 'استشارة',
            'support' => 'دعم',
            'other' => 'أخرى',
        ];

        return [
            'contract' => $contract,
            'logoDataUri' => $logoDataUri,
            'officeName' => $officeName,
            'officeTagline' => (string) ($org['description'] ?? ''),
            'officeContact' => implode('  •  ', $contactParts),
            'officeDetails' => array_filter([
                'هاتف' => (string) ($org['telephone'] ?? ''),
                'بريد' => (string) ($org['email'] ?? ''),
                'الموقع' => (string) (branding()->domain() ?? ''),
            ], fn ($v) => trim((string) $v) !== ''),
            'secondPartyValue' => $secondPartyValue,
            'secondPartyDetails' => $this->contractSecondPartyDetails($contract),
            'secondPartyRoleLabel' => match ($contract->party_type) {
                'employee' => 'الطرف الثاني — الموظف',
                'other' => 'الطرف الثاني — طرف خارجي',
                'template' => 'الطرف الثاني — يُستكمل لاحقاً',
                default => 'الطرف الثاني — العميل',
            },
            'secondSignerCaption' => $secondSignerCaption,
            'docTitle' => $docTitle,
            'typeLabels' => $typeLabels,
            'typeLabel' => $typeLabels[$contract->type] ?? (string) $contract->type,
            'durationLabel' => $this->contractDurationLabel($contract),
            'valueInWords' => ArabicAmountWords::format($contract->value, $contract->currency),
            'descriptionBlocks' => PdfExportHelper::legalTextBlocks($contract->description),
            'termsBlocks' => PdfExportHelper::legalTextBlocks($contract->terms),
            'attachmentNames' => $contract->attachments->pluck('original_filename')->filter()->values()->all(),
            'paymentSchedules' => $contract->paymentSchedules,
            'paymentScheduleStatusLabels' => [
                'pending' => 'قيد الانتظار',
                'due' => 'مستحق',
                'paid' => 'مدفوع',
                'cancelled' => 'ملغي',
            ],
        ];
    }

    /**
     * بيانات الطرف الثاني المعروضة في بطاقة الأطراف بالمستند.
     *
     * @return array<string, string>
     */
    private function contractSecondPartyDetails(Contract $contract): array
    {
        $details = match ($contract->party_type) {
            'employee' => [
                'البريد' => (string) ($contract->partyUser?->email ?? ''),
            ],
            'other', 'template' => [],
            default => [
                'المسؤول' => (string) ($contract->client?->company ? ($contract->client?->name ?? '') : ''),
                'هاتف' => (string) ($contract->client?->phone ?? ''),
                'بريد' => (string) ($contract->client?->email ?? ''),
                'العنوان' => (string) ($contract->client?->address ?? ''),
                'رقم ضريبي' => (string) ($contract->client?->tax_number ?? ''),
            ],
        };

        return array_filter($details, fn ($v) => trim((string) $v) !== '');
    }

    /**
     * مدة العقد بصيغة بشرية (سنوات/أشهر/أيام) من تاريخي البدء والانتهاء.
     */
    private function contractDurationLabel(Contract $contract): string
    {
        if (! $contract->start_date || ! $contract->end_date) {
            return '—';
        }

        $start = $contract->start_date->copy()->startOfDay();
        $end = $contract->end_date->copy()->startOfDay();

        if ($end->lessThan($start)) {
            return '—';
        }

        $days = $start->diffInDays($end) + 1;
        $diff = $start->diff($end);

        // مدة أقل من شهر: رقم واحد يكفي بدل تكرار العدد بين قوسين
        if ($diff->y === 0 && $diff->m === 0) {
            return $days.' '.($days === 1 ? 'يوم' : 'يوماً');
        }

        $arabicCount = static fn (int $n, string $one, string $two, string $plural): string => match (true) {
            $n === 1 => $one,
            $n === 2 => $two,
            default => $n.' '.$plural,
        };

        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $arabicCount($diff->y, 'سنة', 'سنتان', 'سنوات');
        }
        if ($diff->m > 0) {
            $parts[] = $arabicCount($diff->m, 'شهر', 'شهران', 'أشهر');
        }
        if ($diff->d > 0 && $diff->y === 0) {
            $parts[] = $arabicCount($diff->d, 'يوم', 'يومان', 'يوماً');
        }

        $human = $parts === [] ? 'يوم واحد' : implode(' و', $parts);

        return $human.' ('.$days.' '.($days === 1 ? 'يوم' : 'يوماً').')';
    }

    /**
     * Print contract as PDF (draft)
     */
    public function print(Contract $contract)
    {
        $this->authorize('work.contracts.view');
        $user = auth()->user();
        if ($user->role === 'client' && (int) $contract->client_id !== (int) ($user->resolveLinkedClientId() ?? 0)) {
            abort(403);
        }

        $filename = branding()->exportFilename('contract_'.$contract->contract_number.'_'.now()->format('Y-m-d'), 'pdf');

        return PdfExportHelper::pdfDownloadResponse($this->contractPdfBytes($contract), $filename);
    }

    /**
     * PDF العقد بجودة الطباعة (Chromium) مع تراجع مضمون إلى DomPDF.
     */
    public function contractPdfBytes(Contract $contract): string
    {
        // مستند العقد المحفوظ يُطبع (ويُرسل) بنفس تصميم شاشته
        if (isset(BoqContractController::TYPES[$contract->execution_type]) && $contract->boq_document) {
            return app(BoqContractController::class)->pdfBytes($contract);
        }

        $p = static function ($text) {
            if ($text === null || $text === '') {
                return $text;
            }
            if (is_numeric($text)) {
                return $text;
            }

            return PdfExportHelper::reshapeText((string) $text);
        };

        $data = array_merge($this->contractPrintViewData($contract), [
            'p' => $p,
            'generatedAt' => now()->format('Y-m-d H:i'),
        ]);

        return PdfExportHelper::printQualityBytes(
            'work.contracts.print-quality',
            $data,
            static fn (): string => (string) PdfExportHelper::loadPdfFromHtml(
                view('work.contracts.print', $data)->render()
            )->output(),
        );
    }

    /**
     * Send contract email to client
     */
    public function sendEmail(Request $request, Contract $contract)
    {
        $this->authorize('work.contracts.edit');
        $request->validateForm([
            'email' => 'nullable|email',
            'message' => 'nullable|string|max:2000',
        ]);

        $contract->load('client');
        $clientEmail = $request->input('email') ?? $contract->client?->email;

        if (! $clientEmail) {
            return redirect()->back()->with('error', 'لا يوجد بريد مستلم. أدخل بريداً صالحاً أو اربط عقداً بعميل له بريد.');
        }

        $pdfPath = storage_path('app/temp/contract_'.\Illuminate\Support\Str::uuid().'.pdf');

        if (! is_dir(dirname($pdfPath))) {
            mkdir(dirname($pdfPath), 0755, true);
        }

        file_put_contents($pdfPath, $this->contractPdfBytes($contract));

        // Send email
        Mail::to($clientEmail)->send(new ContractMail($contract, $request->input('message'), $pdfPath));

        // Clean up temp file
        if (file_exists($pdfPath)) {
            unlink($pdfPath);
        }

        if ($contract->client_id) {
            ClientActivity::log(
                $contract->client_id,
                auth()->id(),
                'contract_emailed',
                'تم إرسال نسخة من العقد: '.$contract->contract_number,
                'Contract',
                $contract->id,
                null,
                $contract->contract_number
            );
        }

        return redirect()->back()->with('success', 'تم إرسال النسخة بنجاح');
    }

    /**
     * Get contract activity logs
     */
    public function activities(Contract $contract)
    {
        $this->authorize('work.contracts.view');

        $activities = ClientActivity::where('subject_type', 'Contract')
            ->where('subject_id', $contract->id)
            ->with('user:id,name')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'type' => $a->type,
                'action' => $a->action,
                'description' => $a->description,
                'user_name' => $a->user?->name ?? 'النظام',
                'old_value' => $a->old_value,
                'new_value' => $a->new_value,
                'created_at' => $a->created_at,
            ]);

        return response()->json([
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'subject' => $contract->subject,
            ],
            'activities' => $activities,
        ]);
    }
}
