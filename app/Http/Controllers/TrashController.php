<?php

namespace App\Http\Controllers;

use App\Models;
use App\Models\Finance;
use App\Services\AuditService;
use App\Services\Finance\FinanceDocumentService;
use App\Support\FinanceBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * سلة المحذوفات. المستندات المالية تُستعاد عبر FinanceDocumentService الذي يعيد ترحيل قيودها.
 * الأصول ليست هنا عمداً: حذفها يعكس أثرها.
 */
class TrashController extends Controller
{
    /** نوع => [الموديل، الاسم، عمود الاسم، صلاحية الحذف، السجل الأب إن وُجد] */
    private const TYPES = [
        'clients' => [Models\Client::class, 'العملاء', 'name', 'clients.delete', null],
        'projects' => [Models\Project::class, 'المشاريع', 'name', 'work.projects.delete', 'client'],
        'contracts' => [Models\Contract::class, 'العقود', 'subject', 'work.contracts.delete', 'client'],
        'tasks' => [Models\Task::class, 'المهام', 'name', 'work.tasks.delete', 'project'],
        'employees' => [Models\User::class, 'الموظفون', 'name', 'hr.employees.delete', null],
        'employee-documents' => [Models\EmployeeDocument::class, 'مستندات الموظفين', 'name', 'hr.employees.edit', 'employee'],
        'departments' => [Models\Department::class, 'الأقسام', 'name', 'hr.departments.delete', null],
        'designations' => [Models\Designation::class, 'المسميات الوظيفية', 'name', 'hr.designations.delete', null],
        'work-sites' => [Models\WorkSite::class, 'مواقع العمل', 'name', 'hr.employees.edit', null],
        'training' => [Models\TrainingCourse::class, 'الدورات التدريبية', 'title', 'hr.training.manage', null],
        'penalties' => [Models\Penalty::class, 'العقوبات', 'reason', 'hr.penalties.manage', 'user'],
        'kpis' => [Models\KPI::class, 'مؤشرات الأداء', 'name', 'kpis.delete', null],
        'branches' => [Models\Branch::class, 'الفروع', 'name', 'branches.delete', null],
        'warehouses' => [Models\Warehouse::class, 'المخازن', 'name', 'warehouses.main.delete', null],
        'items' => [Models\InventoryItem::class, 'الأصناف', 'name', 'warehouses.items.delete', 'warehouse'],
        'suppliers' => [Models\Supplier::class, 'الموردون', 'name', 'warehouses.suppliers.delete', null],
        'supplier-invoices' => [Finance\SupplierInvoice::class, 'فواتير الموردين', 'invoice_number', 'finance.supplier_invoices.delete', 'supplier'],
        'progress-claims' => [Finance\ProgressClaim::class, 'المستخلصات', 'number', 'finance.progress_claims.delete', 'project'],
        'liabilities' => [Finance\Liability::class, 'الالتزامات', 'description', 'finance.liabilities.delete', 'project'],
        'invoices' => [Finance\Invoice::class, 'الفواتير', 'invoice_number', 'finance.invoices.delete', 'client'],
        'payments' => [Finance\Payment::class, 'المقبوضات', 'payment_number', 'finance.payments.delete', 'invoice'],
        'expenses' => [Finance\Expense::class, 'المصروفات', 'expense_number', 'finance.expenses.delete', 'project'],
        'petty-cash' => [Finance\PettyCash::class, 'النثريات', 'expense_number', 'finance.petty_cash.delete', null],
        'custodies' => [Models\Custody::class, 'العهد', 'code', 'finance.custodies.delete', 'employee'],
        'budgets' => [Finance\Budget::class, 'الموازنات', 'label', 'finance.budgets.delete', 'project'],
        'cost-centers' => [Finance\CostCenter::class, 'مراكز التكلفة', 'name', 'finance.cost_centers.delete', null],
        'cash-transfers' => [Finance\CashTransfer::class, 'تحويلات الخزينة', 'label', 'finance.treasury.delete', null],
        'cheques' => [Finance\Cheque::class, 'الشيكات', 'number', 'finance.cheques.delete', null],
        'accounts' => [Finance\ChartOfAccount::class, 'دليل الحسابات', 'account_name', 'finance.chart_of_accounts.delete', 'parent'],
        'bank-instruments' => [Finance\BankInstrument::class, 'التسهيلات والضمانات والاعتمادات', 'number', 'finance.bank_instruments.delete', 'project'],
    ];

    private static function isFinance(array $type): bool
    {
        return str_starts_with($type[3], 'finance.');
    }

    /** المحذوف الذي يراه المستخدم: المستند المالي لمن يرى الأرقام، ومن فرعه إن كان مقصوراً عليه. */
    private function trashed(Request $request, array $type): Builder
    {
        return self::isFinance($type) ? FinanceBranch::limit($type[0]::onlyTrashed(), FinanceBranch::lockedTo($request->user())) : $type[0]::onlyTrashed();
    }

    private function allows(Request $request, array $type): bool
    {
        return $request->user()->can($type[3]) && ! (self::isFinance($type) && $request->user()->isMoneyBlind());
    }

    public function index(Request $request): InertiaResponse
    {
        $allowed = array_filter(self::TYPES, fn (array $t) => $this->allows($request, $t));
        $types = collect($allowed)->map(fn (array $t, string $key) => ['value' => $key, 'title' => $t[1], 'count' => $this->trashed($request, $t)->count()])->values();
        $type = $request->query('type');
        if (! isset($allowed[$type])) {
            $type = ($types->firstWhere('count', '>', 0) ?? $types->first())['value'] ?? null;
        }

        return Inertia::render('System/Trash', [
            'types' => $types,
            'type' => $type,
            'rows' => $type ? $this->trashed($request, $allowed[$type])->latest('deleted_at')
                ->paginate($this->perPage($request, 20))->withQueryString()
                ->through(fn ($row) => [
                    'id' => $row->getKey(),
                    'name' => $row->{$allowed[$type][2]} ?: "#{$row->getKey()}",
                    'deleted_at' => $row->deleted_at->format('Y-m-d H:i'),
                ]) : null,
        ]);
    }

    public function restore(Request $request, FinanceDocumentService $documents, string $type, int $id): RedirectResponse
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$model, $label, $nameColumn, , $parent] = self::TYPES[$type];
        abort_unless($this->allows($request, self::TYPES[$type]), 403);
        $row = $this->trashed($request, self::TYPES[$type])->findOrFail($id);

        if ($parent && $row->{$parent}()->onlyTrashed()->exists()) {
            $deleted = $row->{$parent}()->onlyTrashed()->first();

            return back()->with('error', 'السجل المرتبط به «'.($deleted->name ?? $deleted->account_name ?? $deleted->invoice_number).'» محذوف، استعده أولاً');
        }
        self::isFinance(self::TYPES[$type]) ? $documents->restore($row) : $row->restore();
        AuditService::log($model, $id, 'restored', null, null, "استعادة من سلة المحذوفات ({$label}): {$row->{$nameColumn}}");

        return back()->with('success', 'تمت الاستعادة');
    }
}
