<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\Finance\CreditNote;
use App\Models\Finance\Invoice;
use App\Models\Finance\JournalEntry;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CreditNoteController extends Controller
{
    use AuthorizesCrud;

    /**
     * @return array{0:string,1:string}
     */
    private function safeSort(Request $request): array
    {
        $allowed = [
            'id' => 'id',
            'credit_note_number' => 'credit_note_number',
            'client_name' => 'client_name',
            'invoice_number' => 'invoice_number',
            'amount' => 'amount',
            'status' => 'status',
            'issue_date' => 'issue_date',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
        $requestedSort = (string) $request->get('sort', 'created_at');
        $requestedDirection = strtolower((string) $request->get('direction', 'desc'));
        $sortField = $allowed[$requestedSort] ?? 'created_at';
        $sortDirection = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'desc';

        return [$sortField, $sortDirection];
    }

    public function index(Request $request): InertiaResponse|\Symfony\Component\HttpFoundation\Response
    {
        try {
            $this->authorize('finance.credit_notes.view');
        } catch (\Throwable $e) {
            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                throw $e;
            }
            \Illuminate\Support\Facades\Log::warning('CreditNotes index failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', ['type' => 'server_unavailable', 'message' => 'حدث خطأ في تحميل إشعارات الدائن.'])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل إشعارات الدائن.');
        }
        try {
            [$sortField, $sortDirection] = $this->safeSort($request);
            $query = CreditNote::with(['client:id,name,email', 'invoice:id,invoice_number,total'])
                ->orderBy($sortField, $sortDirection)->orderByDesc('id');

            if ($request->filled('search')) {
                $query->search($request->search);
            }
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }
            if ($request->filled('client_id')) {
                $query->where('client_id', $request->client_id);
            }

            $creditNotes = $query->paginate($this->perPage($request, 15))->withQueryString();

            $stats = [
                'total' => CreditNote::count(),
                'draft' => CreditNote::where('status', 'draft')->count(),
                'issued' => CreditNote::whereIn('status', ['pending', 'approved'])->count(),
                'applied' => CreditNote::where('status', 'applied')->count(),
                'cancelled' => CreditNote::where('status', 'rejected')->count(),
            ];

            $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();

            $can = $this->crudCan($request, [
                'create' => 'finance.credit_notes.create',
                'edit' => 'finance.credit_notes.edit',
                'delete' => 'finance.credit_notes.delete',
            ]);

            return Inertia::render('Finance/CreditNotes/Index', [
                'creditNotes' => $creditNotes,
                'stats' => $stats,
                'clients' => $clients,
                'filters' => $request->only(['search', 'status', 'client_id', 'sort', 'direction']),
                'can' => $can,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('CreditNotes index failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ في تحميل إشعارات الدائن.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل إشعارات الدائن.');
        }
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.credit_notes.create');
        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();
        $invoices = Invoice::forFinanceContext()->select('id', 'invoice_number', 'client_id', 'total', 'currency', 'exchange_rate')
            ->orderBy('invoice_number')
            ->get();

        return Inertia::render('Finance/CreditNotes/Create', [
            'clients' => $clients,
            'invoices' => $invoices,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('finance.credit_notes.create');
        $validated = $request->validateForm([
            'client_id' => ['required', Client::existsInFinanceContextRule()],
            'invoice_id' => ['nullable', Invoice::existsInFinanceContextRule()],
            'amount' => 'required|numeric|gt:0',
            'currency' => 'required|string|max:3',
            'exchange_rate' => $request->filled('invoice_id') ? 'exclude' : CreditNote::exchangeRateRules(),
            'status' => 'nullable|in:draft,issued,pending',
            'issue_date' => 'required|date',
            'reason' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:2000',
        ]);

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);
        $clientName = $client->name;
        $invoiceNumber = null;

        if (! empty($validated['invoice_id'])) {
            $invoice = Invoice::forFinanceContext()->findOrFail($validated['invoice_id']);
            $invoiceNumber = $invoice->invoice_number;
        }

        $this->assertFitsInvoice($validated['invoice_id'] ?? null, (int) $validated['client_id'], $validated['currency'], (float) $validated['amount']);

        $status = $validated['status'] ?? 'draft';
        if ($status === 'issued') {
            $status = 'pending';
        }

        $creditNote = CreditNote::create([
            'client_id' => $validated['client_id'],
            'invoice_id' => $validated['invoice_id'] ?? null,
            'client_name' => $clientName,
            'invoice_number' => $invoiceNumber,
            'amount' => $validated['amount'],
            'currency' => $validated['currency'],
            'exchange_rate' => $validated['exchange_rate'] ?? 1, // المرتبط بفاتورة يأخذ سعرها
            'status' => $status,
            'issue_date' => $validated['issue_date'],
            'reason' => $validated['reason'] ?? null,
            'description' => $validated['description'] ?? null,
            'created_by' => auth()->id(),
        ]);

        $this->notifyLinkedClientUsers(
            $creditNote,
            'تم إصدار إشعار ائتمان جديد',
            "إشعار ائتمان رقم {$creditNote->credit_note_number} بقيمة {$creditNote->amount} {$creditNote->currency}",
            'عرض الإشعار',
        );

        return redirect()->route('finance.credit-notes.show', $creditNote)
            ->with('success', 'تم إنشاء إشعار الائتمان بنجاح');
    }

    public function show(CreditNote $creditNote): InertiaResponse
    {
        $creditNote->load(['client:id,name,email', 'invoice:id,invoice_number,total,currency', 'creator:id,name']);

        return Inertia::render('Finance/CreditNotes/Show', [
            'creditNote' => [
                'id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'invoice_id' => $creditNote->invoice_id,
                'client_id' => $creditNote->client_id,
                'client_name' => $creditNote->client_name,
                'invoice_number' => $creditNote->invoice_number,
                'amount' => (float) $creditNote->amount,
                'currency' => $creditNote->currency,
                'exchange_rate' => $creditNote->rate(),
                'status' => $creditNote->status,
                'status_label' => $creditNote->status_label,
                'issue_date' => $creditNote->issue_date?->format('Y-m-d'),
                'reason' => $creditNote->reason,
                'description' => $creditNote->description,
                'created_at' => $creditNote->created_at?->format('Y-m-d H:i') ?? null,
                'approved_at' => $creditNote->approved_at?->format('Y-m-d H:i'),
                'rejection_reason' => $creditNote->rejection_reason,
                'creator' => $creditNote->creator ? ['name' => $creditNote->creator->name] : null,
                'invoice' => $creditNote->invoice ? [
                    'id' => $creditNote->invoice->id,
                    'invoice_number' => $creditNote->invoice->invoice_number,
                    'total' => (float) $creditNote->invoice->total,
                    'currency' => $creditNote->invoice->currency,
                ] : null,
            ],
        ]);
    }

    public function edit(CreditNote $creditNote): InertiaResponse|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('finance.credit_notes.edit');
        if (! in_array($creditNote->status, ['draft', 'pending'])) {
            return redirect()->route('finance.credit-notes.show', $creditNote)
                ->withErrors(['edit' => 'لا يمكن تعديل إشعار ائتمان معتمد أو مطبق أو مرفوض']);
        }

        $creditNote->load(['invoice:id,invoice_number,client_id,total,currency']);

        $clients = Client::forFinanceContext()->select('id', 'name', 'email', 'sort_order')->registryOrdered()->get();
        $invoices = Invoice::forFinanceContext()->select('id', 'invoice_number', 'client_id', 'total', 'currency', 'exchange_rate')
            ->orderBy('invoice_number')
            ->get();

        return Inertia::render('Finance/CreditNotes/Edit', [
            'creditNote' => [
                'id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'invoice_id' => $creditNote->invoice_id,
                'client_id' => $creditNote->client_id,
                'client_name' => $creditNote->client_name,
                'invoice_number' => $creditNote->invoice_number,
                'amount' => (float) $creditNote->amount,
                'currency' => $creditNote->currency,
                'exchange_rate' => $creditNote->rate(),
                'status' => $creditNote->status === 'pending' ? 'issued' : $creditNote->status,
                'issue_date' => $creditNote->issue_date?->format('Y-m-d'),
                'reason' => $creditNote->reason,
                'description' => $creditNote->description,
            ],
            'clients' => $clients,
            'invoices' => $invoices,
        ]);
    }

    public function update(Request $request, CreditNote $creditNote)
    {
        $this->authorize('finance.credit_notes.edit');
        if (! in_array($creditNote->status, ['draft', 'pending'])) {
            return back()->withErrors(['update' => 'لا يمكن تعديل إشعار ائتمان معتمد أو مطبق أو مرفوض']);
        }

        $validated = $request->validateForm([
            'client_id' => ['required', Client::existsInFinanceContextRule()],
            'invoice_id' => ['nullable', Invoice::existsInFinanceContextRule()],
            'amount' => 'required|numeric|gt:0',
            'currency' => 'required|string|max:3',
            'exchange_rate' => $request->filled('invoice_id') ? 'exclude' : CreditNote::exchangeRateRules(),
            'status' => 'nullable|in:draft,issued,pending',
            'issue_date' => 'required|date',
            'reason' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:2000',
        ]);

        $client = Client::forFinanceContext()->findOrFail($validated['client_id']);
        $invoiceNumber = null;
        if (! empty($validated['invoice_id'])) {
            $invoice = Invoice::forFinanceContext()->findOrFail($validated['invoice_id']);
            $invoiceNumber = $invoice->invoice_number;
        }

        $this->assertFitsInvoice($validated['invoice_id'] ?? null, (int) $validated['client_id'], $validated['currency'], (float) $validated['amount'], $creditNote->id);

        $status = $validated['status'] ?? 'draft';
        if ($status === 'issued') {
            $status = 'pending';
        }

        $creditNote->update([
            'client_id' => $validated['client_id'],
            'invoice_id' => $validated['invoice_id'] ?? null,
            'client_name' => $client->name,
            'invoice_number' => $invoiceNumber,
            'amount' => $validated['amount'],
            'currency' => $validated['currency'],
            'exchange_rate' => $validated['exchange_rate'] ?? 1, // المرتبط بفاتورة يأخذ سعرها
            'status' => $status,
            'issue_date' => $validated['issue_date'],
            'reason' => $validated['reason'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        $this->notifyLinkedClientUsers(
            $creditNote,
            'تم تحديث إشعار الائتمان',
            "تم تحديث إشعار الائتمان {$creditNote->credit_note_number}، الحالة الحالية: {$creditNote->status_label}",
            'عرض الإشعار',
        );

        return redirect()->route('finance.credit-notes.show', $creditNote)
            ->with('success', 'تم تحديث إشعار الائتمان بنجاح');
    }

    public function destroy(CreditNote $creditNote)
    {
        $this->authorize('finance.credit_notes.delete');
        if (! in_array($creditNote->status, ['draft', 'pending'])) {
            return back()->with('error', 'لا يمكن حذف إشعار ائتمان معتمد أو مطبق أو مرفوض');
        }

        $hasPostedJe = JournalEntry::where('reference_type', CreditNote::class)
            ->where('reference_id', $creditNote->id)
            ->where('status', 'posted')
            ->exists();
        if ($hasPostedJe) {
            return back()->with('error', 'لا يمكن حذف إشعار الائتمان لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.');
        }

        $creditNote->delete();

        return redirect()->route('finance.credit-notes.index')
            ->with('success', 'تم حذف إشعار الائتمان بنجاح');
    }

    /**
     * Apply credit note (set status to applied) — creates accounting entry.
     */
    /** الإشعار المربوط بفاتورة: نفس العميل والعملة، ولا يتخطى المتبقي (الإجمالي - المحصل - الإشعارات المطبقة) */
    private function assertFitsInvoice($invoiceId, int $clientId, string $currency, float $amount, ?int $exceptId = null): void
    {
        if (! $invoiceId) {
            return;
        }
        $invoice = Invoice::forFinanceContext()->find($invoiceId);
        if (! $invoice) {
            throw ValidationException::withMessages(['invoice_id' => 'الفاتورة المرتبطة غير موجودة.']);
        }
        if ($invoice->client_id && (int) $invoice->client_id !== $clientId) {
            throw ValidationException::withMessages(['invoice_id' => 'الفاتورة لا تخص العميل المختار.']);
        }
        if ($invoice->currency && $invoice->currency !== $currency) {
            throw ValidationException::withMessages(['currency' => 'عملة الإشعار يجب أن تطابق عملة الفاتورة ('.$invoice->currency.').']);
        }
        $collected = (float) $invoice->payments()->completed()->sum('amount');
        $available = round((float) $invoice->total - $collected - $invoice->creditedAmount($exceptId), 2);
        if (round($amount, 2) > $available) {
            throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتبقي غير المحصل على الفاتورة ('.number_format(max(0, $available), 2).').']);
        }
    }

    public function apply(CreditNote $creditNote)
    {
        $this->authorize('finance.credit_notes.edit');

        // القيد يُنشأ من حدث التحديث: المعاملة تُرجع الحالة لو فشل
        DB::transaction(function () use ($creditNote) {
            $note = CreditNote::whereKey($creditNote->id)->lockForUpdate()->firstOrFail();
            if (! in_array($note->status, ['pending', 'approved'], true)) {
                throw ValidationException::withMessages(['apply' => 'الإشعار المصدر فقط (غير المسودة وغير المطبق) هو الذي يمكن اعتماده']);
            }
            if ($note->invoice_id) {
                Invoice::whereKey($note->invoice_id)->lockForUpdate()->first();
            }
            $this->assertFitsInvoice($note->invoice_id, (int) $note->client_id, $note->currency, (float) $note->amount, $note->id);

            $note->update(['status' => 'applied', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        });
        $creditNote->refresh();

        $this->notifyLinkedClientUsers(
            $creditNote,
            'تم تطبيق إشعار الائتمان',
            "تم تطبيق إشعار الائتمان {$creditNote->credit_note_number} على حسابك.",
            'عرض التفاصيل',
        );

        return back()->with('success', 'تم تطبيق إشعار الائتمان. تم إنشاء القيد المحاسبي.');
    }

    public function export(Request $request, CreditNote $creditNote)
    {
        $this->authorize('finance.credit_notes.view');
        $creditNote->load(['client:id,name,email', 'invoice:id,invoice_number,total,currency', 'creator:id,name']);

        $data = [
            'credit_note_number' => $creditNote->credit_note_number,
            'client_name' => $creditNote->client_name,
            'client_email' => $creditNote->client?->email,
            'invoice_number' => $creditNote->invoice_number,
            'invoice_total' => (float) ($creditNote->invoice?->total ?? 0),
            'invoice_currency' => $creditNote->invoice?->currency,
            'amount' => (float) $creditNote->amount,
            'currency' => $creditNote->currency,
            'exchange_rate' => $creditNote->rate(),
            'status' => $creditNote->status,
            'status_label' => $creditNote->status_label,
            'issue_date' => $creditNote->issue_date?->format('Y-m-d'),
            'reason' => $creditNote->reason,
            'description' => $creditNote->description,
            'notes' => null,
            'office_name' => (string) branding()->displayName(),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'export_date' => now()->format('Y-m-d'),
            'logo_data_uri' => PdfExportHelper::logoDataUri(),
        ];

        if (strtolower((string) $request->query('format', 'pdf')) === 'print') {
            $data['autoprint'] = $request->boolean('autoprint');

            return response()->view('exports.credit-note-print', $data);
        }

        // PDF بجودة الطباعة: نفس قالب الطباعة عبر Chromium (وDomPDF كخطة بديلة)
        return PdfExportHelper::downloadPrintQualityPdf(
            'exports.credit-note-print',
            $data,
            'exports.credit-note-pdf',
            'credit-note-'.$creditNote->credit_note_number.'.pdf',
        );
    }

    public function notifyClient(CreditNote $creditNote)
    {
        $this->authorize('finance.credit_notes.edit');
        $sent = $this->notifyLinkedClientUsers(
            $creditNote,
            'إشعار ائتمان جاهز للمراجعة',
            "يمكنك الآن مراجعة إشعار الائتمان {$creditNote->credit_note_number} وتحميل نسخة PDF.",
            'فتح الإشعار',
        );

        if ($sent === 0) {
            return back()->with('warning', 'لا يوجد مستخدم عميل مرتبط ببريد هذا العميل لإرسال الإشعار.');
        }

        return back()->with('success', "تم إرسال الإشعار إلى {$sent} مستخدم/مستخدمين.");
    }

    private function notifyLinkedClientUsers(CreditNote $creditNote, string $title, string $message, string $actionLabel): int
    {
        $creditNote->loadMissing('client:id,email');
        $clientEmail = strtolower((string) ($creditNote->client?->email ?? ''));
        $portalUser = $creditNote->client?->portalUser();
        $users = $portalUser ? collect([$portalUser]) : collect();
        if ($users->isEmpty() && $clientEmail !== '') {
            $users = User::query()
                ->whereRaw('LOWER(email) = ?', [$clientEmail])
                ->whereIn('role', ['client', 'partner'])
                ->get();
        }

        if ($users->isEmpty()) {
            return 0;
        }

        $showUrl = route('finance.credit-notes.show', $creditNote);
        $pdfUrl = route('finance.credit-notes.export', ['credit_note' => $creditNote->id]);

        foreach ($users as $user) {
            NotificationService::activity(
                $user,
                $title,
                $message,
                $showUrl,
                $actionLabel,
                ['credit_note_id' => $creditNote->id, 'pdf_url' => $pdfUrl],
            );
        }

        return $users->count();
    }
}
