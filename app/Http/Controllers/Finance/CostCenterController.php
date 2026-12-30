<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Branch;
use App\Models\Finance\CostCenter;
use App\Models\Finance\JournalEntry;
use App\Support\FinanceBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CostCenterController extends Controller
{
    use AuthorizesCrud;

    public function index(Request $request): InertiaResponse
    {
        $search = (string) $request->get('search', '');
        $centers = CostCenter::with('branch:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Finance/CostCenters/Index', [
            'centers' => $centers,
            'filters' => $request->only(['search']),
            'can' => $this->crudCan($request, [
                'create' => 'finance.cost_centers.create',
                'edit' => 'finance.cost_centers.edit',
                'delete' => 'finance.cost_centers.delete',
            ]),
        ]);
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Finance/CostCenters/Form', ['center' => null, 'branches' => Branch::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        CostCenter::create($this->validated($request));

        return redirect()->route('finance.cost-centers.index')->with('success', 'تم إنشاء مركز التكلفة بنجاح');
    }

    public function edit(CostCenter $costCenter): InertiaResponse
    {
        return Inertia::render('Finance/CostCenters/Form', [
            'center' => $costCenter->only(['id', 'code', 'name', 'project_id', 'branch_id', 'is_active', ...CostCenter::LISTS]),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, CostCenter $costCenter): RedirectResponse
    {
        $data = $this->validated($request, $costCenter);
        // كود واسم وفرع مركز المشروع تتبع المشروع
        $costCenter->update($costCenter->project_id ? collect($data)->except(['code', 'name', 'branch_id'])->all() : $data);

        return redirect()->route('finance.cost-centers.index')->with('success', 'تم تحديث مركز التكلفة بنجاح');
    }

    public function destroy(CostCenter $costCenter): RedirectResponse
    {
        if ($costCenter->project_id || $costCenter->isUsed()) {
            return back()->withErrors(['error' => 'لا يمكن حذف مركز مرتبط بمشروع أو مستخدم في حركات. يمكنك إيقافه بدلاً من ذلك.']);
        }
        $costCenter->delete();

        return redirect()->route('finance.cost-centers.index')->with('success', 'تم حذف مركز التكلفة بنجاح');
    }

    /** تقرير مراكز التكلفة من بنود القيود المرحلة. */
    public function report(Request $request): InertiaResponse
    {
        $filters = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'center' => 'nullable|string',
        ]);

        // JournalEntry يقيّد بالمستأجر، والبنود تُقرأ من خلاله
        $lines = fn () => JournalEntry::query()->withoutClosing()
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('a.account_type', ['revenue', 'expenses'])
            ->when(FinanceBranch::current($request), fn ($q, $id) => $q->where('l.branch_id', $id))
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('journal_entries.entry_date', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('journal_entries.entry_date', '<=', $d));

        $totals = $lines()->toBase()
            ->selectRaw("l.cost_center_id,
                SUM(CASE WHEN a.account_type = 'revenue' THEN l.credit_amount - l.debit_amount ELSE 0 END) as revenue,
                SUM(CASE WHEN a.account_type = 'expenses' THEN l.debit_amount - l.credit_amount ELSE 0 END) as expense")
            ->groupBy('l.cost_center_id')
            ->get();

        $centers = CostCenter::whereIn('id', $totals->pluck('cost_center_id')->filter())->get()->keyBy('id');

        $rows = $totals->map(fn ($r) => [
            'key' => $r->cost_center_id ? (string) $r->cost_center_id : 'none',
            'code' => $centers->get($r->cost_center_id)?->code ?? '',
            'name' => $centers->get($r->cost_center_id)?->name ?? 'غير محدد',
            'revenue' => round((float) $r->revenue, 2),
            'expense' => round((float) $r->expense, 2),
            'net' => round((float) $r->revenue - (float) $r->expense, 2),
        ])->sortBy('name')->values();

        $selected = $filters['center'] ?? null;
        $details = $selected === null ? collect() : $lines()->toBase()
            ->when($selected === 'none', fn ($q) => $q->whereNull('l.cost_center_id'), fn ($q) => $q->where('l.cost_center_id', (int) $selected))
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.id')
            ->get([
                'l.id', 'journal_entries.id as entry_id', 'journal_entries.entry_date', 'journal_entries.entry_number',
                'a.account_code', 'a.account_name', 'l.description', 'l.debit_amount', 'l.credit_amount',
            ])
            ->map(fn ($l) => [
                'id' => $l->id,
                'entry_id' => $l->entry_id,
                'date' => substr((string) $l->entry_date, 0, 10),
                'entry_number' => $l->entry_number,
                'account' => $l->account_code.' - '.$l->account_name,
                'description' => $l->description,
                'debit' => (float) $l->debit_amount,
                'credit' => (float) $l->credit_amount,
            ]);
        $methods = JournalEntry::paymentMethodLabels($details->pluck('entry_id'));
        $details = $details->map(fn ($d) => $d + ['payment_method' => $methods[$d['entry_id']] ?? null]);

        return Inertia::render('Finance/Reports/CostCenters', [
            'rows' => $rows,
            'details' => $details,
            'filters' => $filters,
        ]);
    }

    private function validated(Request $request, ?CostCenter $center = null): array
    {
        $isProject = (bool) $center?->project_id;

        $data = $request->validate([
            ...collect(CostCenter::LISTS)->mapWithKeys(fn ($list) => [
                $list => 'sometimes|nullable|array',
                "{$list}.*" => 'nullable|string|max:255',
            ])->all(),
            'code' => $isProject ? 'nullable' : [
                'required', 'string', 'max:50',
                Rule::unique('cost_centers', 'code')->ignore($center?->id)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('tenant_id', $center?->tenant_id ?? $request->user()?->tenant_id)),
            ],
            'name' => $isProject ? 'nullable' : 'required|string|max:255',
            'branch_id' => ['nullable', Rule::in(Branch::pluck('id'))],
            'is_active' => 'required|boolean',
        ], [
            'code.required' => 'كود المركز مطلوب',
            'code.unique' => 'الكود مستخدم في مركز آخر',
            'name.required' => 'اسم المركز مطلوب',
        ]);

        foreach (CostCenter::LISTS as $list) {
            if (array_key_exists($list, $data)) {
                $data[$list] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $data[$list] ?? []), 'strlen'));
            }
        }

        return $data;
    }
}
