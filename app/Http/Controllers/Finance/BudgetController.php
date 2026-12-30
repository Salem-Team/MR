<?php

namespace App\Http\Controllers\Finance;

use App\Exports\SimpleTableExport;
use App\Http\Controllers\Concerns\ImportsFinanceSheet;
use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Custody;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Project;
use App\Models\User;
use App\Support\FinanceBranch;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;

class BudgetController extends Controller
{
    use AuthorizesCrud, ImportsFinanceSheet;

    private const SHEET = ['النوع', 'السنة', 'الربع', 'المشروع', 'رقم الحساب', 'المبلغ', 'سبب الانحراف'];

    /** الموازنة مقابل الفعلي والانحراف. */
    public function index(Request $request): InertiaResponse
    {
        [$filters, $rows] = $this->rows($request);

        return Inertia::render('Finance/Budgets/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'types' => Budget::TYPES,
            'can' => $this->crudCan($request, [
                'create' => 'finance.budgets.create',
                'edit' => 'finance.budgets.edit',
                'delete' => 'finance.budgets.delete',
            ]) + ['approve' => (bool) $request->user()?->can('finance.budgets.approve')],
        ]);
    }

    /** البنود المكوِّنة لفعلي الموازنة. */
    public function show(Request $request, Budget $budget): InertiaResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $this->ensureInBranch($request, $budget);
        $budget->load(['project', 'account', 'approver:id,name']);
        $user = $request->user();
        $branchId = FinanceBranch::current($request);

        $lines = $budget->actualLines($branchId)->map(fn ($l) => [
            'entry_id' => $l->entry_id,
            'entry_number' => $l->entry_number,
            'date' => substr((string) $l->entry_date, 0, 10),
            'description' => $l->line_description,
            'account' => $l->account_code.' - '.$l->account_name,
            'amount' => $l->net,
            'entry_url' => $user->can('finance.journal_entries.view') ? "/finance/journal-entries/{$l->entry_id}" : null,
            'source_url' => $this->sourceUrl($user, $l->source_type, $l->source_id),
        ]);

        return Inertia::render('Finance/Budgets/Show', [
            'budget' => $this->row($budget, $branchId) + ['year' => $budget->year, 'approver_name' => $budget->approver?->name, 'approved_at' => $budget->approved_at?->toDateString()],
            'lines' => $lines,
        ]);
    }

    public function approve(Request $request, Budget $budget): RedirectResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $this->ensureInBranch($request, $budget);
        $budget->forceFill(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()])->save();

        return back()->with('success', 'تم اعتماد الموازنة');
    }

    public function export(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $format = $request->validate(['format' => 'nullable|in:xlsx,pdf'])['format'] ?? 'xlsx';
        [$filters, $rows] = $this->rows($request);

        $columns = ['النوع', 'البند', 'الفترة', 'الحالة', 'الموازنة', 'الفعلي', 'الانحراف', 'النسبة %', 'سبب الانحراف'];
        $data = $rows->map(fn (array $r) => [
            $r['type_label'], $r['target'], $r['quarter'] ? "الربع {$r['quarter']}" : 'سنوية', $r['status_label'],
            $r['amount'], $r['actual'], $r['variance'], $r['percent'], $r['variance_reason'],
        ])->all();
        $title = "الموازنة مقابل الفعلي {$filters['year']}";
        $name = "budgets_{$filters['year']}.{$format}";

        if ($format === 'xlsx') {
            return Excel::download(new SimpleTableExport($columns, $data, 'الموازنات'), $name);
        }

        return PdfExportHelper::generatePdf('exports.table-pdf', [
            'title' => $title, 'columns' => $columns, 'rows' => $data, 'filters' => ['السنة' => $filters['year']],
        ], 'a4', 'landscape')->download($name);
    }

    /** @return array{0: array<string, mixed>, 1: \Illuminate\Support\Collection} */
    private function rows(Request $request): array
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $filters = $request->validate([
            'year' => 'nullable|integer|between:2000,2100',
            'period' => ['nullable', Rule::in(['yearly', '1', '2', '3', '4'])],
            'type' => ['nullable', Rule::in(array_keys(Budget::TYPES))],
        ]);
        $filters['year'] = (int) ($filters['year'] ?? now()->year);
        $period = $filters['period'] ?? null;

        // shortcut: استعلام فعلي لكل موازنة؛ يُجمَّع في استعلام واحد إذا صارت بالمئات
        $branchId = FinanceBranch::current($request);
        $rows = $this->visibleInBranch($request, $branchId)
            ->with(['project', 'account'])
            ->where('year', $filters['year'])
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($period, fn ($q) => $period === 'yearly' ? $q->whereNull('quarter') : $q->where('quarter', (int) $period))
            ->orderBy('type')->orderBy('quarter')->orderBy('id')
            ->get()
            ->map(fn (Budget $b) => $this->row($b, $branchId));

        return [$filters, $rows];
    }

    /**
     * موازنة المشروع تتبع فرع مشروعها. ما لا فرع له (بلا مشروع أو مشروعه بلا فرع) لا يراه المقصور على فرع.
     */
    private function visibleInBranch(Request $request, ?int $branchId): Builder
    {
        $locked = FinanceBranch::lockedTo($request->user());

        return Budget::query()->when($branchId, fn ($q) => $q->where(fn ($w) => $w
            ->whereHas('project', fn ($p) => $p->where('branch_id', $branchId))
            ->when(! $locked, fn ($w) => $w->orWhereNull('project_id')
                ->orWhereHas('project', fn ($p) => $p->whereNull('branch_id')))));
    }

    private function ensureInBranch(Request $request, Budget $budget): void
    {
        $locked = FinanceBranch::lockedTo($request->user());
        abort_if($locked && ! $this->visibleInBranch($request, $locked)->whereKey($budget->id)->exists(), 404);
    }

    private function row(Budget $b, ?int $branchId = null): array
    {
        $actual = $b->actual($branchId);
        $variance = round($actual - $b->amount, 2);

        return [
            'id' => $b->id,
            'type' => $b->type,
            'type_label' => Budget::TYPES[$b->type],
            'quarter' => $b->quarter,
            'target' => implode(' — ', array_filter([
                $b->project?->name,
                $b->account ? $b->account->account_code.' - '.$b->account->account_name : null,
            ])),
            'status' => $b->status,
            'status_label' => Budget::STATUSES[$b->status] ?? $b->status,
            'amount' => $b->amount,
            'actual' => $actual,
            'variance' => $variance,
            'percent' => $b->amount > 0 ? round($variance / $b->amount * 100, 1) : null,
            // في المبيعات الزيادة جيدة، وفي غيرها تجاوز
            'adverse' => $b->type === 'sales' ? $variance < 0 : $variance > 0,
            'project_budget' => isset($b->project?->budget['total']) ? (float) $b->project->budget['total'] : null,
            'variance_reason' => $b->variance_reason,
        ];
    }

    /** رابط المستند المصدر إن وُجدت له صفحة وصلاحية. */
    private function sourceUrl(User $user, ?string $type, ?int $id): ?string
    {
        [$permission, $path] = match ($type) {
            'expense', 'expense_payment' => ['finance.expenses.view', '/finance/expenses/'],
            'invoice' => ['finance.invoices.view', '/finance/invoices/'],
            'payment' => ['finance.payments.view', '/finance/payments/'],
            'salary' => ['hr.salaries.view', '/hr/salaries/'],
            'petty_cash' => ['finance.petty_cash.view', '/finance/petty-cash/'],
            Custody::class => ['finance.custodies.view', '/custodies/'],
            default => [null, null],
        };

        return $permission && $id && $user->can($permission) ? $path.$id : null;
    }

    public function create(Request $request): InertiaResponse
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Budget $budget): InertiaResponse
    {
        $this->ensureInBranch($request, $budget);

        return $this->form($request, $budget);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Budget::create($data);

        return redirect()->route('finance.budgets.index', ['year' => $data['year']])->with('success', 'تم إنشاء الموازنة بنجاح');
    }

    public function importTemplate()
    {
        return $this->sheetTemplate(self::SHEET, [[Budget::TYPES['salaries'], now()->year, '', '', '', 100000, '']], 'الموازنات', 'budgets-template');
    }

    /** المستوردة مسودات تنتظر الاعتماد كالمُدخلة يدوياً. */
    public function import(Request $request)
    {
        abort_if($request->user()->isMoneyBlind(), 403);

        return $this->importSheet($request, count(self::SHEET), fn (array $lines, array &$errors) => $this->eachRow($lines, $errors, function (array $r) use ($request) {
            [$type, $year, $quarter, $project, $account, $amount, $reason] = $r;
            Budget::create($this->validated($this->sheetRowRequest($request, [
                'type' => $this->sheetKey(Budget::TYPES, $type),
                'year' => $year,
                'quarter' => $quarter,
                'project_id' => $this->sheetId(Project::query(), ['code', 'name'], $project, 'المشروع'),
                // الموازنة تقبل الحساب العام: فعليها يجمع ما تحته
                'account_id' => $this->sheetId(ChartOfAccount::query()->where('account_type', 'expenses'), ['account_code'], $account, 'حساب المصروف'),
                'amount' => $this->sheetNumber($amount),
                'variance_reason' => $reason === null ? null : (string) $reason,
            ])));
        }), self::SHEET);
    }

    public function update(Request $request, Budget $budget): RedirectResponse
    {
        $this->ensureInBranch($request, $budget);
        $data = $this->validated($request, $budget);
        $budget->update($data);

        return redirect()->route('finance.budgets.index', ['year' => $data['year']])->with('success', 'تم تحديث الموازنة بنجاح');
    }

    public function destroy(Request $request, Budget $budget): RedirectResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $this->ensureInBranch($request, $budget);
        $budget->delete();

        return back()->with('success', 'تم حذف الموازنة بنجاح');
    }

    private function form(Request $request, ?Budget $budget): InertiaResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);

        return Inertia::render('Finance/Budgets/Form', [
            'budget' => $budget?->only(['id', 'type', 'year', 'quarter', 'project_id', 'account_id', 'amount', 'variance_reason']),
            'types' => Budget::TYPES,
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'code', 'budget']),
            'accounts' => ChartOfAccount::query()->where('account_type', 'expenses')->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
        ]);
    }

    private function validated(Request $request, ?Budget $budget = null): array
    {
        abort_if($request->user()->isMoneyBlind(), 403);
        $type = $request->input('type');

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Budget::TYPES))],
            'year' => 'required|integer|between:2000,2100',
            'quarter' => 'nullable|integer|between:1,4',
            // القواميس من الموديلات حتى يبقى القيد داخل المستأجر
            'project_id' => [Rule::requiredIf($type === 'project'), 'nullable', Rule::in(Project::query()->pluck('id'))],
            'account_id' => [
                Rule::requiredIf($type === 'expense'), 'nullable',
                Rule::in(ChartOfAccount::query()->where('account_type', 'expenses')->pluck('id')),
            ],
            'amount' => 'required|numeric|min:0|max:9999999999999',
            'variance_reason' => 'nullable|string|max:2000',
        ], [
            'project_id.required' => 'اختر المشروع',
            'account_id.required' => 'اختر بند المصروف',
            'amount.required' => 'مبلغ الموازنة مطلوب',
        ]);

        // حقول لا تخص النوع تُفرَّغ حتى لا تضيّق الفعلي بالخطأ
        $data['project_id'] = in_array($type, ['stores', 'training'], true) ? null : ($data['project_id'] ?? null);
        $data['account_id'] = in_array($type, ['project', 'expense'], true) ? ($data['account_id'] ?? null) : null;
        $data['quarter'] ??= null;

        $duplicate = Budget::query()
            ->where(collect($data)->only(['type', 'year', 'quarter', 'project_id', 'account_id'])->all())
            ->when($budget, fn ($q) => $q->whereKeyNot($budget->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['amount' => 'توجد موازنة لنفس البند والفترة']);
        }

        return $data;
    }
}
