<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\SupplierController;
use App\Http\Traits\ExportsTable;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\SupplierInvoice;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** حسابات الموردين والمقاولين: الأرصدة وكشف الحساب والفواتير. */
class SupplierAccountController extends Controller
{
    use ExportsTable;

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Finance/Suppliers/Index', [
            'rows' => $this->balances($request),
            'kinds' => Supplier::KINDS,
            'filters' => $request->only('kind'),
        ]);
    }

    public function export(Request $request)
    {
        return $this->exportTable($request, 'أرصدة الموردين والمقاولين', 'supplier_balances',
            ['الاسم', 'النوع', 'إجمالي المستحقات', 'المسدد', 'الرصيد', 'المتأخر عن موعده', 'محتجز ضمان أعمال'],
            $this->balances($request)->map(fn ($r) => [$r['name'], $r['kind_label'], $r['billed'], $r['paid'], $r['balance'], $r['overdue'], $r['retention']]));
    }

    private function balances(Request $request): Collection
    {
        $kind = $request->validate(['kind' => ['nullable', Rule::in(array_keys(Supplier::KINDS))]])['kind'] ?? null;
        $lines = $this->documents->payableLines(now()->addYears(50))->groupBy(fn ($l) => (int) $l->supplier_id);
        $overdue = collect($this->documents->payableAging(now())['invoices'])->where('days_past_due', '>', 0)->groupBy('supplier_id');
        $retention = \App\Models\Finance\ProgressClaim::where('direction', 'subcontractor')->where('status', 'approved')
            ->groupBy('supplier_id')->selectRaw('supplier_id, SUM(retention_amount - retention_released) as held')->pluck('held', 'supplier_id');

        return Supplier::when($kind, fn ($q) => $q->where('kind', $kind))->orderBy('name')->get()->map(function (Supplier $s) use ($lines, $overdue, $retention) {
            $mine = $lines->get($s->id, collect());
            [$billed, $paid] = [round($mine->sum('credit_amount'), 2), round($mine->sum('debit_amount'), 2)];

            return [
                'id' => $s->id, 'name' => $s->name, 'phone' => $s->phone, 'kind' => $s->kind, 'kind_label' => Supplier::KINDS[$s->kind] ?? $s->kind,
                'billed' => $billed, 'paid' => $paid, 'balance' => round($billed - $paid, 2),
                'overdue' => round($overdue->get($s->id, collect())->sum('remaining'), 2), 'retention' => round((float) ($retention[$s->id] ?? 0), 2),
            ];
        });
    }

    public function store(Request $request): RedirectResponse
    {
        Supplier::create($request->validateForm(SupplierController::rules()));

        return back()->with('success', 'تمت الإضافة بنجاح');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validateForm(SupplierController::rules()));

        return back()->with('success', 'تم تحديث المورد بنجاح');
    }

    public function show(Request $request, Supplier $supplier): InertiaResponse
    {
        return Inertia::render('Finance/Suppliers/Show', [
            'supplier' => $supplier->only(['id', 'name', 'phone', 'email', 'address', 'tax_number', 'commercial_register', 'kind', 'notes', 'status']) + ['kind_label' => Supplier::KINDS[$supplier->kind] ?? ''],
            'kinds' => Supplier::KINDS,
            'statement' => $this->statement($request, $supplier),
            'open' => collect($this->documents->payableAging(now()->addYears(50))['invoices'])->where('supplier_id', $supplier->id)
                ->map(fn ($r) => ['label' => $r['invoice_number'], 'date' => $r['invoice_date'], 'due_date' => $r['due_date'], 'total' => $r['total'], 'remaining' => $r['remaining'], 'late' => $r['due_date'] < now()->toDateString()])->values(),
        ]);
    }

    public function exportStatement(Request $request, Supplier $supplier)
    {
        $s = $this->statement($request, $supplier);

        return $this->exportTable($request, 'كشف حساب '.$supplier->name, 'supplier_statement_'.$supplier->id,
            ['التاريخ', 'رقم القيد', 'البيان', 'مدين', 'دائن', 'الرصيد'], [
                ['', '', 'رصيد أول المدة', '', '', $s['opening']],
                ...array_map(fn ($r) => [$r['date'], $r['entry_number'], $r['description'], $r['debit'], $r['credit'], $r['balance']], $s['rows']),
                ['', '', 'الإجمالي', $s['debit'], $s['credit'], $s['closing']],
            ], ['من' => $s['from'], 'إلى' => $s['to']]);
    }

    /** الرصيد الدائن = مستحق للمورد. */
    private function statement(Request $request, Supplier $supplier): array
    {
        $filters = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from'], ['to.after_or_equal' => 'تاريخ النهاية قبل تاريخ البداية']);
        $from = Carbon::parse($filters['from'] ?? now()->startOfYear())->toDateString();
        $to = Carbon::parse($filters['to'] ?? now())->toDateString();
        $balance = $opening = 0.0;
        $rows = [];
        foreach ($this->documents->payableLines(Carbon::parse($to))->where('supplier_id', $supplier->id) as $line) {
            $balance = round($balance + (float) $line->credit_amount - (float) $line->debit_amount, 2);
            $date = $line->entry_date;
            if ($date < $from) {
                $opening = $balance;

                continue;
            }
            $rows[] = [
                'date' => $date, 'entry_id' => $line->journal_entry_id, 'entry_number' => $line->entry_number, 'description' => $line->description,
                'debit' => (float) $line->debit_amount, 'credit' => (float) $line->credit_amount, 'balance' => $balance,
            ];
        }

        return [
            'from' => $from, 'to' => $to, 'opening' => $opening, 'rows' => $rows, 'closing' => $balance,
            'debit' => round(array_sum(array_column($rows, 'debit')), 2), 'credit' => round(array_sum(array_column($rows, 'credit')), 2),
        ];
    }

    // ─── الفواتير ─────────────────────────────────────────────────

    public function invoices(Request $request): InertiaResponse
    {
        $supplierId = $request->integer('supplier_id') ?: null;
        $billed = SupplierInvoice::whereNotNull('supply_order_id')->pluck('supply_order_id');

        return Inertia::render('Finance/Suppliers/Invoices', [
            'invoices' => SupplierInvoice::with(['supplier:id,name', 'project:id,name', 'account:id,account_code,account_name', 'supplyOrder:id,number'])
                ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
                ->latest('invoice_date')->latest('id')->paginate($this->perPage($request))->withQueryString(),
            'filters' => ['supplier_id' => $supplierId],
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'accounts' => $this->accounts()->get(['id', 'account_code', 'account_name']),
            // المستلَم فقط: قيده على المورد موجود، والفاتورة تكمله بالضريبة والفرق وموعد السداد
            'orders' => SupplyOrder::whereNotNull('supplier_id')->where('status', 'received')->latest('id')->get(['id', 'number', 'supplier_id'])
                ->map(fn ($o) => $o->only(['id', 'number', 'supplier_id']) + ['billed' => $billed->contains($o->id)]),
        ]);
    }

    private function accounts()
    {
        return ChartOfAccount::query()->forFinanceContext()->active()->postable()->whereIn('account_type', ['expenses', 'assets'])->orderBy('account_code');
    }

    public function storeInvoice(Request $request): RedirectResponse
    {
        $this->documents->saveSupplierInvoice(new SupplierInvoice($this->invoiceData($request) + ['created_by' => $request->user()->id]));

        return back()->with('success', 'تم تسجيل فاتورة المورد');
    }

    public function updateInvoice(Request $request, SupplierInvoice $invoice): RedirectResponse
    {
        $this->documents->saveSupplierInvoice($invoice->fill($this->invoiceData($request, $invoice)));

        return back()->with('success', 'تم تحديث فاتورة المورد');
    }

    public function destroyInvoice(SupplierInvoice $invoice): RedirectResponse
    {
        $this->documents->deleteSupplierInvoice($invoice);

        return back()->with('success', 'تم حذف الفاتورة وعكس قيدها');
    }

    private function invoiceData(Request $request, ?SupplierInvoice $invoice = null): array
    {
        $supplierId = $request->integer('supplier_id');

        return $request->validateForm([
            'supplier_id' => ['required', Rule::in(Supplier::pluck('id'))],
            'invoice_number' => ['required', 'string', 'max:100', Rule::unique('supplier_invoices')->where('supplier_id', $supplierId)->withoutTrashed()->ignore($invoice?->id)],
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'supply_order_id' => ['nullable', Rule::in(SupplyOrder::where('supplier_id', $supplierId)->pluck('id')), Rule::unique('supplier_invoices')->withoutTrashed()->ignore($invoice?->id)],
            'project_id' => ['nullable', Rule::in(Project::pluck('id'))],
            'account_id' => ['required', Rule::in($this->accounts()->pluck('id'))],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'subtotal' => 'required|numeric|gt:0|max:9999999999999',
            'tax_amount' => 'nullable|numeric|min:0|max:9999999999999',
            'notes' => 'nullable|string|max:1000',
        ], [
            'invoice_number.unique' => 'هذه الفاتورة مسجلة من قبل لنفس المورد',
            'supply_order_id.unique' => 'أمر التوريد له فاتورة مسجلة',
            'supply_order_id.in' => 'أمر التوريد لا يخص هذا المورد',
        ]);
    }
}
