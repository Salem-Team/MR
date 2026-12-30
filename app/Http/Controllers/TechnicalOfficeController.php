<?php

namespace App\Http\Controllers;

use App\Services\Inventory\SupplyOrderReceiving;
use App\Contracts\StockAvailability;
use App\Exports\SimpleTableExport;
use App\Http\Controllers\Concerns\ImportsSheet;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientAssignment;
use App\Models\ClientDocument;
use App\Models\ClientMaterial;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Services\NotificationService;
use App\Services\StageFieldsService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;

/** المكتب الفني: لا يعرض ولا يقبل أي أسعار أو بيانات مالية. */
class TechnicalOfficeController extends Controller
{
    use ImportsSheet;

    /** قوائم بيضاء: أي نوع ملف/نشاط خارجها لا يصل للمكتب الفني (file_type نص حر). */
    private const FILE_TYPES = ['2d', '3d', 'site_visit', 'design', 'drawings'];

    private const ORDER_STATUS = ['requested' => 'مطلوب', 'ordered' => 'تم الطلب من المورد', 'received' => 'تم الاستلام', 'cancelled' => 'ملغي'];

    private const AVAIL_LABEL = ['available' => 'متوفر', 'partial' => 'متوفر جزئياً', 'unavailable' => 'غير متوفر'];

    private const ACTIVITY_ACTIONS = ['workflow_updated', 'supply_order_created', 'supply_order_received', 'supply_order_cancelled', 'client_created', 'transferred_to_sales'];

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q'));
        $stages = \App\Models\WorkflowStage::allFor($user->tenant_id);
        $managed = $user->hasPermission(ClientWorkflowService::DEPARTMENTS['technical_office']['permission'])
            ? array_keys(array_filter($stages, fn (array $s) => ($s['department'] ?? null) === 'technical_office')) : [];

        $requests = ClientAssignment::query()->with(['client', 'user:id,name'])
            ->whereNull('completed_at')
            // غير الأدمن: الخامات، ومعها أي مرحلة مضافة (غير أساسية) يمسكها
            ->when($user->isSuperAdminOrAdmin(), fn ($b) => $b->where('stage', 'materials'), fn ($b) => $b->where(fn ($w) => $w
                ->where(fn ($h) => $h->heldBy($user)->whereNotIn('stage', array_diff(array_keys(ClientWorkflowService::STAGES), ['materials'])))
                // مدير القسم يتابع كل مراحل قسمه بعد توزيعها
                ->orWhereIn('stage', $managed)))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->whereHas('client', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                ->orWhereHas('client.materials', fn ($m) => $m->where('name', 'like', "%{$q}%"))))
            ->latest('assigned_at')->limit(200)->get()
            ->filter(fn ($a) => $a->client)
            ->map(fn ($a) => [
                'id' => $a->client->id, 'name' => $a->client->name, 'phone' => $a->client->phone,
                'unit_type' => $a->client->unit_type, 'unit_area' => $a->client->unit_area,
                'assigned_at' => $a->assigned_at?->toDateString(),
                'holder' => $managed ? ($stages[$a->stage]['name'] ?? $a->stage).' · '.($a->user?->name ?? 'غير موزعة') : null,
                'materials_count' => $a->client->materials()->count(),
                'shortage_count' => $a->client->materials()->where('availability', '!=', 'available')->count(),
            ])->values();

        return Inertia::render('TechnicalOffice/Index', ['requests' => $requests, 'q' => $q, 'eligible' => $this->openClients($user, true), 'stockItems' => $this->stockItems((int) $user->tenant_id), 'warehouses' => $this->warehouseOptions((int) $user->tenant_id), 'approved' => $this->approvedStudies($user, $q)]);
    }

    /** دراسات معتمدة: تظهر فقط لمن يملك صلاحية تعديلها. */
    private function approvedStudies(User $user, string $q): \Illuminate\Support\Collection
    {
        if (! $user->hasPermission('workflow.materials.edit_approved')) {
            return collect();
        }

        return ClientAssignment::query()->with('client:id,name,phone')->where('stage', 'materials')->whereNotNull('completed_at')
            ->when($q !== '', fn ($b) => $b->whereHas('client', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
            ->latest('completed_at')->limit(200)->get()->unique('client_id')
            ->filter(fn ($a) => $a->client && $this->isApproved($a->client->id))
            ->map(fn ($a) => ['id' => $a->client->id, 'name' => $a->client->name, 'phone' => $a->client->phone, 'approved_at' => $a->completed_at->toDateString()])
            ->take(50)->values();
    }

    /** أرقام كارت المكتب الفني في الداشبورد — بنفس نطاق رؤية صفحة المكتب. */
    public function cardStats(User $user): array
    {
        return [
            ['label' => 'طلبات دراسة', 'value' => $this->openClientsForScope($user)->count()],
            ['label' => 'نواقص', 'value' => $this->shortageQuery($user)->count()],
            ['label' => 'أوامر توريد مفتوحة', 'value' => $this->ordersQuery($user)->whereIn('status', ['requested', 'ordered'])->count()],
        ];
    }

    /** نظرة عامة: نفس نطاق رؤية المستخدم في صفحتي الطلبات والنواقص. */
    public function overview(Request $request): InertiaResponse
    {
        $user = $request->user();
        $requests = $this->openClientsQuery($user)->reorder('assigned_at')
            ->with(['client' => fn ($c) => $c->withCount(['materials', 'materials as shortage_count' => fn ($m) => $m->where('availability', '!=', 'available')])])
            ->get()->filter(fn ($a) => $a->client)->unique('client_id')
            ->map(fn ($a) => [
                'id' => $a->client->id, 'name' => $a->client->name, 'assigned_at' => $a->assigned_at?->toDateString(),
                'materials_count' => $a->client->materials_count, 'shortage_count' => $a->client->shortage_count,
            ])->values();
        $shortages = $this->shortageQuery($user)->get();

        return Inertia::render('TechnicalOffice/Overview', [
            'kpis' => [
                'requests' => $requests->count(),
                'not_started' => $requests->where('materials_count', 0)->count(),
                'shortages' => $shortages->count(),
                'open_orders' => $this->ordersQuery($user)->whereIn('status', ['requested', 'ordered'])->count(),
            ],
            // الأقدم أولاً: الأطول انتظاراً
            'waiting' => $requests->take(8)->values(),
            'topMissing' => $shortages->groupBy(fn ($m) => $m->name.'|'.$m->unit)->map(fn ($g) => [
                'name' => $g->first()->name, 'unit' => $g->first()->unit,
                'missing' => $g->sum(fn ($m) => max(0, $m->missingQty())), 'clients' => $g->unique('client_id')->count(),
            ])->sortByDesc('clients')->take(8)->values(),
        ]);
    }

    /** إضافة طلب دراسة: عميل موجود فعلاً في مرحلة الخامات وبدون خامات (لا يُنشأ عميل ولا تُنقل مرحلة من هنا). */
    public function storeRequest(Request $request, StockAvailability $stock)
    {
        $client = $this->clientFromInput($request);
        if ($client->materials()->exists()) {
            throw ValidationException::withMessages(['client_id' => 'العميل لديه خامات بالفعل']);
        }
        $client->materials()->create($this->materialData($request, $stock, $client));

        return redirect("/technical-office/{$client->id}");
    }

    /** إضافة نقص: الحالة من المخزون، وخامة بنفس الاسم والوحدة للعميل تُحدَّث بدل التكرار. */
    public function storeShortage(Request $request, StockAvailability $stock)
    {
        $this->upsertShortage($this->clientFromInput($request), $request->all(), $stock);

        return back();
    }

    private function upsertShortage(Client $client, array $input, StockAvailability $stock): void
    {
        DB::transaction(function () use ($client, $input, $stock) {
            $existing = $this->releaseExisting($client, $input);
            if ($existing?->supply_order_id) {
                throw ValidationException::withMessages(['name' => 'الخامة عليها أمر توريد بالفعل ولا يمكن تعديل كمياتها']);
            }
            $input += ['warehouse_id' => $existing?->warehouse_id];
            $data = $this->materialDataFrom($input, $stock, $client, (int) $existing?->delivered_qty);
            $existing ? $existing->update($data) : $client->materials()->create($data);
        });
    }

    /** خامة العميل بنفس الاسم والوحدة، محرَّرة الحجز كي لا يخصم من متاحها عند إعادة الحساب (داخل معاملة). */
    private function releaseExisting(Client $client, array $input): ?ClientMaterial
    {
        $m = $client->materials()->where('name', $input['name'] ?? null)->where('unit', $input['unit'] ?? null)->first();
        if ($m) {
            app(\App\Services\Inventory\ReservationService::class)->releaseMaterial($m);
        }

        return $m;
    }

    /** استيراد نواقص من Excel: كل الصفوف في معاملة واحدة، وأي صف خاطئ يلغي الاستيراد كله. */
    public function importShortages(Request $request, StockAvailability $stock)
    {
        $clients = $this->openClientsForScope($request->user());

        return $this->importSheet($request, 4, fn ($lines, &$errors) => $this->eachRow($lines, $errors, function ($r) use ($clients, $stock) {
            $client = $this->pickClient($clients, $r[0]);
            $this->upsertShortage($client, ['name' => $r[1], 'unit' => $r[2], 'quantity' => $r[3]], $stock);
        }));
    }

    /** استيراد طلبات دراسة: صف لكل خامة، والعميل في مرحلة الخامات وبدون خامات (نفس شرط نافذة الإضافة). */
    public function importRequests(Request $request, StockAvailability $stock)
    {
        $clients = $this->openClientsForScope($request->user(), true);

        return $this->importSheet($request, 4, fn ($lines, &$errors) => $this->eachRow($lines, $errors, function ($r) use ($clients, $stock) {
            $client = $this->pickClient($clients, $r[0], 'عميل غير موجود ضمن عملائك في مرحلة الخامات أو لديه خامات بالفعل');
            $client->materials()->create($this->materialDataFrom(['name' => $r[1], 'unit' => $r[2], 'quantity' => $r[3]], $stock, $client));
        }));
    }

    /** استيراد حصر خامات عميل واحد (أعمدة التصدير): خامة بنفس الاسم والوحدة تُحدَّث، وغيرها تُضاف. */
    public function importReview(Request $request, Client $client, StockAvailability $stock)
    {
        $this->guard($client, $request->user());

        return $this->importSheet($request, 4, fn ($lines, &$errors) => $this->eachRow($lines, $errors, function ($r) use ($client, $stock) {
            $existing = $this->releaseExisting($client, ['name' => $r[1], 'unit' => $r[2]]); // importSheet داخل معاملة
            $data = $this->materialDataFrom(['name' => $r[1], 'unit' => $r[2], 'quantity' => $r[3], 'warehouse_id' => $existing?->warehouse_id], $stock, $client, (int) $existing?->delivered_qty);
            if ($existing && $data['availability'] === 'available') {
                $data['supply_order_id'] = null;
            }
            $existing ? $existing->update($data) : $client->materials()->create($data);
        }));
    }

    /**
     * استيراد أوامر توريد: صف لكل خامة (العميل | الخامة برقمها أو اسمها | الوحدة اختياري)،
     * وكل عميل في الملف يحصل على أمر واحد بنفس قواعد نافذة الإضافة (ناقصة وبدون أمر).
     */
    public function importSupplyOrders(Request $request)
    {
        $user = $request->user();
        $clients = $this->openClientsForScope($user);

        return $this->importSheet($request, 3, function ($lines, &$errors) use ($clients, $user) {
            $groups = [];
            $count = $this->eachRow($lines, $errors, function ($r, $line) use ($clients, &$groups) {
                $client = $this->pickClient($clients, $r[0]);
                $all = $client->materials()->get();
                $found = is_numeric($r[1]) && $all->contains('id', (int) $r[1])
                    ? $all->where('id', (int) $r[1])
                    : $all->where('name', (string) $r[1])->when($r[2] !== null, fn ($c) => $c->where('unit', (string) $r[2]));
                if ($found->count() !== 1) {
                    throw ValidationException::withMessages(['material' => $found->isEmpty() ? 'خامة غير موجودة للعميل' : 'اسم الخامة مكرر، استخدم رقم الخامة']);
                }
                $material = $found->first();
                if ($material->availability === 'available' || $material->supply_order_id !== null) {
                    throw ValidationException::withMessages(['material' => 'خامة غير ناقصة أو عليها أمر توريد بالفعل']);
                }
                $groups[$client->id]['client'] = $client;
                $groups[$client->id]['lines'][$line] = $material->id;
            });
            if ($errors) {
                return $count;
            }
            foreach ($groups as $g) {
                try {
                    $this->placeSupplyOrder($g['client'], $user, array_values(array_unique(array_values($g['lines']))));
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first();
                    foreach (array_keys($g['lines']) as $line) {
                        $errors[] = "الصف {$line}: {$msg}";
                    }
                }
            }

            return $count;
        });
    }

    public function requestsTemplate()
    {
        return Excel::download(new SimpleTableExport(['العميل', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], [['اسم العميل أو رقمه', 'جبس', 'م2', 100]], 'طلبات الدراسة'), 'study-requests-template.xlsx');
    }

    public function supplyOrdersTemplate()
    {
        return Excel::download(new SimpleTableExport(['العميل (اسم أو رقم)', 'الخامة (رقم أو اسم)', 'الوحدة (اختياري)'], [['اسم العميل', 'جبس', 'م2']], 'أوامر التوريد'), 'supply-orders-template.xlsx');
    }

    public function reviewTemplate(Request $request, Client $client)
    {
        $this->guard($client, $request->user());

        return Excel::download(new SimpleTableExport(['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة'], [[1, 'جبس', 'م2', 100]], 'حصر الخامات'), "study-{$client->id}-template.xlsx");
    }

    /** العميل بالرقم أو الاسم من القائمة المسموحة فقط (عملاء المستخدم/المستأجر)؛ غير ذلك يرفض الصف. */
    private function pickClient($clients, $key, string $notFound = 'عميل غير موجود ضمن عملائك في مرحلة الخامات'): Client
    {
        $matches = $clients->filter(fn ($c) => (string) $c['id'] === (string) $key || $c['name'] === (string) $key)->values();
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['client' => $matches->isEmpty() ? $notFound : 'اسم العميل مكرر، استخدم رقم العميل']);
        }

        return Client::findOrFail($matches[0]['id']);
    }

    public function shortagesTemplate()
    {
        return Excel::download(new SimpleTableExport(['العميل', 'الخامة', 'الوحدة', 'المطلوب'], [['اسم العميل', 'جبس', 'م2', 100]], 'نواقص'), 'shortages-template.xlsx');
    }

    public function exportShortages(Request $request)
    {
        $rows = $this->shortageQuery($request->user())->with(['client:id,name', 'supplyOrder:id,number,status'])->latest('id')->get()
            ->map(fn (ClientMaterial $m) => $this->safeExportRow([$m->client?->name, $m->name, $m->unit, (float) $m->quantity, (float) $m->available_qty, max(0, $m->missingQty()), $m->supplyOrder?->number ?? '—', self::ORDER_STATUS[$m->supplyOrder?->status] ?? 'بدون أمر']))->all();

        return Excel::download(new SimpleTableExport(['العميل', 'الخامة', 'الوحدة', 'المطلوب', 'المتاح', 'الناقص', 'أمر التوريد', 'الحالة'], $rows, 'النواقص'), 'shortages.xlsx');
    }

    public function exportSupplyOrders(Request $request)
    {
        $rows = $this->ordersQuery($request->user())->with('client:id,name')->withCount('materials')->latest('id')->get()
            ->map(fn ($o) => $this->safeExportRow([$o->number, $o->client?->name, $o->materials_count, $o->requested_at?->toDateString(), self::ORDER_STATUS[$o->status] ?? $o->status]))->all();

        return Excel::download(new SimpleTableExport(['رقم الأمر', 'العميل', 'عدد الخامات', 'تاريخ الطلب', 'الحالة'], $rows, 'أوامر التوريد'), 'supply-orders.xlsx');
    }

    public function exportRequests(Request $request)
    {
        $user = $request->user();
        $rows = ClientAssignment::query()->with('client')->whereNull('completed_at')->where('stage', 'materials')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->heldBy($user))
            ->latest('assigned_at')->get()->filter(fn ($a) => $a->client)
            ->map(fn ($a) => $this->safeExportRow([
                $a->client->name, $a->client->phone, implode(' · ', array_filter([$a->client->unit_type, $a->client->unit_area])),
                $a->assigned_at?->toDateString(), $a->client->materials()->count(), $a->client->materials()->where('availability', '!=', 'available')->count(),
            ]))->values()->all();

        return Excel::download(new SimpleTableExport(['العميل', 'الموبايل', 'الوحدة', 'تاريخ الاستلام', 'الخامات', 'النواقص'], $rows, 'طلبات الدراسة'), 'study-requests.xlsx');
    }

    public function exportReview(Request $request, Client $client)
    {
        $this->guard($client, $request->user());
        $rows = $client->materials()->orderBy('id')->get()->values()
            ->map(fn (ClientMaterial $m, $i) => $this->safeExportRow([$i + 1, $m->name, $m->unit, (float) $m->quantity, (float) $m->available_qty, max(0, $m->missingQty()), self::AVAIL_LABEL[$m->availability] ?? $m->availability]))->all();

        return Excel::download(new SimpleTableExport(['#', 'الخامة', 'الوحدة', 'الكمية المطلوبة', 'الكمية المتاحة', 'الناقص', 'حالة التوفر'], $rows, 'حصر الخامات'), "study-{$client->id}.xlsx");
    }

    public function show(Request $request, Client $client): InertiaResponse
    {
        $user = $request->user();
        // يفتح الصفحة أيضاً من يمسك مرحلة أخرى (للرفع والملاحظة)؛ الخامات تبقى خلف guard()
        $workflow = app(ClientWorkflowService::class);
        $held = $workflow->heldStages($client, $user);
        $open = $client->assignments()->whereNull('completed_at')->latest('id')->first();
        // مدير القسم يفتحها ليوزع المرحلة ولو كانت مع موظف من قسمه
        $candidates = $open ? $workflow->departmentCandidates($client, $open, $user) : null;
        if ($held === [] && $candidates === null) {
            $this->guard($client, $user);
        }
        $blind = $user->isMoneyBlind();
        $heldStages = array_map(fn (string $k) => ['key' => $k, 'label' => ClientWorkflowService::logLabel($client->tenant_id, $k)], $held);
        $openStage = $open?->stage;

        $materials = $client->materials()->with('warehouse:id,name')->orderBy('id')->get()->map(fn (ClientMaterial $m) => [
            'id' => $m->id, 'name' => $m->name, 'spec' => $m->spec, 'quantity' => (float) $m->quantity, 'unit' => $m->unit,
            'availability' => $m->availability, 'available_qty' => (float) $m->available_qty, 'missing' => max(0, $m->missingQty()),
            'supply_order_id' => $m->supply_order_id, 'note' => $m->note, 'reserved_qty' => (float) $m->reserved_qty, 'warehouse_id' => $m->warehouse_id, 'warehouse' => $m->warehouse?->name,
        ]);
        $orders = SupplyOrder::query()->where('client_id', $client->id)->withCount('materials')->latest('id')->get()
            ->map(fn ($o) => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'materials_count' => $o->materials_count, 'requested_at' => $o->requested_at?->toDateString()]);

        // بعد اعتماد العميل: المكتب الفني يرى نسخة 2D المعتمدة فقط (العملاء القدامى بلا اعتماد يرون الكل)
        $approved = ClientDocument::query()->where('client_id', $client->id)->where('file_type', '2d')->where('review_status', 'approved')->max('id');
        $docs = ClientDocument::query()->where('client_id', $client->id)->whereIn('file_type', [...self::FILE_TYPES, ...array_column($heldStages, 'label')])->latest('id')->get()
            ->reject(fn ($d) => $approved && $d->file_type === '2d' && $d->id !== (int) $approved)
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'file_type' => $d->id === (int) $approved ? '2D معتمد' : $d->file_type, 'url' => $d->download_url]);

        $activities = ClientActivity::query()->where('client_id', $client->id)
            ->where(fn ($b) => $b->whereIn('action', self::ACTIVITY_ACTIONS)
                ->orWhere(fn ($n) => $n->where('action', 'stage_note')->whereIn('new_value', $held)))
            ->when($blind, fn ($b) => $b->where('description', 'not like', '%«'.ClientWorkflowService::LABELS['offer'].'»%')
                ->where('description', 'not like', '%«'.ClientWorkflowService::LABELS['boq_pricing'].'»%'))
            ->latest('id')->limit(50)->get()
            ->map(fn ($a) => ['id' => $a->id, 'description' => $a->action === 'stage_note' ? $a->old_value : $a->description, 'created_at' => $a->created_at?->toDateTimeString()]);

        // حقول المرحلة المفتوحة التي يمسكها: من لا يفتح صفحة العميل يعبّيها من هنا
        $stageFields = null;
        if ($open && in_array($open->stage, $held, true) && ($fields = StageFieldsService::fields($client->tenant_id, $open->stage))) {
            $fieldDocs = $client->documents()->whereKey(collect($open->meta['fields'] ?? [])->filter(fn ($v) => is_array($v))->flatten()->all())->get()->keyBy('id');
            $stageFields = ['stage' => $open->stage, 'fields' => $fields, 'values' => (object) StageFieldsService::values($client->tenant_id, $open, $fieldDocs, $user)];
        }

        return Inertia::render('TechnicalOffice/Review', [
            'stageFields' => $stageFields,
            'nextStage' => app(ClientWorkflowService::class)->nextStage($client, 'materials'),
            'assignee' => $candidates ? $open->user?->only('id', 'name') : null,
            'assignCandidates' => $candidates?->map->only(['id', 'name'])->values()->all(),
            'canEdit' => $this->canEdit($client, $user),
            'approved' => $this->isApproved($client->id),
            'client' => $client->only('id', 'name', 'phone', 'unit_type', 'unit_location', 'unit_finishing', 'unit_area'),
            'costType' => ClientWorkflowService::COST_TYPES[app(ClientWorkflowService::class)->meetingMeta($client)['cost_type'] ?? ''] ?? null,
            'engineer' => ClientAssignment::query()->where('client_id', $client->id)->where('stage', 'visit')->whereNotNull('user_id')->latest('id')->first()?->user?->name,
            'visitFiles' => $docs->values(),
            'documents' => $docs,
            'activities' => $activities,
            'materials' => $materials,
            'stockItems' => $this->stockItems((int) $client->tenant_id),
            'warehouses' => $this->warehouseOptions((int) $client->tenant_id),
            'summary' => [
                'total' => $materials->count(),
                'available' => $materials->where('availability', 'available')->count(),
                'partial' => $materials->where('availability', 'partial')->count(),
                'unavailable' => $materials->where('availability', 'unavailable')->count(),
            ],
            'supplyOrders' => $orders,
            'boqUrl' => $user->canBoq() ? route('clients.boq.show', $client) : null,
            'heldStages' => $heldStages,
            'canFinishStage' => $openStage !== 'materials' && in_array($openStage, $held, true),
            'canComplete' => $openStage === 'materials' && $materials->isNotEmpty() && ! $materials->contains(fn ($m) => $m['availability'] !== 'available' && ! $m['supply_order_id']),
            'stages' => $this->stages($client, $blind),
        ]);
    }

    public function storeMaterial(Request $request, Client $client, StockAvailability $stock)
    {
        $this->guard($client, $request->user());
        $client->materials()->create($this->materialData($request, $stock, $client));

        return back();
    }

    public function updateMaterial(Request $request, Client $client, ClientMaterial $material, StockAvailability $stock)
    {
        $this->guard($client, $request->user());
        abort_unless($material->client_id === $client->id, 404);
        DB::transaction(function () use ($request, $stock, $client, $material) {
            app(\App\Services\Inventory\ReservationService::class)->releaseMaterial($material); // كي لا يخصم حجزه القديم من متاحه
            $data = $this->materialData($request, $stock, $client, (int) $material->delivered_qty);
            if ($data['availability'] === 'available') {
                $data['supply_order_id'] = null;
            }
            $material->update($data);
        });

        return back();
    }

    public function supplyOrder(Request $request, Client $client)
    {
        $user = $request->user();
        $this->guard($client, $user);
        // اختيار اختياري (نافذة الإضافة): معرفات خامات ناقصة بدون أمر؛ بدونه تُغطى كل الناقصة. الأمر يغطي كامل الناقص.
        $picked = $request->validate(['materials' => ['sometimes', 'array', 'min:1'], 'materials.*' => ['integer']])['materials'] ?? null;

        $this->placeSupplyOrder($client, $user, $picked);

        return back();
    }

    /** أمر توريد واحد لخامات ناقصة بدون أمر (المختارة أو كلها)؛ الأمر يغطي كامل الناقص. */
    private function placeSupplyOrder(Client $client, User $user, ?array $picked): void
    {
        DB::transaction(function () use ($client, $user, $picked) {
            Client::query()->withoutGlobalScopes()->whereKey($client->id)->lockForUpdate()->first();
            $short = $client->materials()->where('availability', '!=', 'available')->whereNull('supply_order_id')->get();
            if ($picked) {
                $short = $short->whereIn('id', $picked)->values();
                if ($short->count() !== count(array_unique($picked))) {
                    throw ValidationException::withMessages(['materials' => 'خامة غير ناقصة أو عليها أمر توريد بالفعل']);
                }
            }
            if ($short->isEmpty()) {
                throw ValidationException::withMessages(['materials' => 'لا توجد خامات ناقصة بدون أمر توريد']);
            }
            $short->each(fn ($m) => SupplyOrderReceiving::assertWhole($m->name, (float) $m->quantity - (float) $m->available_qty, 'materials'));
            $order = $this->createOrder($client, $user);
            ClientMaterial::query()->whereKey($short->modelKeys())->update(['supply_order_id' => $order->id, 'ordered_qty' => DB::raw('quantity - available_qty')]);
            ClientActivity::log($client->id, $user->id, 'supply_order_created', "طلب أمر توريد {$order->number} لعدد {$short->count()} خامة");

            $finance = User::query()->withoutGlobalScope('tenant')->where('tenant_id', $client->tenant_id)->where('status', 'active');
            $staff = (clone $finance)->holdingRole('accountant')->get();
            foreach ($staff->isEmpty() ? $finance->where('role', 'admin')->get() : $staff as $u) {
                NotificationService::activity($u, 'أمر توريد جديد', "أمر التوريد {$order->number} للعميل {$client->name}", '/technical-office/shortages?tab=orders');
            }
        });
    }

    public function updateSupplyOrder(Request $request, SupplyOrder $order)
    {
        $this->guard($order->client, $request->user());
        $status = $request->validate(['status' => ['required', 'in:cancelled,received']])['status'];
        $allowed = $status === 'cancelled' ? ['requested'] : ['requested', 'ordered'];
        DB::transaction(function () use ($order, $status, $request, $allowed) {
            $order = SupplyOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail(); // المالية قد تكون حرّكته
            if (! in_array($order->status, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'لا يمكن تغيير حالة الأمر']);
            }
            if ($status === 'received') {
                SupplyOrderReceiving::applyForm($order, $request);
            }
            $order->update(['status' => $status, 'received_at' => $status === 'received' ? now() : null]);
            if ($status === 'cancelled') {
                $order->materials()->update(['supply_order_id' => null]);
            }
            ClientActivity::log($order->client_id, $request->user()->id, 'supply_order_'.$status, ($status === 'received' ? 'استلام' : 'إلغاء')." أمر التوريد {$order->number}");
        });

        return back();
    }

    /** تعديل الأمر قبل بدء الشراء: خاماته وكمياتها وملاحظاته. */
    public function editSupplyOrder(Request $request, SupplyOrder $order)
    {
        // يعدّله الأدمن ومن طلبه حتى بعد اعتماد الدراسة؛ غيرهما بنفس شرط المرحلة المفتوحة
        $user = $request->user();
        if (! $user->isSuperAdminOrAdmin() && (int) $order->requested_by !== (int) $user->id) {
            $this->guard($order->client, $user);
        }
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'materials' => ['required', 'array', 'min:1'],
            'materials.*.id' => ['required', 'integer', 'distinct'],
            'materials.*.ordered_qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ], ['materials.required' => 'اختر خامة واحدة على الأقل', 'materials.*.ordered_qty.gt' => 'الكمية يجب أن تكون أكبر من صفر']);

        DB::transaction(function () use ($order, $data, $request) {
            $order = SupplyOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'requested') {
                throw ValidationException::withMessages(['status' => 'لا يمكن تعديل الأمر بعد بدء الشراء']);
            }
            $lines = collect($data['materials'])->pluck('ordered_qty', 'id');
            // المسموح: خامات الأمر نفسه أو ناقص نفس العميل بدون أمر
            $allowed = ClientMaterial::query()->where('client_id', $order->client_id)->whereKey($lines->keys()->all())
                ->where(fn ($q) => $q->where('supply_order_id', $order->id)
                    ->orWhere(fn ($q) => $q->whereNull('supply_order_id')->where('availability', '!=', 'available')))
                ->pluck('id');
            if ($allowed->count() !== $lines->count()) {
                throw ValidationException::withMessages(['materials' => 'خامة غير ناقصة أو عليها أمر توريد آخر']);
            }
            // بعد اعتماد الدراسة لا يمكن طلب أمر جديد، فإزالة خامة تتركها ناقصة بلا أمر
            if ($order->materials()->whereNotIn('id', $allowed)->exists()
                && ! ClientAssignment::query()->where('client_id', $order->client_id)->where('stage', 'materials')->whereNull('completed_at')->exists()
                && ! $this->canEdit($order->client, $request->user())) {
                throw ValidationException::withMessages(['materials' => 'لا يمكن إزالة خامة بعد اعتماد الدراسة']);
            }
            ClientMaterial::query()->whereKey($lines->keys()->all())->get(['id', 'name'])
                ->each(fn ($m) => SupplyOrderReceiving::assertWhole($m->name, (float) $lines[$m->id], 'materials'));
            $order->materials()->whereNotIn('id', $allowed)->update(['supply_order_id' => null, 'ordered_qty' => null]);
            foreach ($lines as $id => $qty) {
                ClientMaterial::query()->whereKey($id)->update(['supply_order_id' => $order->id, 'ordered_qty' => $qty]);
            }
            $order->update(['notes' => $data['notes'] ?? null]);
            ClientActivity::log($order->client_id, $request->user()->id, 'supply_order_updated', "تعديل أمر التوريد {$order->number}");
        });

        return back();
    }

    public function complete(Request $request, Client $client, ClientWorkflowService $workflow)
    {
        $this->guard($client, $request->user());
        $workflow->complete($client, $request->user(), 'materials');

        // وجهة ثابتة لا رابط من المستخدم (لا open redirect)
        return redirect($request->input('return') === 'journey' ? "/leads/{$client->id}?tab=journey" : '/technical-office');
    }

    public function shortages(Request $request): InertiaResponse
    {
        $shortages = ClientMaterial::query()->with(['client:id,name', 'supplyOrder:id,number,status'])
            ->where('availability', '!=', 'available')->latest('id')->limit(500)->get()
            ->map(fn (ClientMaterial $m) => [
                'id' => $m->id, 'client_id' => $m->client_id, 'client' => $m->client?->name, 'name' => $m->name, 'unit' => $m->unit,
                'quantity' => (float) $m->quantity, 'missing' => $m->missingQty(),
                'order_number' => $m->supplyOrder?->number, 'order_status' => $m->supplyOrder?->status,
            ]);
        // نفس شرط guard(): بعد اعتماد الدراسة يرفض الخادم تغيير حالة الأمر، فلا نعرض أزراره
        $openIds = $this->openClientsForScope($request->user())->pluck('id')->flip();
        $delayedBefore = now()->subDays(Inventory\SupplyOrderController::DELAYED_AFTER_DAYS);
        $orders = SupplyOrder::query()->with(['client:id,name', 'supplier:id,name', 'materials'])->withCount('materials')->latest('id')->limit(200)->get()
            ->map(fn ($o) => ['can_act' => $act = $openIds->has($o->client_id) || (in_array($o->status, ['requested', 'ordered'], true) && $o->client && $this->canEdit($o->client, $request->user())), 'can_edit' => $o->status === 'requested' && ($act || $request->user()->isSuperAdminOrAdmin() || (int) $o->requested_by === (int) $request->user()->id), 'id' => $o->id, 'number' => $o->number, 'client' => $o->client?->name, 'status' => $o->status, 'materials_count' => $o->materials_count, 'supplier_id' => $o->supplier_id, 'requested_at' => $o->requested_at?->toDateString(), 'received_at' => $o->received_at?->toDateString(), 'client_id' => $o->client_id, 'notes' => $o->notes,
                'supplier' => $o->supplier?->name, 'is_delayed' => in_array($o->status, ['requested', 'ordered'], true) && $o->requested_at?->lt($delayedBefore),
                'materials' => $o->materials->map(fn (ClientMaterial $m) => ['id' => $m->id, 'name' => $m->name, 'unit' => $m->unit, 'qty' => $m->orderQty()])->values()]);

        return Inertia::render('TechnicalOffice/Shortages', ['shortages' => $shortages, 'orders' => $orders, 'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']), 'canCost' => ! $request->user()->isMoneyBlind(), 'clients' => $this->openClients($request->user()), 'stockItems' => $this->stockItems((int) $request->user()->tenant_id), 'warehouses' => $this->warehouseOptions((int) $request->user()->tenant_id), 'tab' => $request->query('tab') === 'orders' ? 'orders' : 'shortages']);
    }

    /** نواقص يراها المستخدم: الأدمن الكل، وغيره عملاؤه المفتوحون فقط (التصدير لا يوسع ما تعرضه الصفحة). */
    private function shortageQuery(User $user)
    {
        return ClientMaterial::query()->where('availability', '!=', 'available')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->whereIn('client_id', $this->openClientsForScope($user)->pluck('id')));
    }

    private function ordersQuery(User $user)
    {
        return SupplyOrder::query()
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->whereIn('client_id', $this->openClientsForScope($user)->pluck('id')));
    }

    /** رقم SO-{سنة}-{تسلسل} من أكبر تسلسل موجود؛ يعيد المحاولة عند تعارض unique(tenant_id, number). */
    private function createOrder(Client $client, User $user): SupplyOrder
    {
        for ($i = 1; ; $i++) {
            $prefix = 'SO-'.now()->year.'-';
            $max = SupplyOrder::query()->where('tenant_id', $client->tenant_id)->where('number', 'like', $prefix.'%')->pluck('number')
                ->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;
            try {
                return DB::transaction(fn () => SupplyOrder::create([
                    'tenant_id' => $client->tenant_id, 'client_id' => $client->id, 'status' => 'requested',
                    'number' => sprintf('%s%03d', $prefix, $max + $i), 'requested_by' => $user->id, 'requested_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                if ($i >= 5) {
                    throw $e;
                }
            }
        }
    }

    private function openClientsQuery(User $user, bool $withoutMaterials = false)
    {
        return ClientAssignment::query()->with('client:id,name')->whereNull('completed_at')->where('stage', 'materials')
            ->when(! $user->isSuperAdminOrAdmin(), fn ($b) => $b->heldBy($user))
            ->when($withoutMaterials, fn ($b) => $b->whereDoesntHave('client.materials'))
            ->latest('assigned_at');
    }

    /** عملاء مرحلة الخامات للقوائم (حد ٢٠٠). */
    private function openClients(User $user, bool $withoutMaterials = false)
    {
        return $this->openClientsQuery($user, $withoutMaterials)->limit(200)->get()->filter(fn ($a) => $a->client)
            ->map(fn ($a) => ['id' => $a->client->id, 'name' => $a->client->name])->unique('id')->values();
    }

    /** كل العملاء المفتوحين في المرحلة — للاستيراد والتصدير (بدون حد). */
    private function openClientsForScope(User $user, bool $withoutMaterials = false)
    {
        return $this->openClientsQuery($user, $withoutMaterials)->get()->filter(fn ($a) => $a->client)
            ->map(fn ($a) => ['id' => $a->client->id, 'name' => $a->client->name])->unique('id')->values();
    }

    /** @param  array<int, mixed>  $row */
    private function clientFromInput(Request $request): Client
    {
        $client = Client::findOrFail($request->validate(['client_id' => ['required', 'integer']])['client_id']);
        $this->guard($client, $request->user());

        return $client;
    }

    /** الأدمن أو مسؤول مرحلة الخامات المفتوحة للعميل فقط. */
    private function stockItems(int $tenantId): \Illuminate\Support\Collection
    {
        return app(\App\Services\InventoryStockAvailability::class)->options($tenantId);
    }

    private function warehouseOptions(int $tenantId): \Illuminate\Support\Collection
    {
        return \App\Models\Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('id')->get(['id', 'name']);
    }

    private function guard(Client $client, User $user): void
    {
        abort_unless($this->canEdit($client, $user), 403);
    }

    /** المرحلة مفتوحة: الأدمن أو مسؤولها. بعد الاعتماد: صلاحية التعديل بعد الاعتماد. */
    private function canEdit(Client $client, User $user): bool
    {
        $open = ClientAssignment::query()->where('client_id', $client->id)->whereNull('completed_at')->where('stage', 'materials')->first();

        return $open
            ? $user->isSuperAdminOrAdmin() || app(ClientWorkflowService::class)->holds($open, $user)
            : $user->hasPermission('workflow.materials.edit_approved') && $this->isApproved($client->id);
    }

    /** معتمدة = آخر صف خامات أُنهي بالاعتماد (returned=false)، لا بالإرجاع ولا بإغلاق الرحلة. */
    private function isApproved(int $clientId): bool
    {
        $last = ClientAssignment::query()->where('client_id', $clientId)->where('stage', 'materials')->latest('id')->first();

        return $last?->completed_at !== null && ($last->meta['returned'] ?? null) === false;
    }

    private function materialData(Request $request, StockAvailability $stock, Client $client, int $delivered = 0): array
    {
        return $this->materialDataFrom($request->all(), $stock, $client, $delivered);
    }

    private function materialDataFrom(array $input, StockAvailability $stock, Client $client, int $delivered = 0): array
    {
        $data = app(\App\Services\ClientMaterialService::class)->dataFrom($input, $stock, $client, $delivered);
        // كل كتابة خامة تمر من هنا؛ ما بعد الاعتماد يُسجَّل في سجل العميل
        if ($this->isApproved($client->id)) {
            ClientActivity::log($client->id, auth()->id(), 'workflow_updated', "تعديل بعد اعتماد الدراسة: {$data['name']} — {$data['quantity']} {$data['unit']}");
        }

        return $data;
    }

    /** 3 مراحل لغير المالية/الأدمن؛ الخامسة والرابعة تُحسبان من الصفوف الموجودة. */
    private function stages(Client $client, bool $blind): array
    {
        $rows = ClientAssignment::query()->where('client_id', $client->id)->get();
        $status = fn (string $s) => $rows->contains(fn ($r) => $r->stage === $s && ! $r->completed_at) ? 'current'
            : ($rows->contains(fn ($r) => $r->stage === $s && $r->completed_at) ? 'done' : 'upcoming');

        $stages = [
            ['key' => 'data', 'label' => 'بيانات العميل', 'status' => $status('data')],
            ['key' => 'visit', 'label' => 'المعاينة', 'status' => $status('visit')],
            ['key' => 'materials', 'label' => 'الدراسة الفنية', 'status' => $status('materials')],
        ];
        if (! $blind) {
            $offer = $status('offer');
            $stages[] = ['key' => 'offer', 'label' => 'العرض', 'status' => $offer];
            $stages[] = ['key' => 'contract', 'label' => 'التنفيذ', 'status' => $offer === 'done' ? 'current' : 'upcoming'];
        }

        return $stages;
    }
}
