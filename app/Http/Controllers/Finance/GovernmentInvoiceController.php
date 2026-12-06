<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\GovernmentInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GovernmentInvoiceController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('finance.government_invoices.view');
        $query = GovernmentInvoice::query()
            ->with(['creator:id,name', 'employee:id,name,email', 'custody:id,code'])
            ->orderBy($request->get('sort', 'created_at'), $request->get('direction', 'desc'));

        $query->search($request->search);
        $query->ofStatus($request->status);

        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        $governmentInvoices = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Transform to include employee/custody info
        $governmentInvoices->getCollection()->transform(function (GovernmentInvoice $inv) {
            return [
                'id'               => $inv->id,
                'invoice_number'   => $inv->invoice_number,
                'government_entity'=> $inv->government_entity,
                'subtotal'         => (float) $inv->subtotal,
                'tax_amount'       => (float) $inv->tax_amount,
                'total'            => (float) $inv->total,
                'amount'           => (float) $inv->total,
                'currency'         => $inv->currency,
                'status'           => $inv->status,
                'invoice_date'     => $inv->invoice_date?->format('Y-m-d'),
                'due_date'         => $inv->due_date?->format('Y-m-d'),
                'source'           => $inv->source ?? 'manual',
                'source_label'     => $inv->source === 'custody' ? 'من عهدة' : 'يدوي',
                'employee_name'    => $inv->employee?->name,
                'employee_email'   => $inv->employee?->email,
                'custody_code'     => $inv->custody?->code,
                'custody_id'       => $inv->custody_id,
                'creator_name'     => $inv->creator?->name,
                'created_at'       => $inv->created_at?->format('Y-m-d'),
            ];
        });

        $stats = [
            'total'     => GovernmentInvoice::count(),
            'draft'     => GovernmentInvoice::where('status', 'draft')->count(),
            'submitted' => GovernmentInvoice::where('status', 'submitted')->count(),
            'approved'  => GovernmentInvoice::where('status', 'approved')->count(),
            'rejected'  => GovernmentInvoice::where('status', 'rejected')->count(),
            'paid'      => GovernmentInvoice::where('status', 'paid')->count(),
            'from_custody' => GovernmentInvoice::where('source', 'custody')->count(),
        ];

        $can = $this->crudCan($request, [
            'create' => 'finance.government_invoices.create',
            'edit'   => 'finance.government_invoices.edit',
            'delete' => 'finance.government_invoices.delete',
        ]);

        // Employees who have custody-sourced invoices (for filter)
        $employeeFilter = \App\Models\User::query()
            ->whereIn('id', GovernmentInvoice::where('source', 'custody')->whereNotNull('employee_id')->pluck('employee_id')->unique())
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('Finance/GovernmentInvoices/Index', [
            'governmentInvoices' => $governmentInvoices,
            'stats'              => $stats,
            'filters'            => $request->only(['search', 'status', 'sort', 'direction', 'source', 'employee_id']),
            'can'                => $can,
            'employeeFilter'     => $employeeFilter,
        ]);
    }

    public function create(): InertiaResponse
    {
        $this->authorize('finance.government_invoices.create');

        return Inertia::render('Finance/GovernmentInvoices/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('finance.government_invoices.create');
        $validated = $request->validateForm([
            'government_entity' => 'required|string|max:255',
            'invoice_number' => 'nullable|string|max:100',
            'currency' => 'required|string|max:10',
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:draft,submitted,approved,rejected,paid',
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $items = $validated['items'];
        foreach ($items as &$item) {
            $item['amount'] = ($item['quantity'] ?? 0) * ($item['rate'] ?? 0);
        }
        unset($item);

        $subtotal = array_sum(array_column($items, 'amount'));
        $taxRate = (float) ($validated['tax_rate'] ?? 0);
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $invoice = new GovernmentInvoice([
            'government_entity' => $validated['government_entity'],
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'currency' => $validated['currency'],
            'status' => $validated['status'] ?? 'draft',
            'invoice_date' => $validated['invoice_date'],
            'due_date' => $validated['due_date'] ?? null,
            'description' => $validated['description'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);
        if (! empty($validated['invoice_number'])) {
            $invoice->invoice_number = $validated['invoice_number'];
        }
        $invoice->save();

        return redirect()->route('finance.government-invoices.show', $invoice)
            ->with('success', 'تم إنشاء الفاتورة الحكومية بنجاح');
    }

    public function show(GovernmentInvoice $governmentInvoice): InertiaResponse
    {
        $governmentInvoice->load(['creator:id,name', 'employee:id,name,email', 'custody:id,code,purpose']);

        $data = [
            'id'               => $governmentInvoice->id,
            'invoice_number'   => $governmentInvoice->invoice_number,
            'government_entity'=> $governmentInvoice->government_entity,
            'items'            => $governmentInvoice->items ?? [],
            'subtotal'         => (float) $governmentInvoice->subtotal,
            'tax_rate'         => (float) $governmentInvoice->tax_rate,
            'tax_amount'       => (float) $governmentInvoice->tax_amount,
            'total'            => (float) $governmentInvoice->total,
            'currency'         => $governmentInvoice->currency,
            'status'           => $governmentInvoice->status,
            'status_label'     => $this->statusLabel($governmentInvoice->status),
            'invoice_date'     => $governmentInvoice->invoice_date?->format('Y-m-d'),
            'due_date'         => $governmentInvoice->due_date?->format('Y-m-d'),
            'description'      => $governmentInvoice->description,
            'notes'            => $governmentInvoice->notes,
            'created_at'       => $governmentInvoice->created_at?->format('Y-m-d H:i'),
            'creator'          => $governmentInvoice->creator ? ['name' => $governmentInvoice->creator->name] : null,
            'source'           => $governmentInvoice->source ?? 'manual',
            'source_label'     => $governmentInvoice->source === 'custody' ? 'من عهدة موظف' : 'إنشاء يدوي',
            'employee'         => $governmentInvoice->employee ? [
                'id'    => $governmentInvoice->employee->id,
                'name'  => $governmentInvoice->employee->name,
                'email' => $governmentInvoice->employee->email,
            ] : null,
            'custody'          => $governmentInvoice->custody ? [
                'id'   => $governmentInvoice->custody->id,
                'code' => $governmentInvoice->custody->code,
                'purpose' => $governmentInvoice->custody->purpose,
            ] : null,
        ];

        return Inertia::render('Finance/GovernmentInvoices/Show', [
            'governmentInvoice' => $data,
        ]);
    }

    public function edit(GovernmentInvoice $governmentInvoice): InertiaResponse|RedirectResponse
    {
        $this->authorize('finance.government_invoices.edit');
        if (! in_array($governmentInvoice->status, ['draft', 'submitted'], true)) {
            return redirect()->route('finance.government-invoices.show', $governmentInvoice)
                ->with('error', 'لا يمكن تعديل فاتورة موافق عليها أو مرفوضة أو مدفوعة.');
        }

        return Inertia::render('Finance/GovernmentInvoices/Edit', [
            'governmentInvoice' => [
                'id' => $governmentInvoice->id,
                'invoice_number' => $governmentInvoice->invoice_number,
                'government_entity' => $governmentInvoice->government_entity,
                'items' => $governmentInvoice->items ?? [],
                'tax_rate' => (float) $governmentInvoice->tax_rate,
                'currency' => $governmentInvoice->currency,
                'status' => $governmentInvoice->status,
                'invoice_date' => $governmentInvoice->invoice_date?->format('Y-m-d'),
                'due_date' => $governmentInvoice->due_date?->format('Y-m-d'),
                'description' => $governmentInvoice->description,
                'notes' => $governmentInvoice->notes,
            ],
        ]);
    }

    public function update(Request $request, GovernmentInvoice $governmentInvoice)
    {
        if (! in_array($governmentInvoice->status, ['draft', 'submitted'], true)) {
            return redirect()->route('finance.government-invoices.show', $governmentInvoice)
                ->with('error', 'لا يمكن تعديل فاتورة موافق عليها أو مرفوضة أو مدفوعة.');
        }

        $validated = $request->validateForm([
            'government_entity' => 'required|string|max:255',
            'invoice_number' => 'nullable|string|max:100',
            'currency' => 'required|string|max:10',
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string|max:500',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.amount' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:draft,submitted,approved,rejected,paid',
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $items = $validated['items'];
        foreach ($items as &$item) {
            $item['amount'] = ($item['quantity'] ?? 0) * ($item['rate'] ?? 0);
        }
        unset($item);

        $subtotal = array_sum(array_column($items, 'amount'));
        $taxRate = (float) ($validated['tax_rate'] ?? 0);
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $total = $subtotal + $taxAmount;

        $governmentInvoice->government_entity = $validated['government_entity'];
        if (array_key_exists('invoice_number', $validated)) {
            $governmentInvoice->invoice_number = $validated['invoice_number'] ?: $governmentInvoice->invoice_number;
        }
        $governmentInvoice->items = $items;
        $governmentInvoice->subtotal = $subtotal;
        $governmentInvoice->tax_rate = $taxRate;
        $governmentInvoice->tax_amount = $taxAmount;
        $governmentInvoice->total = $total;
        $governmentInvoice->currency = $validated['currency'];
        $governmentInvoice->status = $validated['status'] ?? 'draft';
        $governmentInvoice->invoice_date = $validated['invoice_date'];
        $governmentInvoice->due_date = $validated['due_date'] ?? null;
        $governmentInvoice->description = $validated['description'] ?? null;
        $governmentInvoice->notes = $validated['notes'] ?? null;
        $governmentInvoice->save();

        return redirect()->route('finance.government-invoices.show', $governmentInvoice)
            ->with('success', 'تم تحديث الفاتورة الحكومية بنجاح');
    }

    public function destroy(GovernmentInvoice $governmentInvoice): RedirectResponse
    {
        $this->authorize('finance.government_invoices.delete');
        if (! in_array($governmentInvoice->status, ['draft', 'submitted'], true)) {
            return redirect()->route('finance.government-invoices.index')
                ->with('error', 'لا يمكن حذف فاتورة موافق عليها أو مرفوضة أو مدفوعة.');
        }

        $governmentInvoice->delete();

        return redirect()->route('finance.government-invoices.index')
            ->with('success', 'تم حذف الفاتورة الحكومية بنجاح');
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'مسودة',
            'submitted' => 'مقدمة',
            'approved' => 'موافق عليها',
            'rejected' => 'مرفوضة',
            'paid' => 'مدفوعة',
            default => $status,
        };
    }
}
