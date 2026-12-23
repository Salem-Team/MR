<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Finance\Budget;
use App\Models\Finance\ChartOfAccount;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BudgetController extends Controller
{
    use AuthorizesCrud;

    /** الموازنة مقابل الفعلي والانحراف. */
    public function index(Request $request): InertiaResponse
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
        $rows = Budget::query()
            ->with(['project', 'account'])
            ->where('year', $filters['year'])
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($period, fn ($q) => $period === 'yearly' ? $q->whereNull('quarter') : $q->where('quarter', (int) $period))
            ->orderBy('type')->orderBy('quarter')->orderBy('id')
            ->get()
            ->map(function (Budget $b) {
                $actual = $b->actual();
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
                    'amount' => $b->amount,
                    'actual' => $actual,
                    'variance' => $variance,
                    'percent' => $b->amount > 0 ? round($variance / $b->amount * 100, 1) : null,
                    // في المبيعات الزيادة جيدة، وفي غيرها تجاوز
                    'adverse' => $b->type === 'sales' ? $variance < 0 : $variance > 0,
                    'project_budget' => isset($b->project?->budget['total']) ? (float) $b->project->budget['total'] : null,
                    'variance_reason' => $b->variance_reason,
                ];
            });

        return Inertia::render('Finance/Budgets/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'types' => Budget::TYPES,
            'can' => $this->crudCan($request, [
                'create' => 'finance.budgets.create',
                'edit' => 'finance.budgets.edit',
                'delete' => 'finance.budgets.delete',
            ]),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Budget $budget): InertiaResponse
    {
        return $this->form($request, $budget);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Budget::create($data);

        return redirect()->route('finance.budgets.index', ['year' => $data['year']])->with('success', 'تم إنشاء الموازنة بنجاح');
    }

    public function update(Request $request, Budget $budget): RedirectResponse
    {
        $data = $this->validated($request, $budget);
        $budget->update($data);

        return redirect()->route('finance.budgets.index', ['year' => $data['year']])->with('success', 'تم تحديث الموازنة بنجاح');
    }

    public function destroy(Request $request, Budget $budget): RedirectResponse
    {
        abort_if($request->user()->isMoneyBlind(), 403);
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
        $data['project_id'] = $type === 'stores' ? null : ($data['project_id'] ?? null);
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
