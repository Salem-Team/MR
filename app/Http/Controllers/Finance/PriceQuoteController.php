<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Contract;
use App\Models\Finance\PriceQuote;
use App\Services\Finance\PriceQuoteCalculationService;
use App\Services\NotificationService;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PriceQuoteController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.price_quotes.view');
        // عقود 3D (عروض بها offer) تخص «العقود» في الـCRM وحدها
        $query = PriceQuote::query()->whereNull('offer')
            ->orderBy(match ($request->get('sort')) {
                'amount' => 'total', // اسم العمود في الجدول المعروض
                'quote_number', 'client_name', 'status', 'quote_date', 'expiry_date' => $request->get('sort'),
                default => 'created_at',
            }, $request->get('direction') === 'asc' ? 'asc' : 'desc')->orderByDesc('id');

        $query->search($request->search);
        $query->ofStatus($request->status);
        $query->forClient($request->client_id);

        $quotes = $query->paginate($this->perPage($request, 15))->withQueryString();

        $stats = [
            'total' => PriceQuote::whereNull('offer')->count(),
            'draft' => PriceQuote::whereNull('offer')->where('status', 'draft')->count(),
            'sent' => PriceQuote::whereNull('offer')->where('status', 'sent')->count(),
            'accepted' => PriceQuote::whereNull('offer')->where('status', 'accepted')->count(),
            'rejected' => PriceQuote::whereNull('offer')->where('status', 'rejected')->count(),
            'expired' => PriceQuote::whereNull('offer')->where('status', 'expired')->count(),
        ];

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();

        $can = $this->crudCan($request, [
            'create' => 'finance.price_quotes.create',
            'edit' => 'finance.price_quotes.edit',
            'delete' => 'finance.price_quotes.delete',
        ]);

        return Inertia::render('Finance/PriceQuotes/Index', [
            'quotes' => $quotes,
            'stats' => $stats,
            'clients' => $clients,
            'filters' => $request->only(['search', 'status', 'client_id', 'sort', 'direction']),
            'can' => $can,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.price_quotes.create');
        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/PriceQuotes/Create', [
            'clients' => $clients,
            'defaultColumns' => PriceQuoteCalculationService::defaultColumns(),
            'boqPrefill' => $this->boqPrefill(),
            'defaultTaxRate' => (float) \App\Models\ModuleSetting::get('estimation.default_tax_rate', 0),
            'defaultTaxMode' => (string) \App\Models\ModuleSetting::get('estimation.tax_mode', 'document'),
            'canOffer3d' => (bool) auth()->user()?->canOffer3d(),
            'offerDocument' => $this->offerDocument(),
            ...$this->sectionProps(),
            'offerDefaults' => ! auth()->user()?->canOffer3d() ? [] : collect(['subtitle', 'city', 'project', 'duration', 'works_3d', 'works_interior', 'scope', 'payment', 'notes'])
                ->mapWithKeys(fn ($k) => [$k => (string) \App\Models\ModuleSetting::get('quote3d.default_'.$k, '')])
                ->put('closing', $this->defaultClosing())
                ->all(),
        ]);
    }

    /**
     * بنود مقايسة العميل (مع الإدارية والخصم والضريبة) لعرض سعر جديد، حتى يطابق إجماليه إجمالي المقايسة.
     *
     * @return array{rows: list<array{description: string, unit: string, qty: float, price: float}>, vat: float}|null
     */
    private function boqPrefill(): ?array
    {
        // amount = رسم عرض 3D المتفق عليه، ليس من المقايسة
        if (! request('client_id') || request('amount')) {
            return null;
        }
        $boq = Client::forFinanceContext()->find((int) request('client_id'))?->boq()->with('items')->first();
        if (! $boq || $boq->items->isEmpty()) {
            return null;
        }
        $row = fn (string $description, ?string $unit, float $qty, float $price) => compact('description', 'qty', 'price') + ['unit' => (string) $unit];
        $totals = $boq->totals();
        $vat = (float) $boq->vat_pct;
        $rows = $boq->items->map(fn ($i) => $row((string) $i->description, $i->unit, (float) $i->qty, (float) $i->unit_price))->values()->all();
        if ($totals['admin'] > 0) {
            $rows[] = $row('مصاريف إدارية '.(float) $boq->admin_pct.'%', '', 1, $totals['admin']);
        }
        if ($totals['discount'] > 0) {
            // المقايسة تخصم بعد الضريبة، والعرض يضيف الضريبة على كل البنود
            $rows[] = $row('خصم', '', 1, -round($totals['discount'] / (1 + $vat / 100), 2));
        }

        return ['rows' => $rows, 'vat' => $vat];
    }

    public function store(Request $request)
    {
        $this->authorize('finance.price_quotes.create');
        $validated = $this->validatedPayload($request);
        $calc = app(PriceQuoteCalculationService::class)->compute(
            $validated['columns'],
            $validated['items'],
            $validated['tax_enabled'],
            $validated['tax_mode'],
            $validated['document_tax_rate'],
        );

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);

        $quote = PriceQuote::create([
            'tenant_id' => $client->tenant_id ?? auth()->user()?->tenant_id,
            'client_id' => $validated['client_id'],
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_phone' => $client->phone,
            'client_address' => $client->address,
            'columns' => $validated['columns'],
            'items' => $calc['items'],
            'tax_enabled' => $validated['tax_enabled'],
            'tax_mode' => $validated['tax_mode'],
            'document_tax_rate' => $validated['document_tax_rate'],
            'subtotal' => $calc['subtotal'],
            'tax_amount' => $calc['tax_amount'],
            'total' => $calc['total'],
            'currency' => $validated['currency'],
            'status' => $validated['status'] ?? 'draft',
            'quote_date' => $validated['quote_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'offer' => auth()->user()?->canOffer3d() ? ($validated['offer'] ?? null) : null,
            'created_by' => auth()->id(),
            'import_source' => null,
            'import_legacy_id' => null,
        ]);

        return redirect()->route('finance.price-quotes.show', [$quote, ...$request->only('return')])
            ->with('success', 'تم إنشاء عرض السعر بنجاح');
    }

    public function show(Request $request, PriceQuote $priceQuote): InertiaResponse|RedirectResponse
    {
        if ($priceQuote->offer && ! $request->query('return')) {
            $request->session()->reflash();

            return redirect()->route('finance.price-quotes.show', [$priceQuote, 'return' => 'contracts']);
        }

        $this->authorize('finance.price_quotes.view');
        $this->ensureQuoteVisibleToCurrentTenant($priceQuote);
        $priceQuote->load(['client:id,name,email', 'creator:id,name', 'contract:id,contract_number,subject,price_quote_id']);

        $can = $this->crudCan($request, [
            'create' => 'finance.price_quotes.create',
            'edit' => 'finance.price_quotes.edit',
            'delete' => 'finance.price_quotes.delete',
        ]);
        $user = $request->user();
        $can['convert_to_contract'] = (bool) ($user && ($user->hasFullUiAccess() || $user->can('work.contracts.create')));

        return Inertia::render('Finance/PriceQuotes/Show', [
            'quote' => $this->serializeQuote($priceQuote),
            'can' => $can,
        ]);
    }

    /**
     * قبول عرض السعر (مسودة/مرسلة → مقبولة).
     */
    public function accept(PriceQuote $priceQuote): RedirectResponse
    {
        $this->authorize('finance.price_quotes.edit');
        $this->ensureQuoteVisibleToCurrentTenant($priceQuote);

        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()
                ->route('finance.price-quotes.show', [$priceQuote, ...request()->only('return')])
                ->with('error', 'لا يمكن قبول عرض سعر في هذه الحالة.');
        }

        $priceQuote->update(['status' => 'accepted']);

        return redirect()
            ->route('finance.price-quotes.show', [$priceQuote, ...request()->only('return')])
            ->with('success', 'تم قبول عرض السعر بنجاح');
    }

    /**
     * تحويل عرض سعر مقبول إلى عقد مرة واحدة فقط.
     */
    public function convertToContract(PriceQuote $priceQuote): RedirectResponse
    {
        $this->authorize('work.contracts.create');
        $this->ensureQuoteVisibleToCurrentTenant($priceQuote);

        if (auth()->user()?->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create contracts.');
        }

        if ($priceQuote->status !== 'accepted') {
            throw ValidationException::withMessages([
                'status' => 'يمكن تحويل عرض السعر المقبول فقط إلى عقد.',
            ]);
        }

        if (! $priceQuote->client_id) {
            throw ValidationException::withMessages([
                'client_id' => 'عرض السعر يجب أن يكون مرتبطاً بعميل قبل التحويل إلى عقد.',
            ]);
        }

        if ($priceQuote->contract()->exists()) {
            throw ValidationException::withMessages([
                'contract' => 'تم تحويل هذا العرض إلى عقد مسبقاً.',
            ]);
        }

        $client = Client::forFinanceContext()->find($priceQuote->client_id);
        if (! $client) {
            throw ValidationException::withMessages([
                'client_id' => 'العميل المرتبط بعرض السعر غير متاح.',
            ]);
        }

        $currency = strtoupper(substr((string) ($priceQuote->currency ?: 'EGP'), 0, 3)) ?: 'EGP';
        $subject = 'عقد من عرض سعر '.$priceQuote->quote_number;

        $contract = DB::transaction(function () use ($priceQuote, $client, $currency, $subject) {
            // Serialize concurrent converts: lock the quote, then re-check.
            PriceQuote::whereKey($priceQuote->id)->lockForUpdate()->first();
            if ($priceQuote->contract()->exists()) {
                throw ValidationException::withMessages([
                    'contract' => 'تم تحويل هذا العرض إلى عقد مسبقاً.',
                ]);
            }

            $contract = Contract::create([
                'tenant_id' => $client->tenant_id ?? auth()->user()?->tenant_id ?? $priceQuote->tenant_id,
                'contract_number' => 'CNT-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'subject' => $subject,
                'title' => $priceQuote->description ? Str::limit($priceQuote->description, 500, '') : null,
                'client_id' => $client->id,
                'price_quote_id' => $priceQuote->id,
                'party_type' => 'client',
                'party_id' => $client->id,
                // طريقة التسعير المسجلة للعميل؛ عرض تصميم 3D ليس عقد تنفيذ
                'execution_type' => $priceQuote->offer ? null : (app(\App\Services\ClientWorkflowService::class)->meetingMeta($client)['cost_type'] ?? null),
                'type' => 'service',
                'value' => $priceQuote->total,
                'currency' => $currency,
                'status' => 'draft',
                'description' => $priceQuote->description,
                'created_by' => auth()->id(),
            ]);

            ClientActivity::log(
                $contract->client_id,
                auth()->id(),
                'contract_created',
                'تم إنشاء عقد من عرض سعر '.$priceQuote->quote_number.': '.$contract->contract_number,
                'Contract',
                $contract->id,
                $priceQuote->quote_number,
                $contract->contract_number
            );

            return $contract;
        });

        NotificationService::notifyUsersWithPermission(
            'work.contracts.view',
            'activity',
            'تم إنشاء عقد من عرض سعر',
            $contract->subject.' - '.$contract->contract_number,
            route('work.contracts.show', $contract),
            'عرض العقد'
        );

        return redirect()
            ->route('work.contracts.show', $contract)
            ->with('success', 'تم تحويل عرض السعر إلى عقد بنجاح');
    }

    public function edit(PriceQuote $priceQuote): InertiaResponse|RedirectResponse
    {
        $this->authorize('finance.price_quotes.edit');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.show', [$priceQuote, ...request()->only('return')])
                ->with('error', 'لا يمكن تعديل عرض سعر في هذه الحالة.');
        }

        // عرض الـ3D يُعدَّل داخل المستند نفسه، وهذا يحتاج return (مثل show)
        if ($priceQuote->offer && ! request()->query('return')) {
            request()->session()->reflash();

            return redirect()->route('finance.price-quotes.edit', [$priceQuote, 'return' => 'contracts']);
        }

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/PriceQuotes/Edit', [
            'quote' => $this->serializeQuote($priceQuote),
            'clients' => $clients,
            'defaultColumns' => PriceQuoteCalculationService::defaultColumns(),
            'canOffer3d' => (bool) auth()->user()?->canOffer3d(),
            'offerDocument' => $this->offerDocument($priceQuote->quote_number),
            ...$this->sectionProps(),
        ]);
    }

    public function update(Request $request, PriceQuote $priceQuote)
    {
        $this->authorize('finance.price_quotes.edit');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.show', [$priceQuote, ...request()->only('return')])
                ->with('error', 'لا يمكن تعديل عرض سعر في هذه الحالة.');
        }

        $validated = $this->validatedPayload($request);
        $calc = app(PriceQuoteCalculationService::class)->compute(
            $validated['columns'],
            $validated['items'],
            $validated['tax_enabled'],
            $validated['tax_mode'],
            $validated['document_tax_rate'],
        );

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);

        // صفحة التعديل ترسل offer بحقول فارغة: العرض العادي لا يصير عقد 3D إلا بمحتوى
        $offer = $priceQuote->offer;
        if (auth()->user()?->canOffer3d() && ($offer || array_filter(\Illuminate\Support\Arr::flatten($validated['offer'] ?? [])))) {
            $offer = $validated['offer'] ?? $offer;
        }

        $priceQuote->update([
            'client_id' => $validated['client_id'],
            'client_name' => $client->name,
            'client_email' => $client->email,
            'client_phone' => $client->phone,
            'client_address' => $client->address,
            'columns' => $validated['columns'],
            'items' => $calc['items'],
            'tax_enabled' => $validated['tax_enabled'],
            'tax_mode' => $validated['tax_mode'],
            'document_tax_rate' => $validated['document_tax_rate'],
            'subtotal' => $calc['subtotal'],
            'tax_amount' => $calc['tax_amount'],
            'total' => $calc['total'],
            'currency' => $validated['currency'],
            'status' => $validated['status'] ?? 'draft',
            'quote_date' => $validated['quote_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'offer' => $offer,
        ]);

        return redirect()->route('finance.price-quotes.show', [$priceQuote, ...$request->only('return')])
            ->with('success', 'تم تحديث عرض السعر بنجاح');
    }

    /** مستند عرض 3D فارغاً بوضع التعديل: نفس قالب الطباعة، وVue يملأ القيم. */
    private function offerDocument(?string $number = null): ?string
    {
        if (! auth()->user()?->canOffer3d()) {
            return null;
        }
        $blank = (new PriceQuote)->forceFill(['status' => 'draft', 'quote_number' => $number ?? 'يُحدد عند الحفظ']);

        return view('exports.price-quote-print', [
            ...$this->buildPriceQuoteExportPayload($blank),
            'offer' => true,
            'edit' => true,
            'office_name' => (string) branding()->displayName(),
            'logo_data_uri' => $this->exportLogoDataUri(),
        ])->render();
    }

    /**
     * تصدير PDF أو صفحة طباعة HTML (format=print).
     */
    public function export(Request $request, PriceQuote $priceQuote)
    {
        $this->authorize('finance.price_quotes.view');

        $payload = $this->buildPriceQuoteExportPayload($priceQuote);
        $format = strtolower((string) $request->query('format', 'pdf'));

        $payload['office_name'] = (string) branding()->displayName();
        $payload['generatedAt'] = now()->format('Y-m-d H:i');
        $payload['logo_data_uri'] = $this->exportLogoDataUri();

        if ($format === 'print') {
            $payload['autoprint'] = $request->boolean('autoprint');

            return response()->view('exports.price-quote-print', $payload);
        }

        // PDF بجودة الطباعة: نفس قالب الطباعة عبر Chromium (وDomPDF كخطة بديلة)
        return PdfExportHelper::downloadPrintQualityPdf(
            'exports.price-quote-print',
            $payload,
            'exports.price-quote-pdf',
            $this->priceQuotePdfFilename($priceQuote),
        );
    }

    /** بايتات PDF للعرض (نفس قالب التصدير) لإرفاقها بالبريد. */
    public function pdfBytes(PriceQuote $priceQuote): string
    {
        $data = $this->buildPriceQuoteExportPayload($priceQuote) + [
            'office_name' => (string) branding()->displayName(),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'logo_data_uri' => $this->exportLogoDataUri(),
            'autoprint' => false,
            'doc_context_label' => 'وثيقة PDF',
        ];

        return PdfExportHelper::printQualityBytes(
            'exports.price-quote-print',
            $data,
            static fn (): string => PdfExportHelper::generatePdf('exports.price-quote-pdf', $data)->output(),
        );
    }

    public function destroy(PriceQuote $priceQuote)
    {
        $this->authorize('finance.price_quotes.delete');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return $this->backToList()
                ->with('error', 'لا يمكن حذف عرض سعر في هذه الحالة.');
        }

        $priceQuote->delete();

        return $this->backToList()
            ->with('success', 'تم حذف عرض السعر بنجاح');
    }

    /** من فتح العرض من «العقود» يرجع إليها لا إلى قائمة عروض السعر. */
    private function backToList(): RedirectResponse
    {
        return request('return') === 'contracts'
            ? redirect()->route('work.contracts.index', ['kind' => '3d'])
            : redirect()->route('finance.price-quotes.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request): array
    {
        $validated = $request->validateForm([
            'client_id' => ['required', Client::existsInFinanceContextRule()],
            'currency' => 'required|string|max:10',
            'columns' => 'nullable|array|max:24',
            'columns.*.key' => 'required|string|max:64|regex:/^[a-z][a-z0-9_]*$/',
            'columns.*.label' => 'required|string|max:120',
            'columns.*.kind' => 'required|string|in:text,number,currency,percent',
            'columns.*.role' => 'nullable|string|in:none,qty,unit_price,line_total,line_tax',
            'items' => 'required|array|min:1',
            'items.*' => 'array',
            'tax_enabled' => 'sometimes|boolean',
            'tax_mode' => 'required|string|in:none,document,per_line',
            'document_tax_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:draft,sent',
            'quote_date' => 'required|date',
            'expiry_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'offer' => 'nullable|array',
            'offer.subtitle' => 'nullable|string|max:200',
            'offer.city' => 'nullable|string|max:200',
            'offer.project' => 'nullable|string|max:200',
            'offer.owner' => 'nullable|string|max:200',
            'offer.area' => 'nullable|string|max:200',
            'offer.duration' => 'nullable|string|max:200',
            'offer.works_3d' => 'nullable|string|max:3000',
            'offer.works_interior' => 'nullable|string|max:3000',
            'offer.scope' => 'nullable|string|max:3000',
            'offer.payment' => 'nullable|string|max:3000',
            'offer.closing' => 'nullable|string|max:1000',
            'offer.sections' => 'nullable|array',
            'offer.sections.*' => 'nullable|string|max:3000',
        ]);

        $columns = $validated['columns'] ?? null;
        if (is_array($columns) && $columns === []) {
            $columns = null;
        }

        $taxEnabled = (bool) ($validated['tax_enabled'] ?? true);
        $taxMode = $validated['tax_mode'];
        if (! $taxEnabled) {
            $taxMode = 'none';
        }

        if ($taxMode === 'per_line' && $columns !== null) {
            $hasLineTax = collect($columns)->contains(fn ($c) => ($c['role'] ?? 'none') === 'line_tax');
            if (! $hasLineTax) {
                throw ValidationException::withMessages([
                    'tax_mode' => 'عند اختيار «ضريبة لكل بند» يجب إضافة عمود ضريبة (%) من زر الأعمدة.',
                ]);
            }
        }

        $items = array_values($validated['items']);
        $columnList = collect($columns ?? []);
        $descriptionKey = ($columnList->firstWhere('key', 'description') ?? $columnList->firstWhere('kind', 'text'))['key'] ?? 'description';
        foreach ($items as $item) {
            if (! is_scalar($item[$descriptionKey] ?? null) || trim((string) $item[$descriptionKey]) === '') {
                throw ValidationException::withMessages(['items' => 'أدخل وصف البند لكل سطر في الجدول.']);
            }
        }
        $documentTaxRate = (float) ($validated['document_tax_rate'] ?? \App\Models\ModuleSetting::get('estimation.default_tax_rate', 0));
        if (app(PriceQuoteCalculationService::class)->compute($columns, $items, $taxEnabled, $taxMode, $documentTaxRate)['total'] <= 0) {
            throw ValidationException::withMessages(['items' => 'إجمالي عرض السعر يجب أن يكون أكبر من صفر.']);
        }

        return [
            'client_id' => (int) $validated['client_id'],
            'currency' => $validated['currency'],
            'columns' => $columns,
            'items' => $items,
            'tax_enabled' => $taxEnabled,
            'tax_mode' => $taxMode,
            'document_tax_rate' => $documentTaxRate,
            'status' => $validated['status'] ?? 'draft',
            'quote_date' => $validated['quote_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'offer' => $validated['offer'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeQuote(PriceQuote $q): array
    {
        $linked = $q->relationLoaded('contract') ? $q->contract : $q->contract()->first();

        return [
            'id' => $q->id,
            'quote_number' => $q->quote_number,
            'client_id' => $q->client_id,
            'client_name' => $q->client_name,
            'client_email' => $q->client_email,
            'client_phone' => $q->client_phone,
            'client_address' => $q->client_address,
            'columns' => $q->columns,
            'items' => $q->items ?? [],
            'tax_enabled' => (bool) $q->tax_enabled,
            'tax_mode' => $q->tax_mode,
            'document_tax_rate' => (float) $q->document_tax_rate,
            'subtotal' => (float) $q->subtotal,
            'tax_amount' => (float) $q->tax_amount,
            'total' => (float) $q->total,
            'currency' => $q->currency,
            'status' => $q->status,
            'status_label' => $this->statusLabel($q->status),
            'quote_date' => $q->quote_date?->format('Y-m-d'),
            'expiry_date' => $q->expiry_date?->format('Y-m-d'),
            'description' => $q->description,
            'notes' => $q->notes,
            'offer' => $q->offer,
            'created_at' => $q->created_at?->format('Y-m-d H:i'),
            'creator' => $q->creator ? ['name' => $q->creator->name] : null,
            'import_source' => $q->import_source,
            'import_legacy_id' => $q->import_legacy_id,
            'contract' => $linked ? [
                'id' => $linked->id,
                'contract_number' => $linked->contract_number,
                'subject' => $linked->subject,
            ] : null,
        ];
    }

    private function ensureQuoteVisibleToCurrentTenant(PriceQuote $priceQuote): void
    {
        $userTenant = auth()->user()?->tenant_id;
        if ($userTenant && $priceQuote->tenant_id && (int) $priceQuote->tenant_id !== (int) $userTenant) {
            abort(404);
        }
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'مسودة',
            'sent' => 'مرسلة',
            'accepted' => 'مقبولة',
            'rejected' => 'مرفوضة',
            'expired' => 'منتهية',
            default => $status,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPriceQuoteExportPayload(PriceQuote $q): array
    {
        // بدون صلاحية تصميم 3D يُعرض القالب العادي (دون مستخدم مسجّل كالبريد الآلي يبقى السلوك كما هو)
        if (auth()->check() && ! auth()->user()->canOffer3d()) {
            $q = $q->replicate()->forceFill(['offer' => null]);
        }
        $columns = $q->columns;
        if ($columns === null || $columns === []) {
            $columns = $this->legacyExportColumns($q);
        } else {
            $columns = collect($columns)->map(function ($c) {
                if (! is_array($c) || empty($c['key'])) {
                    return null;
                }

                return [
                    'key' => (string) $c['key'],
                    'label' => (string) ($c['label'] ?? $c['key']),
                    'kind' => (string) ($c['kind'] ?? 'text'),
                    'role' => (string) ($c['role'] ?? 'none'),
                ];
            })->filter()->values()->all();
        }

        return [
            'quote_number' => $q->quote_number,
            'client_name' => $q->client_name,
            'client_email' => $q->client_email,
            'client_phone' => $q->client_phone,
            'client_address' => $q->client_address,
            'description' => $q->description,
            'notes' => $q->notes,
            'offer' => $q->offer ?? [],
            'offer_view' => $this->offerView($q),
            'qt' => $this->quoteTexts(),
            'quote_date' => $q->quote_date?->format('Y-m-d'),
            'expiry_date' => $q->expiry_date?->format('Y-m-d'),
            'status' => $q->status,
            'status_label' => $this->statusLabel($q->status),
            'currency' => $q->currency ?? 'EGP',
            'tax_enabled' => (bool) $q->tax_enabled,
            'tax_mode' => $q->tax_mode,
            'document_tax_rate' => (float) $q->document_tax_rate,
            'subtotal' => (float) $q->subtotal,
            'tax_amount' => (float) $q->tax_amount,
            'total' => (float) $q->total,
            'export_date' => now()->format('Y-m-d'),
            'export_columns' => $columns,
            'items' => $q->items ?? [],
        ];
    }

    /** @return list<array{key:string,title:string,default_lines:string}> */
    private function sectionDefs(): array
    {
        return array_values(array_filter((array) \App\Models\ModuleSetting::get('quote3d.custom_sections', []), fn ($d) => is_array($d) && isset($d['key'], $d['title'])));
    }

    private function sectionProps(): array
    {
        $u = auth()->user();

        return ! $u?->canOffer3d() ? ['offerSections' => [], 'sectionPerms' => ['add' => false, 'edit' => false, 'delete' => false]] : [
            'offerSections' => $this->sectionDefs(),
            'sectionPerms' => collect(['add', 'edit', 'delete'])->mapWithKeys(fn ($a) => [$a => $u->canManageColumns('offer3d', $a)])->all(),
        ];
    }

    /** يحفظ تعريف أقسام عرض 3D؛ كل إجراء (إضافة/تعديل/حذف) بصلاحيته. */
    public function sections(Request $request)
    {
        abort_unless($request->user()?->canOffer3d(), 403);
        $v = $request->validate([
            'sections' => 'present|array|max:20',
            'sections.*.key' => ['required', 'regex:/^s_[a-z0-9]{1,30}$/'],
            'sections.*.title' => 'required|string|max:120',
            'sections.*.default_lines' => 'nullable|string|max:3000',
        ]);
        $new = collect($v['sections'])->unique('key')->map(fn ($s) => ['key' => $s['key'], 'title' => trim($s['title']), 'default_lines' => (string) ($s['default_lines'] ?? '')])->values()->all();
        foreach (\App\Support\Boq\BoqColumns::actions($this->sectionDefs(), $new, ['title', 'default_lines']) as $a) {
            abort_unless($request->user()->canManageColumns('offer3d', $a), 403);
        }
        \App\Models\ModuleSetting::set('quote3d.custom_sections', $new);
        \App\Models\ModuleSetting::forgetCache();

        return response()->json(['sections' => $new]);
    }

    /** ختام العرض الافتراضي: عبارة الختام ثم اسم المكتب. */
    private function defaultClosing(): string
    {
        return trim(\App\Models\ModuleSetting::get('quote3d.thanks', '')."\n".branding()->displayName());
    }

    /** النصوص الثابتة لعرض السعر 3D (من إعدادات النظام، مفاتيح quote3d.*). */
    private function quoteTexts(): array
    {
        $t = [];
        foreach (['title', 'project_label', 'owner_label', 'area_label', 'description_title', 'works_3d_title', 'works_interior_title', 'scope_title', 'financial_title', 'cost_label', 'duration_prefix', 'duration_suffix', 'payment_title', 'notes_title', 'thanks', 'sign_left', 'sign_right', 'greeting', 'intro', 'components_title', 'drawing_line'] as $k) {
            $t[$k] = (string) \App\Models\ModuleSetting::get('quote3d.'.$k, '');
        }

        return $t;
    }

    /** بيانات جاهزة للعرض في قالب العرض الفني (قوائم مقسّمة بالأسطر، تاريخ عربي، إجمالي منسّق). */
    private function offerView(PriceQuote $q): array
    {
        $o = $q->offer ?? [];
        $lines = fn (?string $t): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $t) ?: []), fn ($l) => $l !== ''));
        $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
        $d = $q->quote_date;
        $total = (float) $q->total;
        $cur = $q->currency ?? 'EGP';

        return [
            'subtitle' => trim((string) ($o['subtitle'] ?? '')),
            'city' => trim((string) ($o['city'] ?? '')),
            'date' => $d ? $d->day.' '.$months[$d->month - 1].' '.$d->year : '',
            'project' => trim((string) ($o['project'] ?? '')),
            'owner' => trim((string) ($o['owner'] ?? '')) ?: (string) $q->client_name,
            'area' => trim((string) ($o['area'] ?? '')),
            'duration' => trim((string) ($o['duration'] ?? '')),
            'works_3d' => $lines($o['works_3d'] ?? null),
            'works_interior' => $lines($o['works_interior'] ?? null),
            'sections' => collect($this->sectionDefs())->map(fn ($d) => ['title' => $d['title'], 'lines' => $lines($o['sections'][$d['key']] ?? null)])->filter(fn ($s) => $s['lines'])->values()->all(),
            'scope' => $lines($o['scope'] ?? null),
            'payment' => $lines($o['payment'] ?? null),
            'closing' => $lines($o['closing'] ?? null) ?: $lines($this->defaultClosing()),
            'notes' => $lines($q->notes),
            'total' => number_format($total, floor($total) == $total ? 0 : 2).' '.($cur === 'EGP' ? 'ج.م' : $cur),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function legacyExportColumns(PriceQuote $q): array
    {
        $cols = [
            ['key' => 'description', 'label' => 'الوصف', 'kind' => 'text', 'role' => 'none'],
            ['key' => 'quantity', 'label' => 'الكمية', 'kind' => 'number', 'role' => 'qty'],
            ['key' => 'rate', 'label' => 'سعر الوحدة', 'kind' => 'currency', 'role' => 'unit_price'],
        ];
        if ($q->tax_enabled && $q->tax_mode === 'per_line') {
            $cols[] = ['key' => 'line_tax_rate', 'label' => 'ضريبة البند %', 'kind' => 'percent', 'role' => 'line_tax'];
        }
        $cols[] = ['key' => 'amount', 'label' => 'المبلغ', 'kind' => 'currency', 'role' => 'line_total'];

        return $cols;
    }

    private function priceQuotePdfFilename(PriceQuote $q): string
    {
        $date = now()->format('Y-m-d');
        $name = (string) ($q->client_name ?? '');
        $name = preg_replace('/[^\p{L}\p{N}\s\-_.]+/u', '', $name);
        $name = trim(preg_replace('/\s+/u', '_', $name));
        if ($name === '') {
            $name = 'client_'.$q->client_id;
        }

        return 'عرض_سعر_'.$name.'_'.$date.'.pdf';
    }

    private function exportLogoDataUri(): ?string
    {
        return PdfExportHelper::logoDataUri();
    }
}
