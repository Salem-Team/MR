<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Models\Finance\BankAccount;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Liability;
use App\Models\Finance\LiabilityPayment;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Services\Finance\BankAccountChoice;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class LiabilityController extends Controller
{
    use ExportsTable;

    public const STATUSES = ['open' => 'قائم', 'overdue' => 'متأخر', 'upcoming' => 'لم يحل موعده', 'paid' => 'مسدد'];

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request): InertiaResponse
    {
        $rows = $this->rows($request);

        return Inertia::render('Finance/Liabilities/Index', [
            'rows' => $rows,
            'totals' => ['amount' => round($rows->sum('amount'), 2), 'remaining' => round($rows->sum('remaining'), 2), 'overdue' => round($rows->where('status', 'overdue')->sum('remaining'), 2)],
            'filters' => $request->only(['type', 'party', 'status', 'from', 'to']),
            'types' => Liability::TYPES,
            'statuses' => self::STATUSES,
            'accounts' => $this->accounts()->get(['id', 'account_code', 'account_name', 'account_type']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::where('is_active', true)->whereNull('project_id')->orderBy('code')->get(['id', 'code', 'name']),
            'moneyAccounts' => BankAccountChoice::moneyOptions(),
            'methods' => array_keys(SupplierPayment::METHODS),
        ]);
    }

    public function export(Request $request)
    {
        return $this->exportTable($request, 'الالتزامات المالية', 'liabilities',
            ['النوع', 'الجهة', 'البيان', 'المشروع / المركز', 'تاريخ الالتزام', 'الاستحقاق', 'المبلغ', 'المسدد', 'المتبقي', 'الحالة'],
            $this->rows($request)->map(fn ($r) => [$r['type_label'], $r['party'], $r['description'], $r['project'] ?? $r['cost_center'], $r['issue_date'], $r['due_date'], $r['amount'], $r['paid'], $r['remaining'], $r['status_label']]));
    }

    private function rows(Request $request): Collection
    {
        $f = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(Liability::TYPES))], 'party' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))], 'from' => 'nullable|date', 'to' => 'nullable|date',
        ]);
        $today = now()->toDateString();

        // shortcut: القائمة كاملة بلا صفحات لأن الحالة محسوبة؛ تُقسَّم لصفحات لو تعدت بضعة آلاف
        return Liability::with(['payments.bankAccount:id,account_name', 'project:id,name', 'costCenter:id,name'])
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($f['party'] ?? null, fn ($q, $p) => $q->where('party', 'like', "%{$p}%"))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('due_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('due_date', '<=', $d))
            ->orderBy('due_date')->orderBy('id')->get()
            ->map(function (Liability $l) use ($today) {
                $paid = round($l->payments->sum('amount'), 2);
                $remaining = round($l->amount - $paid, 2);
                $status = $remaining <= 0 ? 'paid' : ($l->due_date->toDateString() < $today ? 'overdue' : 'upcoming');

                return $l->only(['id', 'type', 'party', 'description', 'amount', 'account_id', 'offset_account_id', 'project_id', 'cost_center_id', 'notes']) + [
                    'issue_date' => $l->issue_date->toDateString(), 'due_date' => $l->due_date->toDateString(), 'type_label' => Liability::TYPES[$l->type],
                    'project' => $l->project?->name, 'cost_center' => $l->costCenter?->name, 'paid' => $paid, 'remaining' => $remaining, 'status' => $status, 'status_label' => self::STATUSES[$status],
                    'payments' => $l->payments->map(fn ($p) => $p->only(['id', 'amount', 'payment_method']) + ['date' => $p->payment_date->toDateString(), 'account' => $p->bankAccount?->account_name]),
                ];
            })
            ->when($f['status'] ?? null, fn ($rows, $s) => $rows->filter(fn ($r) => $s === 'open' ? $r['remaining'] > 0 : $r['status'] === $s))
            ->values();
    }

    private function accounts()
    {
        return ChartOfAccount::query()->forFinanceContext()->active()->postable()->whereIn('account_type', ['liabilities', 'expenses', 'assets'])->orderBy('account_code');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $count = (int) ($request->validate(['installments' => 'nullable|integer|between:1,120'])['installments'] ?? 1);

        DB::transaction(function () use ($data, $count, $request) {
            for ($i = 0; $i < $count; $i++) { // أقساط شهرية بنفس المبلغ، كل قسط باستحقاقه
                $this->documents->saveLiability(new Liability([
                    ...$data, 'due_date' => Carbon::parse($data['due_date'])->addMonthsNoOverflow($i)->toDateString(),
                    'description' => $data['description'].($count > 1 ? ' - قسط '.($i + 1)." من {$count}" : ''), 'created_by' => $request->user()->id,
                ]));
            }
        });

        return back()->with('success', 'تم تسجيل الالتزام');
    }

    public function update(Request $request, Liability $liability): RedirectResponse
    {
        $this->documents->saveLiability($liability->fill($this->validated($request)));

        return back()->with('success', 'تم تحديث الالتزام');
    }

    private function validated(Request $request): array
    {
        $ids = $this->accounts()->pluck('id');
        // حساب الالتزام يُقفل بالسداد، فلا يكون خزينة ولا بنكاً
        $money = BankAccount::query()->pluck('account_id')->merge($this->accounts()->where('account_type', 'assets')
            ->where(fn ($q) => $q->where('account_code', 'like', '1100%')->orWhere('account_code', 'like', '1000%'))->pluck('id'));
        // التزام على حساب خصوم بلا قيد إثبات يصبح رصيده مديناً عند السداد
        $needsOffset = ! $request->boolean('already_booked') && $this->accounts()->whereKey((int) $request->input('account_id'))->value('account_type') === 'liabilities';

        $data = $request->validateForm([
            'type' => ['required', Rule::in(array_keys(Liability::TYPES))],
            'party' => 'required|string|max:255',
            'description' => 'required|string|max:200',
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'account_id' => ['required', Rule::in($ids), Rule::notIn($money)],
            'offset_account_id' => [Rule::requiredIf($needsOffset), 'nullable', 'different:account_id', Rule::in($ids)],
            'already_booked' => 'sometimes|boolean',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
            'project_id' => ['nullable', Rule::in(Project::pluck('id'))],
            'cost_center_id' => ['nullable', 'prohibits:project_id', Rule::in(CostCenter::where('is_active', true)->pluck('id'))],
            'notes' => 'nullable|string|max:1000',
        ], [
            'account_id.not_in' => 'حساب الالتزام لا يكون خزينة ولا بنكاً',
            'offset_account_id.required' => 'اختر الحساب المقابل لإثبات الالتزام، أو علّم أنه مسجل بالدفاتر من قبل',
            'offset_account_id.different' => 'الحساب المقابل لازم يختلف عن حساب الالتزام',
            'cost_center_id.prohibits' => 'المشروع له مركز تكلفة خاص به: اختر المشروع أو المركز، لا الاثنين',
        ]);
        unset($data['already_booked']);

        return $data;
    }

    public function pay(Request $request, Liability $liability): RedirectResponse
    {
        $method = $request->input('payment_method');
        $data = $request->validateForm([
            'amount' => 'required|numeric|gt:0',
            'payment_date' => 'required|date',
            'payment_method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'bank_account_id' => ['nullable', Rule::requiredIf($method !== 'cash'), Rule::in(BankAccountChoice::linked(null, $method === 'cash' ? 'cash' : 'bank')->pluck('id'))],
        ]);
        $this->documents->payLiability($liability, $data);

        return back()->with('success', 'تم تسجيل السداد');
    }

    public function destroyPayment(LiabilityPayment $payment): RedirectResponse
    {
        $this->documents->deleteLiabilityPayment($payment);

        return back()->with('success', 'تم حذف السداد وعكس قيده');
    }

    public function destroy(Liability $liability): RedirectResponse
    {
        $this->documents->deleteLiability($liability);

        return back()->with('success', 'تم حذف الالتزام');
    }
}
