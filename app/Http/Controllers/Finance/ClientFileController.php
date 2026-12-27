<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientFile;
use App\Models\SettlementEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ClientFileController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse|\Symfony\Component\HttpFoundation\Response
    {
        $this->authorize('finance.client_files.view');

        try {
            $query = ClientFile::with(['client:id,name,company,email,phone']);

            if ($request->filled('client_id')) {
                $query->where('client_id', $request->client_id);
            }
            if ($request->filled('search')) {
                $s = $request->search;
                $query->where(function ($q) use ($s) {
                    $q->where('file_number', 'like', "%{$s}%")
                        ->orWhere('funder_name', 'like', "%{$s}%")
                        ->orWhere('activity', 'like', "%{$s}%")
                        ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%"));
                });
            }
            if ($request->filled('legal_entity')) {
                $query->where('legal_entity', $request->legal_entity);
            }
            if ($request->filled('government_entity')) {
                $ge = trim((string) $request->get('government_entity'));
                if ($ge !== '') {
                    $query->where(function ($q) use ($ge) {
                        $q->whereHas('client', function ($c) use ($ge) {
                            $c->where('company', 'like', '%'.$ge.'%');
                        })->orWhere('funder_name', 'like', '%'.$ge.'%');
                    });
                }
            }

            $clientFiles = $query->latest()->paginate($this->perPage($request, 15))->withQueryString();
            $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();

            $companyOpts = Client::query()
                ->whereHas('clientFiles')
                ->whereNotNull('company')
                ->where('company', '!=', '')
                ->distinct()
                ->orderBy('company')
                ->limit(250)
                ->pluck('company');
            $funderOpts = ClientFile::query()
                ->whereNotNull('funder_name')
                ->where('funder_name', '!=', '')
                ->distinct()
                ->orderBy('funder_name')
                ->limit(250)
                ->pluck('funder_name');
            $governmentEntityFilterOptions = $companyOpts
                ->merge($funderOpts)
                ->unique()
                ->sort()
                ->values()
                ->take(400)
                ->all();

            $can = $this->crudCan($request, [
                'create' => 'finance.client_files.create',
                'edit' => 'finance.client_files.edit',
                'delete' => 'finance.client_files.delete',
            ]);

            return Inertia::render('Finance/ClientFiles/Index', [
                'clientFiles' => $clientFiles,
                'clients' => $clients,
                'filters' => $request->only(['client_id', 'search', 'legal_entity', 'government_entity']),
                'governmentEntityFilterOptions' => $governmentEntityFilterOptions,
                'can' => $can,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ClientFiles index failed', ['error' => $e->getMessage()]);

            return $this->clientFileErrorResponse($request, 'حدث خطأ في تحميل ملفات العملاء.');
        }
    }

    protected function clientFileErrorResponse(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::render('errors/UnifiedErrorPage', ['type' => 'server_unavailable', 'message' => $message])->toResponse($request)->setStatusCode(503);
        }

        return redirect()->route('dashboard')->with('error', $message);
    }

    public function create(Request $request): RedirectResponse|InertiaResponse
    {
        $this->authorize('finance.client_files.create');

        $clientIdRaw = $request->query('client_id');
        $clientId = ($clientIdRaw !== null && $clientIdRaw !== '') ? (int) $clientIdRaw : null;
        if ($clientId && ! Client::whereKey($clientId)->exists()) {
            $clientId = null;
        }

        if ($clientId !== null && Gate::allows('clients.edit')) {
            return redirect()
                ->route('clients.edit', $clientId)
                ->with('success', 'أكمل بيانات ملف التسوية من قسم «بيانات ملف التسوية» في صفحة تعديل العميل.');
        }

        if (Gate::allows('clients.create')) {
            return redirect()
                ->route('clients.create')
                ->with('success', 'أضف العميل وفعّل «إنشاء ملف تسوية مع العميل» في نفس الشاشة عند الحاجة.');
        }

        $clients = Client::select('id', 'name', 'company', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/ClientFiles/Create', [
            'hubOnly' => true,
            'clients' => $clients,
            'can_clients_create' => Gate::allows('clients.create'),
            'can_clients_edit' => Gate::allows('clients.edit'),
            'initialClientId' => $clientId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('finance.client_files.create');

        $branchId = Client::branchIdForClient(
            $request->filled('client_id') ? (int) $request->input('client_id') : null
        );

        $validated = $request->validateForm([
            'file_number' => ['nullable', 'string', 'max:64', $this->fileNumberUniqueRule($branchId)],
            'client_id' => ['nullable', \App\Models\Client::existsInFinanceContextRule()],
            'legal_entity' => 'nullable|string|in:جمعيه,شركه,فردي',
            'ats' => 'nullable|string|max:100',
            'period' => 'nullable|string|max:64',
            'work_code' => 'nullable|string|max:64',
            'qm' => 'nullable|string|max:64',
            'activity' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:64',
            'phone_number' => 'nullable|string|max:64',
            'funder_name' => 'nullable|string|max:255',
            'funder_address' => 'nullable|string',
            'mailing_address' => 'nullable|string',
            'declaration_signature' => 'nullable|string|max:255',
            'card_number' => 'nullable|string|max:64',
            'notes' => 'nullable|string',
        ]);
        $validated['created_by'] = Auth::id();
        $validated['branch_id'] = $branchId;
        if (! empty($validated['client_id'])) {
            $client = Client::find($validated['client_id']);
            if ($client) {
                $validated['client_phone'] = $validated['client_phone'] ?? $client->phone;
                $validated['funder_name'] = $validated['funder_name'] ?? $client->name;
                $validated['funder_address'] = $validated['funder_address'] ?? $client->address;
            }
        }
        $clientFile = ClientFile::create($validated);
        if ($clientFile->client_id) {
            ClientActivity::log(
                $clientFile->client_id,
                Auth::id(),
                'client_file_created',
                'تم إنشاء ملف تسوية: '.($clientFile->file_number ?? '#'.$clientFile->id),
                'ClientFile',
                $clientFile->id,
                null,
                $clientFile->file_number
            );
        }

        return redirect()->route('finance.client-files.show', $clientFile)->with('success', 'تم إنشاء ملف التسوية بنجاح.');
    }

    public function show(ClientFile $clientFile): InertiaResponse
    {
        $clientFile->load([
            'client:id,name,company,email,phone,address',
            'entries',
            'fileInvoices.creator',
            'fileInvoices.payments.creator',
        ]);

        // ── Settlement entries (كشف التسوية القديم) ───────────────────────
        $entries = $clientFile->entries;
        $runningBalance = 0.0;
        $entriesWithBalance = $entries->map(function ($e) use (&$runningBalance) {
            $runningBalance += (float) $e->fees + (float) $e->charges - (float) $e->payment;

            return [
                'id' => $e->id,
                'entry_date' => $e->entry_date->format('Y-m-d'),
                'description' => $e->description,
                'fees' => (float) $e->fees,
                'charges' => (float) $e->charges,
                'payment' => (float) $e->payment,
                'net' => (float) $e->fees + (float) $e->charges - (float) $e->payment,
                'balance' => round($runningBalance, 2),
            ];
        });

        // ── موظفون معيّنون عبر العهد ───────────────────────────────────────
        $custodies = \App\Models\Custody::with(['employee:id,name,email', 'expenses'])
            ->where('client_file_id', $clientFile->id)
            ->get();

        $employeeSummary = [];
        foreach ($custodies as $custody) {
            $empId = $custody->employee_id;
            if (! isset($employeeSummary[$empId])) {
                $employeeSummary[$empId] = [
                    'employee_id' => $empId,
                    'employee_name' => $custody->employee?->name ?? 'غير محدد',
                    'employee_email' => $custody->employee?->email ?? '',
                    'total_fees' => 0.0,
                    'total_expenses' => 0.0,
                    'custodies_count' => 0,
                ];
            }
            $employeeSummary[$empId]['total_fees'] += (float) $custody->expenses->where('type', 'fees')->sum('amount');
            $employeeSummary[$empId]['total_expenses'] += (float) $custody->expenses->where('type', 'expenses')->sum('amount');
            $employeeSummary[$empId]['custodies_count']++;
        }

        $totalFeesFromCustodies = array_sum(array_column(array_values($employeeSummary), 'total_fees'));
        $totalExpensesFromCustodies = array_sum(array_column(array_values($employeeSummary), 'total_expenses'));

        // ── Invoices with payment details ──────────────────────────────────
        $invoicesSerialized = $clientFile->fileInvoices->map(fn ($inv) => [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'fees_total' => (float) $inv->fees_total,
            'honorarium_total' => (float) $inv->honorarium_total,
            'total_amount' => (float) $inv->total_amount,
            'paid_amount' => (float) $inv->paid_amount,
            'remaining_amount' => (float) $inv->remaining_amount,
            'payment_percent' => (int) $inv->payment_percent,
            'status' => $inv->status,
            'status_label' => $inv->status_label,
            'status_color' => $inv->status_color,
            'invoice_date' => $inv->invoice_date?->format('Y-m-d'),
            'due_date' => $inv->due_date?->format('Y-m-d'),
            'notes' => $inv->notes,
            'created_by_name' => $inv->creator?->name ?? '—',
            'payments_count' => $inv->payments->count(),
            'payments' => $inv->payments->map(fn ($p) => [
                'id' => $p->id,
                'payment_number' => $p->payment_number,
                'amount' => (float) $p->amount,
                'payment_date' => $p->payment_date?->format('Y-m-d'),
                'payment_method' => $p->payment_method,
                'method_label' => $p->method_label,
                'reference_number' => $p->reference_number,
                'notes' => $p->notes,
                'created_by_name' => $p->creator?->name ?? '—',
            ])->values(),
        ]);

        // ── كشف الحساب الموحّد (client account statement) ──────────────────
        $activeInvoices = $clientFile->fileInvoices->whereNotIn('status', ['cancelled']);
        $totalBilled = (float) $activeInvoices->sum('total_amount');
        $totalPaid = (float) $activeInvoices->sum('paid_amount');
        $totalRemaining = max(0, $totalBilled - $totalPaid);

        // بناء السطور الموحّدة: كل فاتورة + كل دفعاتها كسطور في الكشف
        $statementLines = collect();
        foreach ($activeInvoices->sortBy('invoice_date') as $inv) {
            // سطر الفاتورة (مدين)
            $statementLines->push([
                'date' => $inv->invoice_date?->format('Y-m-d') ?? $inv->created_at?->format('Y-m-d'),
                'type' => 'invoice',
                'reference' => $inv->invoice_number,
                'description' => 'فاتورة — رسوم: '.number_format((float) $inv->fees_total, 2).' + أتعاب: '.number_format((float) $inv->honorarium_total, 2),
                'debit' => (float) $inv->total_amount,
                'credit' => 0.0,
                'status' => $inv->status,
                'status_label' => $inv->status_label,
                'status_color' => $inv->status_color,
                'invoice_id' => $inv->id,
            ]);
            // سطور الدفعات (دائن)
            foreach ($inv->payments as $pmt) {
                $statementLines->push([
                    'date' => $pmt->payment_date?->format('Y-m-d'),
                    'type' => 'payment',
                    'reference' => $pmt->payment_number,
                    'description' => 'دفعة — '.$pmt->method_label.($pmt->reference_number ? ' / '.$pmt->reference_number : ''),
                    'debit' => 0.0,
                    'credit' => (float) $pmt->amount,
                    'status' => 'paid',
                    'status_label' => 'دفعة',
                    'status_color' => 'success',
                    'invoice_id' => $inv->id,
                ]);
            }
        }

        // ترتيب السطور بالتاريخ + حساب الرصيد الجاري
        $statementLines = $statementLines->sortBy('date')->values();
        $runningClientBalance = 0.0;
        $statementLines = $statementLines->map(function ($line) use (&$runningClientBalance) {
            $runningClientBalance += $line['debit'] - $line['credit'];
            $line['balance'] = round($runningClientBalance, 2);

            return $line;
        })->values();

        $clientStatement = [
            'lines' => $statementLines,
            'total_billed' => round($totalBilled, 2),
            'total_paid' => round($totalPaid, 2),
            'total_remaining' => round($totalRemaining, 2),
            'invoices_count' => $activeInvoices->count(),
            'paid_invoices' => $activeInvoices->where('status', 'paid')->count(),
            'partial_invoices' => $activeInvoices->where('status', 'partially_paid')->count(),
            'unpaid_invoices' => $activeInvoices->whereNotIn('status', ['paid', 'partially_paid'])->count(),
        ];

        return Inertia::render('Finance/ClientFiles/Show', [
            'clientFile' => $clientFile,
            'entriesWithBalance' => $entriesWithBalance,
            'runningBalance' => round($runningBalance, 2),
            'employeeSummary' => array_values($employeeSummary),
            'custodiesCount' => $custodies->count(),
            'totalFeesFromCustodies' => $totalFeesFromCustodies,
            'totalExpensesFromCustodies' => $totalExpensesFromCustodies,
            'invoices' => $invoicesSerialized,
            'clientStatement' => $clientStatement,
            'profitability' => $this->buildFileProfitability($clientFile),
            'renewal' => [
                'date' => $clientFile->renewal_date?->format('Y-m-d'),
                'title' => $clientFile->renewal_title,
                'notes' => $clientFile->renewal_notes,
                'calendar_event_id' => $clientFile->renewal_calendar_event_id,
                'days_remaining' => $clientFile->renewal_date
                    ? (int) now()->startOfDay()->diffInDays($clientFile->renewal_date, false)
                    : null,
            ],
        ]);
    }

    public function edit(ClientFile $clientFile): InertiaResponse
    {
        $this->authorize('finance.client_files.edit');

        $clients = Client::select('id', 'name', 'company', 'phone', 'address', 'email', 'sort_order')->registryOrdered()->get();

        return Inertia::render('Finance/ClientFiles/Edit', [
            'clientFile' => $clientFile,
            'clients' => $clients,
            'legalEntityOptions' => ClientFile::LEGAL_ENTITY_OPTIONS,
        ]);
    }

    public function update(Request $request, ClientFile $clientFile): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        $branchId = Client::branchIdForClient(
            $request->filled('client_id')
                ? (int) $request->input('client_id')
                : ($clientFile->client_id !== null ? (int) $clientFile->client_id : null)
        );

        $validated = $request->validateForm([
            'file_number' => ['required', 'string', 'max:64', $this->fileNumberUniqueRule($branchId, $clientFile->id)],
            'client_id' => ['nullable', \App\Models\Client::existsInFinanceContextRule()],
            'legal_entity' => 'nullable|string|in:جمعيه,شركه,فردي',
            'ats' => 'nullable|string|max:100',
            'period' => 'nullable|string|max:64',
            'work_code' => 'nullable|string|max:64',
            'qm' => 'nullable|string|max:64',
            'activity' => 'nullable|string|max:255',
            'client_phone' => 'nullable|string|max:64',
            'phone_number' => 'nullable|string|max:64',
            'funder_name' => 'nullable|string|max:255',
            'funder_address' => 'nullable|string',
            'mailing_address' => 'nullable|string',
            'declaration_signature' => 'nullable|string|max:255',
            'card_number' => 'nullable|string|max:64',
            'notes' => 'nullable|string',
        ]);
        $clientFile->update($validated);
        if ($clientFile->client_id) {
            ClientActivity::log(
                $clientFile->client_id,
                Auth::id(),
                'client_file_updated',
                'تم تحديث ملف تسوية: '.($clientFile->file_number ?? '#'.$clientFile->id),
                'ClientFile',
                $clientFile->id,
                null,
                $clientFile->file_number
            );
        }

        return redirect()->route('finance.client-files.show', $clientFile)->with('success', 'تم تحديث ملف التسوية.');
    }

    public function destroy(ClientFile $clientFile): RedirectResponse
    {
        $this->authorize('finance.client_files.delete');
        $clientFile->delete();

        return redirect()->route('finance.client-files.index')->with('success', 'تم حذف ملف التسوية.');
    }

    private function buildFileProfitability(\App\Models\ClientFile $file): array
    {
        $invoices = $file->fileInvoices;
        $active = $invoices->whereNotIn('status', ['cancelled']);

        $totalBilled = round((float) $active->sum('total_amount'), 2);
        $totalCollected = round((float) $active->sum('paid_amount'), 2);
        $totalRemaining = round(max(0, $totalBilled - $totalCollected), 2);
        $honorarium = round((float) $active->sum('honorarium_total'), 2);

        $costs = (float) \App\Models\CustodyExpense::whereHas('custody', fn ($q) => $q->where('client_file_id', $file->id))
            ->whereNull('custody_expenses.deleted_at')
            ->where('custody_expenses.status', 'approved')
            ->sum('amount');

        return [
            'total_billed' => $totalBilled,
            'total_collected' => $totalCollected,
            'total_remaining' => $totalRemaining,
            'honorarium' => $honorarium,
            'total_costs' => round($costs, 2),
            'net_profit' => round($totalCollected - $costs, 2),
            'collection_rate' => $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0,
        ];
    }

    public function setRenewal(Request $request, ClientFile $clientFile): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        $validated = $request->validate([
            'renewal_date' => 'nullable|date',
            'renewal_title' => 'nullable|string|max:255',
            'renewal_notes' => 'nullable|string|max:1000',
        ]);

        $isClearing = empty($validated['renewal_date']);

        $clientFile->update([
            'renewal_date' => $validated['renewal_date'] ?? null,
            'renewal_title' => $validated['renewal_title'] ?? null,
            'renewal_notes' => $validated['renewal_notes'] ?? null,
            // إعادة تعيين حالة الإشعارات عند تغيير التاريخ
            'renewal_week_before_notified_at' => null,
            'renewal_due_notified_at' => null,
        ]);

        // مزامنة حدث التقويم
        app(\App\Services\ClientFileRenewalCalendarService::class)->sync($clientFile->fresh());

        $msg = $isClearing
            ? 'تم إلغاء موعد التجديد وحذف الحدث من التقويم.'
            : 'تم حفظ موعد التجديد وإضافته للتقويم تلقائياً.';

        return back()->with('success', $msg);
    }

    public function addEntry(Request $request, ClientFile $clientFile): RedirectResponse
    {
        $this->authorize('finance.client_files.edit');

        $validated = $request->validateForm([
            'entry_date' => 'required|date',
            'description' => 'required|string|max:500',
            'fees' => 'required|numeric|min:0',
            'charges' => 'required|numeric|min:0',
            'payment' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);
        $validated['client_file_id'] = $clientFile->id;
        $validated['created_by'] = Auth::id();
        SettlementEntry::create($validated);

        return back()->with('success', 'تم إضافة حركة التسوية.');
    }

    private function fileNumberUniqueRule(?int $branchId, ?int $ignoreId = null): \Illuminate\Validation\Rules\Unique
    {
        $rule = Rule::unique('client_files', 'file_number');
        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        // الترقيم الموحّد: الرقم فريد على مستوى النظام بالكامل
        if (! \App\Models\SystemSetting::resetFileNumberingPerBranch()) {
            return $rule;
        }

        return $rule->where(function ($query) use ($branchId) {
            if ($branchId === null) {
                $query->whereNull('branch_id');
            } else {
                $query->where('branch_id', $branchId);
            }
        });
    }
}
