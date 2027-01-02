<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Finance\Invoice;
use App\Models\Finance\InvoiceAttachment;
use App\Services\NotificationService;
use App\Support\Exports\StructuredListExportResponder;
use App\Support\Pdf\PdfExportHelper;
use App\Support\TaxInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InvoiceController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array{0:string,1:string}
     */
    private function safeSort(Request $request): array
    {
        $allowed = [
            'id' => 'id',
            'invoice_number' => 'invoice_number',
            'client_name' => 'client_name',
            'status' => 'status',
            'invoice_date' => 'invoice_date',
            'due_date' => 'due_date',
            'total' => 'total',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
        $requestedSort = (string) $request->get('sort', 'created_at');
        $requestedDirection = strtolower((string) $request->get('direction', 'desc'));
        $sortField = $allowed[$requestedSort] ?? 'created_at';
        $sortDirection = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'desc';

        return [$sortField, $sortDirection];
    }

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.invoices.view');
        $user = auth()->user();
        $query = Invoice::query()->with(['client:id,name,email', 'creator:id,name']);

        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId) {
                $query->whereRaw('1 = 0');
            } else {
                $query->forClient($clientId);
            }
        } else {
            if ($request->filled('client_id')) {
                $query->forClient($request->integer('client_id'));
            }
        }

        if ($request->filled('search')) {
            $query->search($request->get('search'));
        }

        if ($request->filled('status')) {
            $query->ofStatus($request->get('status'));
        }

        [$sortField, $sortDirection] = $this->safeSort($request);
        $query->orderBy($sortField, $sortDirection)->orderByDesc('id');

        $invoices = $query->paginate($this->perPage($request, 15))->withQueryString();

        $statsCacheKey = 'invoices_index_stats_'.$user->id;
        $stats = Cache::remember($statsCacheKey, 120, function () use ($user) {
            $statsQuery = Invoice::query();
            if ($user->role === 'client') {
                $clientId = $user->resolveLinkedClientId();
                if ($clientId) {
                    $statsQuery->forClient($clientId);
                } else {
                    $statsQuery->whereRaw('1 = 0');
                }
            }

            return [
                'total' => $statsQuery->count(),
                'draft' => (clone $statsQuery)->draft()->count(),
                'sent' => (clone $statsQuery)->sent()->count(),
                'paid' => (clone $statsQuery)->paid()->count(),
                'overdue' => (clone $statsQuery)->overdue()->count(),
                'cancelled' => (clone $statsQuery)->ofStatus('cancelled')->count(),
                'partially_paid' => (clone $statsQuery)->ofStatus('partially_paid')->count(),
            ];
        });

        $invoices->getCollection()->transform(function ($invoice) {
            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'is_tax_invoice' => (bool) $invoice->is_tax_invoice,
                'client_id' => $invoice->client_id,
                'client_name' => $invoice->client_name,
                'client_email' => $invoice->client_email,
                'amount' => (float) $invoice->total,
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->rate(),
                'status' => $invoice->status,
                'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'created_at' => $invoice->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $invoice->created_at?->format('d/m/Y') ?? null,
            ];
        });

        $clients = $user->role === 'client' ? [] : Client::select('id', 'name', 'email', 'company', 'sort_order')->registryOrdered()->get();

        $can = $this->crudCan($request, [
            'create' => 'finance.invoices.create',
            'edit' => 'finance.invoices.edit',
            'delete' => 'finance.invoices.delete',
        ]);
        $can['export'] = $request->user()->can('finance.invoices.export');

        return Inertia::render('Finance/Invoices/Index', [
            'invoices' => $invoices,
            'stats' => $stats,
            'clients' => $clients,
            'filters' => $request->only(['search', 'status', 'client_id']),
            'can' => $can,
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create invoices.');
        }
        $this->authorize('finance.invoices.create');
        $clients = Client::select('id', 'name', 'email', 'phone', 'address', 'tax_number', 'sort_order')->registryOrdered()->get();
        $contracts = \App\Models\Contract::select('id', 'contract_number', 'subject', 'client_id', 'status')
            ->orderBy('contract_number')
            ->get();
        $projects = \App\Models\Project::select('id', 'code', 'name', 'client_id', 'status')
            ->orderBy('code')
            ->get();
        $preselectedClientId = $request->integer('client_id', 0) ?: null;

        return Inertia::render('Finance/Invoices/Create', [
            'clients' => $clients,
            'contracts' => $contracts,
            'projects' => $projects,
            'preselected_client_id' => $preselectedClientId,
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'tax_invoice' => $request->boolean('tax') ? TaxInvoice::formDefaults() : null,
        ]);
    }

    public function store(StoreInvoiceRequest $request): RedirectResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot create invoices.');
        }
        $this->authorize('finance.invoices.create');
        $validated = $request->validated();
        $validated['created_by'] = auth()->id();

        // الفاتورة الضريبية تحمل الاسم والعنوان الرسميين كما كُتبا، لا بيانات ملف العميل
        if (! empty($validated['client_id']) && ! $request->boolean('is_tax_invoice')) {
            $client = Client::find($validated['client_id']);
            if ($client) {
                $validated['client_name'] = $client->name;
                $validated['client_email'] = $client->email ?? $validated['client_email'] ?? null;
                $validated['client_phone'] = $client->phone ?? $validated['client_phone'] ?? null;
                $validated['client_address'] = $client->address ?? $validated['client_address'] ?? null;
            }
        }

        $invoiceDate = isset($validated['invoice_date']) ? \Carbon\Carbon::parse($validated['invoice_date']) : now();
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::forPosting($invoiceDate);
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        // Phase 13: transaction so generateInvoiceNumber() lockForUpdate prevents duplicate numbers
        $invoice = \Illuminate\Support\Facades\DB::transaction(function () use ($validated) {
            $inv = new Invoice($validated);
            $inv->calculateTotals();
            $inv->save();

            return $inv;
        });

        Cache::forget('invoices_index_stats_'.auth()->id());

        if ($invoice->client_id) {
            ClientActivity::log(
                $invoice->client_id,
                auth()->id(),
                'invoice_created',
                'تم إنشاء فاتورة: '.$invoice->invoice_number,
                'Invoice',
                $invoice->id,
                null,
                $invoice->invoice_number
            );
        }

        NotificationService::notifyUsersWithPermission(
            'finance.invoices.view',
            'activity',
            'تم إنشاء فاتورة جديدة',
            'فاتورة رقم '.$invoice->invoice_number.' – المبلغ: '.number_format((float) ($invoice->total ?? 0), 2),
            route('finance.invoices.show', $invoice->id),
            'عرض الفاتورة',
            null,
            null
        );

        // Note: We only deal with service invoices (contracts/services), not purchase invoices
        // ملاحظة: نتعامل فقط مع فواتير الخدمات (العقود/الخدمات)، وليس فواتير المشتريات

        return redirect()
            ->route('finance.invoices.show', $invoice)
            ->with('success', 'تم إنشاء الفاتورة بنجاح');
    }

    public function show(Request $request, Invoice $invoice): InertiaResponse
    {
        $user = auth()->user();

        // If client, ensure they own this invoice
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId || $invoice->client_id !== $clientId) {
                abort(403, 'Unauthorized: You can only view your own invoices');
            }
        }

        $invoice->load([
            'client:id,name,email,phone,address',
            'creator:id,name',
            'contract:id,contract_number,subject,client_id',
            'project:id,code,name,client_id',
            'attachments',
        ]);

        $attachments = $invoice->attachments->map(fn ($a) => [
            'id' => $a->id,
            'original_filename' => $a->original_filename,
            'file_size' => $a->file_size,
            'mime_type' => $a->mime_type,
            'view_url' => route('finance.invoices.attachments.view', [$invoice, $a]),
            'download_url' => route('finance.invoices.attachments.download', [$invoice, $a]),
        ]);

        $settlement = $invoice->settlement();

        // متأخرة فعلياً: تجاوزت الاستحقاق ولم تُدفع/تُلغَ بعد
        $isOverdue = $invoice->due_date
            && $settlement['amount_due'] > 0
            && $invoice->due_date->lt(today())
            && ! in_array($invoice->status, ['paid', 'cancelled'], true);

        $can = $user->role === 'client'
            ? ['edit' => false, 'delete' => false, 'export' => true]
            : [
                'edit' => $user->can('finance.invoices.edit'),
                'delete' => $user->can('finance.invoices.delete'),
                'export' => $user->can('finance.invoices.view'),
            ];

        return Inertia::render('Finance/Invoices/Show', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'client_id' => $invoice->client_id,
                'client_name' => $invoice->client_name,
                'client_email' => $invoice->client_email,
                'client_phone' => $invoice->client_phone,
                'client_address' => $invoice->client_address,
                'is_tax_invoice' => (bool) $invoice->is_tax_invoice,
                'client_tax_number' => $invoice->client_tax_number,
                'client_commercial_register' => $invoice->client_commercial_register,
                'retention_percent' => (float) $invoice->retention_percent,
                'contract_id' => $invoice->contract_id,
                'contract_number' => $invoice->contract?->contract_number,
                'contract_subject' => $invoice->contract?->subject,
                'project_id' => $invoice->project_id,
                'cost_center_id' => $invoice->cost_center_id,
                'project_code' => $invoice->project?->code,
                'project_name' => $invoice->project?->name,
                'items' => $invoice->items ?? [],
                'subtotal' => (float) $invoice->subtotal,
                'tax_rate' => (float) $invoice->tax_rate,
                'tax_amount' => (float) $invoice->tax_amount,
                'retention_amount' => (float) $invoice->retention_amount,
                'total' => (float) $invoice->total,
                ...$settlement,
                'payments' => $invoice->payments()->completed()->orderBy('payment_date')->get()->map(fn ($p) => [
                    'id' => $p->id, 'number' => $p->payment_number, 'amount' => (float) $p->amount, 'date' => $p->payment_date?->format('Y-m-d'), 'payment_method' => $p->payment_method,
                ]),
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->rate(),
                'status' => $invoice->status,
                'status_label' => $invoice->status_label,
                'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'paid_date' => $invoice->paid_date?->format('Y-m-d'),
                'description' => $invoice->description,
                'notes' => $invoice->notes,
                'created_at' => $invoice->created_at?->format('Y-m-d') ?? null,
                'created_at_formatted' => $invoice->created_at?->format('d/m/Y') ?? null,
                'creator_name' => $invoice->creator?->name,
                'is_overdue' => $isOverdue,
                'overdue_days' => $isOverdue ? (int) round($invoice->due_date->startOfDay()->diffInDays(now()->startOfDay())) : 0,
                'attachments' => $attachments,
            ],
            'can' => $can,
        ]);
    }

    public function uploadAttachment(Request $request, Invoice $invoice): RedirectResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot upload invoice attachments');
        }
        $this->authorize('finance.invoices.edit');
        $request->validateForm([
            'file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,gif,webp',
        ]);

        $file = $request->file('file');
        $filename = time().'_'.\Illuminate\Support\Str::random(10).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs("invoice-attachments/{$invoice->id}", $filename, 'public');

        InvoiceAttachment::create([
            'invoice_id' => $invoice->id,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()
            ->back()
            ->with('success', 'تم رفع صورة الفاتورة بنجاح');
    }

    public function deleteAttachment(Invoice $invoice, InvoiceAttachment $attachment): RedirectResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized');
        }
        $this->authorize('finance.invoices.edit');
        if ($attachment->invoice_id !== $invoice->id) {
            abort(404);
        }

        // حذف الملف الفعلي من التخزين حتى لا تتراكم ملفات يتيمة
        if ($attachment->file_path && Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }
        $attachment->delete();

        return redirect()
            ->back()
            ->with('success', 'تم حذف المرفق بنجاح');
    }

    /**
     * عميل بوابة: لا يصل إلا لمرفقات فواتيره هو.
     */
    private function assertClientOwnsInvoice(Invoice $invoice): void
    {
        $user = auth()->user();
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if (! $clientId || $invoice->client_id !== $clientId) {
                abort(403, 'Unauthorized: You can only access your own invoices');
            }
        }
    }

    public function downloadAttachment(Invoice $invoice, InvoiceAttachment $attachment)
    {
        $this->assertClientOwnsInvoice($invoice);
        if ($attachment->invoice_id !== $invoice->id) {
            abort(404);
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->original_filename);
    }

    public function viewAttachment(Invoice $invoice, InvoiceAttachment $attachment)
    {
        $this->assertClientOwnsInvoice($invoice);
        if ($attachment->invoice_id !== $invoice->id) {
            abort(404);
        }

        return Storage::disk('public')->response(
            $attachment->file_path,
            $attachment->original_filename,
            ['Content-Disposition' => 'inline']
        );
    }

    public function edit(Invoice $invoice): InertiaResponse
    {
        // Prevent clients from editing invoices
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit invoices');
        }
        $this->authorize('finance.invoices.edit');

        $clients = Client::select('id', 'name', 'email', 'company', 'phone', 'address', 'tax_number', 'sort_order')->registryOrdered()->get();
        $contracts = \App\Models\Contract::select('id', 'contract_number', 'subject', 'client_id', 'status')
            ->orderBy('contract_number')
            ->get();
        $projects = \App\Models\Project::select('id', 'code', 'name', 'client_id', 'status')
            ->orderBy('code')
            ->get();

        return Inertia::render('Finance/Invoices/Edit', [
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'client_id' => $invoice->client_id,
                'client_name' => $invoice->client_name,
                'client_email' => $invoice->client_email,
                'client_phone' => $invoice->client_phone,
                'client_address' => $invoice->client_address,
                'is_tax_invoice' => (bool) $invoice->is_tax_invoice,
                'client_tax_number' => $invoice->client_tax_number,
                'client_commercial_register' => $invoice->client_commercial_register,
                'retention_percent' => (float) $invoice->retention_percent,
                'contract_id' => $invoice->contract_id,
                'project_id' => $invoice->project_id,
                'cost_center_id' => $invoice->cost_center_id,
                'items' => $invoice->items ?? [],
                'tax_rate' => (float) $invoice->tax_rate,
                'currency' => $invoice->currency,
                'exchange_rate' => $invoice->rate(),
                'status' => $invoice->status,
                'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'description' => $invoice->description,
                'notes' => $invoice->notes,
            ],
            'clients' => $clients,
            'contracts' => $contracts,
            'projects' => $projects,
            'costCenters' => \App\Models\Finance\CostCenter::options([$invoice->cost_center_id]),
        ]);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        // Prevent clients from updating invoices
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot update invoices');
        }
        $this->authorize('finance.invoices.edit');

        $validated = $request->validated();
        if ($invoice->is_tax_invoice && $invoice->status !== 'draft') {
            $validated = \Illuminate\Support\Arr::only($validated, ['status', 'due_date', 'description', 'notes', 'exchange_rate']);
        }

        if (! empty($validated['client_id']) && ! $invoice->is_tax_invoice) {
            $client = Client::find($validated['client_id']);
            if ($client) {
                $validated['client_name'] = $client->name;
                $validated['client_email'] = $client->email ?? $validated['client_email'] ?? null;
                $validated['client_phone'] = $client->phone ?? $validated['client_phone'] ?? null;
                $validated['client_address'] = $client->address ?? $validated['client_address'] ?? null;
            }
        }

        // Get current fiscal period
        $fiscalPeriod = \App\Models\Finance\FiscalPeriod::forPosting($validated['invoice_date'] ?? $invoice->invoice_date ?? now());
        if ($fiscalPeriod) {
            $validated['fiscal_period_id'] = $fiscalPeriod->id;
        }

        $invoice->fill($validated);
        $invoice->calculateTotals();
        $invoice->save();

        if ($invoice->client_id) {
            ClientActivity::log(
                $invoice->client_id,
                auth()->id(),
                'invoice_updated',
                'تم تحديث فاتورة: '.$invoice->invoice_number,
                'Invoice',
                $invoice->id,
                null,
                $invoice->invoice_number
            );
        }

        if ($invoice->wasChanged('status')) {
            NotificationService::notifyAuditorsImportantActivity(
                'تغيير حالة فاتورة',
                'فاتورة '.$invoice->invoice_number.' — الحالة الجديدة: '.(string) $invoice->status,
                route('finance.invoices.show', $invoice),
                'عرض الفاتورة',
                auth()->id(),
            );
        }

        // Note: We only deal with service invoices (contracts/services), not purchase invoices
        // ملاحظة: نتعامل فقط مع فواتير الخدمات (العقود/الخدمات)، وليس فواتير المشتريات

        return redirect()
            ->route('finance.invoices.show', $invoice)
            ->with('success', 'تم تحديث الفاتورة بنجاح');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        // Prevent clients from deleting invoices
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot delete invoices');
        }
        $this->authorize('finance.invoices.delete');

        // فاتورة عليها تحصيل لا تُحذف؛ غير ذلك يُعكس قيدها تلقائياً عند الحذف
        if ($invoice->status === 'paid' || $invoice->payments()->exists()) {
            return back()->withErrors(['error' => 'لا يمكن حذف فاتورة عليها تحصيل.']);
        }

        if ($invoice->creditNotes()->where('status', '!=', 'rejected')->exists()) {
            return back()->withErrors(['error' => 'لا يمكن حذف فاتورة عليها إشعار ائتمان.']);
        }

        $clientId = $invoice->client_id;
        $invoiceNumber = $invoice->invoice_number;

        $invoice->delete();

        if ($clientId) {
            ClientActivity::log(
                $clientId,
                auth()->id(),
                'invoice_deleted',
                'تم حذف فاتورة: '.$invoiceNumber,
                'Invoice',
                $invoice->id,
                $invoiceNumber,
                null
            );
        }

        NotificationService::notifyAuditorsImportantActivity(
            'حذف فاتورة',
            'تم حذف الفاتورة رقم '.$invoiceNumber,
            route('finance.invoices.index'),
            'قائمة الفواتير',
            auth()->id(),
        );

        Cache::forget('invoices_index_stats_'.auth()->id());

        return redirect()
            ->route('finance.invoices.index')
            ->with('success', 'تم حذف الفاتورة بنجاح');
    }

    /**
     * Export invoices list: PDF (queued), CSV, XLSX, print.
     */
    public function exportList(Request $request)
    {
        $this->authorize('finance.invoices.export');

        if (! $request->has('format')) {
            $request->merge(['format' => 'pdf']);
        }

        return StructuredListExportResponder::respond(
            $request,
            'invoices',
            ['search', 'status', 'client_id', 'sort', 'direction'],
            'تقرير الفواتير',
            'جاري إعداد التقرير. ستتلقى إشعاراً عند الجاهزية لتحميله.',
        );
    }

    /**
     * Export invoice to PDF
     */
    public function export(Request $request, Invoice $invoice)
    {
        $this->authorize('finance.invoices.view');

        if ($invoice->is_tax_invoice) {
            $data = TaxInvoice::printData($invoice);

            return strtolower((string) $request->query('format', 'pdf')) === 'print'
                ? response()->view('exports.tax-invoice', $data + ['autoprint' => $request->boolean('autoprint')])
                : PdfExportHelper::downloadPrintQualityPdf('exports.tax-invoice', $data, 'exports.tax-invoice', 'tax_invoice_'.$invoice->invoice_number.'.pdf');
        }

        $invoice->load(['client', 'project', 'contract']);

        $data = [
            'invoice_number' => $invoice->invoice_number,
            'client_name' => $invoice->client_name,
            'client_email' => $invoice->client_email,
            'client_phone' => $invoice->client_phone,
            'client_address' => $invoice->client_address,
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'status' => $invoice->status,
            'status_label' => $invoice->status_label,
            'items' => $invoice->items,
            'subtotal' => $invoice->subtotal,
            'tax_rate' => $invoice->tax_rate,
            'tax_amount' => $invoice->tax_amount,
            'total' => $invoice->total,
            'currency' => $invoice->currency ?? 'EGP',
            'notes' => $invoice->notes,
        ];

        $data += $invoice->settlement();
        $data['office_name'] = (string) branding()->displayName();
        $data['generatedAt'] = now()->format('Y-m-d H:i');
        $data['logo_data_uri'] = PdfExportHelper::logoDataUri();
        $data['export_date'] = now()->format('Y-m-d');

        $format = strtolower((string) $request->query('format', 'pdf'));
        if ($format === 'print') {
            $data['autoprint'] = $request->boolean('autoprint');

            return response()->view('exports.invoice-print', $data);
        }

        // PDF بجودة الطباعة: نفس قالب الطباعة عبر Chromium (وDomPDF كخطة بديلة)
        return PdfExportHelper::downloadPrintQualityPdf(
            'exports.invoice-print',
            $data,
            'exports.invoice-pdf',
            'invoice_'.$invoice->invoice_number.'.pdf',
        );
    }
}
