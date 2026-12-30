<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Models\Finance\BankAccount;
use App\Models\Finance\CashTransfer;
use App\Models\Finance\JournalEntryLine;
use App\Services\Finance\BankAccountChoice;
use App\Services\Finance\FinanceDocumentService;
use App\Support\FinanceBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** حركة النقدية: أرصدة الخزائن والبنوك وحركتها من القيود، والتحويلات بينها. */
class TreasuryController extends Controller
{
    use ExportsTable;

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request): InertiaResponse
    {
        [$from, $to, $selected] = $this->filters($request);
        // الطرف الآخر قد يكون خزينة فرع آخر
        $anyBranch = fn ($q) => $q->withoutGlobalScope('finance_branch')->select('id', 'account_name', 'kind');

        return Inertia::render('Finance/Treasury/Index', [
            'accounts' => $this->balances($from, $to),
            'movements' => $this->movements($from, $to, $selected),
            'transfers' => FinanceBranch::limit(CashTransfer::with(['from' => $anyBranch, 'to' => $anyBranch]), FinanceBranch::current($request))->whereDate('transfer_date', '>=', $from)->whereDate('transfer_date', '<=', $to)
                ->latest('transfer_date')->latest('id')->get()->map(fn (CashTransfer $t) => [
                    'id' => $t->id, 'date' => $t->transfer_date->toDateString(), 'type' => $t->type_label, 'amount' => $t->amount, 'reference' => $t->reference, 'notes' => $t->notes,
                    'from' => $t->from?->account_name ?? 'النقدية الرئيسية', 'to' => $t->to?->account_name ?? 'النقدية الرئيسية',
                ]),
            'moneyAccounts' => BankAccountChoice::moneyOptions(),
            'projects' => \App\Models\Project::orderBy('name')->get(['id', 'name']),
            'costCenters' => \App\Models\Finance\CostCenter::options(),
            'filters' => ['from' => $from, 'to' => $to, 'account' => $selected],
        ]);
    }

    public function export(Request $request)
    {
        [$from, $to, $selected] = $this->filters($request);
        $period = ['من' => $from, 'إلى' => $to];
        if ($request->input('report') === 'movements') {
            return $this->exportTable($request, 'حركة الخزائن والبنوك', 'cash_movements', ['التاريخ', 'الحساب', 'رقم القيد', 'البيان', 'وارد', 'منصرف'],
                $this->movements($from, $to, $selected)->map(fn ($m) => [$m['date'], $m['account'], $m['entry_number'], $m['description'], $m['in'], $m['out']]), $period);
        }

        return $this->exportTable($request, 'أرصدة الخزائن والبنوك', 'cash_balances', ['الحساب', 'النوع', 'الفرع', 'رصيد أول المدة', 'وارد', 'منصرف', 'رصيد آخر المدة'],
            $this->balances($from, $to)->map(fn ($a) => [$a['name'], $a['kind_label'], $a['branch'], $a['opening'], $a['in'], $a['out'], $a['closing']]), $period);
    }

    /** @return array{0: string, 1: string, 2: ?int} */
    private function filters(Request $request): array
    {
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'account' => 'nullable|integer'], ['to.after_or_equal' => 'تاريخ النهاية قبل تاريخ البداية']);
        $to = Carbon::parse($f['to'] ?? now())->toDateString();

        return [Carbon::parse($f['from'] ?? $to)->toDateString(), $to, isset($f['account']) ? (int) $f['account'] : null];
    }

    /** حسابات الدليل التي وراء الخزائن والبنوك، والنقدية الرئيسية إن لم تُربط بخزينة. */
    private function ledger(): Collection
    {
        $branchId = FinanceBranch::current(request());
        $rows = BankAccount::with(['account', 'branch:id,name'])->whereNotNull('account_id')->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->where('status', '!=', 'closed')
            ->whereHas('account', fn ($q) => $q->forFinanceContext())->orderBy('kind')->orderBy('account_name')->get()
            ->groupBy('account_id')->map(fn ($banks) => [
                'account' => $banks[0]->account, 'name' => $banks->pluck('account_name')->implode(' + '), 'kind' => $banks[0]->kind, 'branch' => $banks[0]->branch?->name, 'currency' => 'EGP', // من القيود، والدفاتر بالجنيه
                // نفس قاعدة رصيد البنك: افتتاحي البنك يُحسب فقط إن لم يُسجل افتتاحي على الحساب
                'opening' => (float) $banks[0]->account->opening_balance ?: ($banks->count() === 1 ? (float) $banks[0]->opening_balance : 0.0),
            ])->values();
        $main = $this->documents->mainCash();

        return $main && ! $branchId && ! $rows->contains(fn ($r) => $r['account']->is($main))
            ? $rows->prepend(['account' => $main, 'name' => 'النقدية الرئيسية', 'kind' => 'cash', 'branch' => null, 'currency' => 'EGP', 'opening' => (float) $main->opening_balance]) : $rows;
    }

    private function balances(string $from, string $to): Collection
    {
        $ledger = $this->ledger();
        $sums = fn (\Closure $dates) => JournalEntryLine::whereIn('account_id', $ledger->pluck('account.id'))
            ->whereHas('journalEntry', fn ($q) => $dates($q->where('status', 'posted')))
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit_amount) as d, SUM(credit_amount) as c')->toBase()->get()->keyBy('account_id');
        $before = $sums(fn ($q) => $q->whereDate('entry_date', '<', $from));
        $during = $sums(fn ($q) => $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to));

        return $ledger->map(function ($r) use ($before, $during) {
            $id = $r['account']->id;
            $opening = round($r['opening'] + (float) ($before[$id]->d ?? 0) - (float) ($before[$id]->c ?? 0), 2);
            [$in, $out] = [round((float) ($during[$id]->d ?? 0), 2), round((float) ($during[$id]->c ?? 0), 2)];

            return [
                'account_id' => $id, 'name' => $r['name'], 'kind' => $r['kind'], 'kind_label' => $r['kind'] === 'cash' ? 'خزينة' : 'بنك', 'branch' => $r['branch'], 'currency' => $r['currency'],
                'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => round($opening + $in - $out, 2),
            ];
        });
    }

    private function movements(string $from, string $to, ?int $selected): Collection
    {
        $names = $this->ledger()->pluck('name', 'account.id');

        return JournalEntryLine::with('journalEntry:id,entry_number,entry_date')
            ->whereIn('account_id', $selected ? $names->keys()->intersect([$selected]) : $names->keys())
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))
            ->get()->sortBy(fn ($l) => [Carbon::parse($l->journalEntry->entry_date)->toDateString(), $l->id])
            ->map(fn ($l) => [
                'id' => $l->id, 'date' => Carbon::parse($l->journalEntry->entry_date)->toDateString(), 'account' => $names[$l->account_id], 'entry_id' => $l->journalEntry->id,
                'entry_number' => $l->journalEntry->entry_number, 'description' => $l->description, 'in' => (float) $l->debit_amount, 'out' => (float) $l->credit_amount,
            ])->values();
    }

    public function transfer(Request $request): RedirectResponse
    {
        $ids = BankAccountChoice::linked(null, null)->pluck('id');
        $this->documents->transfer($request->validateForm([
            'from_bank_account_id' => ['nullable', Rule::in($ids)],
            'to_bank_account_id' => ['nullable', Rule::in($ids)],
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'transfer_date' => 'required|date',
            'reference' => 'nullable|string|max:100',
            'project_id' => ['nullable', Rule::in(\App\Models\Project::pluck('id'))],
            'cost_center_id' => ['nullable', \App\Models\Finance\CostCenter::existsRule()],
            'notes' => 'nullable|string|max:1000',
        ]));

        return back()->with('success', 'تم تسجيل الحركة');
    }

    public function destroyTransfer(CashTransfer $transfer): RedirectResponse
    {
        $this->documents->deleteTransfer($transfer);

        return back()->with('success', 'تم حذف الحركة وعكس قيدها');
    }
}
