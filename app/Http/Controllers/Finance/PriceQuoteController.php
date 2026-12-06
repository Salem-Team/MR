<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Finance\PriceQuote;
use App\Services\Finance\PriceQuoteCalculationService;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PriceQuoteController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.price_quotes.view');
        $query = PriceQuote::query()
            ->orderBy($request->get('sort', 'created_at'), $request->get('direction', 'desc'));

        $query->search($request->search);
        $query->ofStatus($request->status);
        $query->forClient($request->client_id);

        $quotes = $query->paginate($this->perPage($request, 15))->withQueryString();

        $stats = [
            'total' => PriceQuote::count(),
            'draft' => PriceQuote::where('status', 'draft')->count(),
            'sent' => PriceQuote::where('status', 'sent')->count(),
            'accepted' => PriceQuote::where('status', 'accepted')->count(),
            'rejected' => PriceQuote::where('status', 'rejected')->count(),
            'expired' => PriceQuote::where('status', 'expired')->count(),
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
            'defaultTaxRate' => (float) \App\Models\ModuleSetting::get('estimation.default_tax_rate', 0),
            'defaultTaxMode' => (string) \App\Models\ModuleSetting::get('estimation.tax_mode', 'document'),
        ]);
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
            'created_by' => auth()->id(),
            'import_source' => null,
            'import_legacy_id' => null,
        ]);

        return redirect()->route('finance.price-quotes.show', $quote)
            ->with('success', 'تم إنشاء عرض السعر بنجاح');
    }

    public function show(Request $request, PriceQuote $priceQuote): InertiaResponse
    {
        $this->authorize('finance.price_quotes.view');
        $priceQuote->load(['client:id,name,email', 'creator:id,name']);

        $can = $this->crudCan($request, [
            'create' => 'finance.price_quotes.create',
            'edit' => 'finance.price_quotes.edit',
            'delete' => 'finance.price_quotes.delete',
        ]);

        return Inertia::render('Finance/PriceQuotes/Show', [
            'quote' => $this->serializeQuote($priceQuote),
            'can' => $can,
        ]);
    }

    public function edit(PriceQuote $priceQuote): InertiaResponse
    {
        $this->authorize('finance.price_quotes.edit');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.show', $priceQuote)
                ->with('error', 'لا يمكن تعديل عرض سعر في هذه الحالة.');
        }

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'phone', 'address', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/PriceQuotes/Edit', [
            'quote' => $this->serializeQuote($priceQuote),
            'clients' => $clients,
            'defaultColumns' => PriceQuoteCalculationService::defaultColumns(),
        ]);
    }

    public function update(Request $request, PriceQuote $priceQuote)
    {
        $this->authorize('finance.price_quotes.edit');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.show', $priceQuote)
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
        ]);

        return redirect()->route('finance.price-quotes.show', $priceQuote)
            ->with('success', 'تم تحديث عرض السعر بنجاح');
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

    public function destroy(PriceQuote $priceQuote)
    {
        $this->authorize('finance.price_quotes.delete');
        if (! in_array($priceQuote->status, ['draft', 'sent'], true)) {
            return redirect()->route('finance.price-quotes.index')
                ->with('error', 'لا يمكن حذف عرض سعر في هذه الحالة.');
        }

        $priceQuote->delete();

        return redirect()->route('finance.price-quotes.index')
            ->with('success', 'تم حذف عرض السعر بنجاح');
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

        return [
            'client_id' => (int) $validated['client_id'],
            'currency' => $validated['currency'],
            'columns' => $columns,
            'items' => array_values($validated['items']),
            'tax_enabled' => $taxEnabled,
            'tax_mode' => $taxMode,
            'document_tax_rate' => (float) ($validated['document_tax_rate'] ?? \App\Models\ModuleSetting::get('estimation.default_tax_rate', 0)),
            'status' => $validated['status'] ?? 'draft',
            'quote_date' => $validated['quote_date'],
            'expiry_date' => $validated['expiry_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeQuote(PriceQuote $q): array
    {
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
            'created_at' => $q->created_at?->format('Y-m-d H:i'),
            'creator' => $q->creator ? ['name' => $q->creator->name] : null,
            'import_source' => $q->import_source,
            'import_legacy_id' => $q->import_legacy_id,
        ];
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
