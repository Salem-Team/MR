<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Models\Client;
use App\Models\Finance\ChartOfAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\CostCenter;
use App\Models\Finance\Invoice;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\Finance\BankAccountChoice;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ChequeController extends Controller
{
    use ExportsTable;

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request): InertiaResponse
    {
        $open = fn (string $direction, array $statuses) => (float) Cheque::where('direction', $direction)->whereIn('status', $statuses)->sum('amount');

        return Inertia::render('Finance/Cheques/Index', [
            'board' => $request->get('view') === 'board' ? $this->board($request) : null,
            'cheques' => $this->query($request)->paginate($this->perPage($request))->withQueryString()->through(fn (Cheque $c) => $this->row($c)),
            'directions' => Cheque::DIRECTIONS,
            'statuses' => Cheque::STATUSES,
            'next' => Cheque::NEXT,
            'filters' => $request->only(['direction', 'status', 'due_to', 'view']),
            'totals' => ['incoming' => $open('incoming', ['in_hand', 'deposited']), 'outgoing' => $open('outgoing', ['issued'])],
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'invoices' => Invoice::whereIn('status', ['sent', 'partially_paid', 'overdue'])->latest('id')->get(['id', 'invoice_number', 'client_id', 'total']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'accounts' => ChartOfAccount::query()->forFinanceContext()->active()->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
            'banks' => BankAccountChoice::options(),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::options(),
        ]);
    }

    public function export(Request $request)
    {
        return $this->exportTable($request, 'الشيكات', 'cheques', ['النوع', 'رقم الشيك', 'الطرف', 'البنك', 'المبلغ', 'التحرير', 'الاستحقاق', 'الحالة', 'تاريخ التحصيل/الصرف'],
            $this->query($request)->get()->map(fn ($c) => $this->row($c))
                ->map(fn ($r) => [$r['direction_label'], $r['number'], $r['party'], $r['bank'], $r['amount'], $r['issue_date'], $r['due_date'], $r['status_label'], $r['settled_at']]));
    }

    private function query(Request $request)
    {
        $f = $request->validate(['direction' => ['nullable', Rule::in(array_keys(Cheque::DIRECTIONS))], 'status' => ['nullable', Rule::in(array_keys(Cheque::STATUSES))], 'due_to' => 'nullable|date']);

        return Cheque::with(['client:id,name', 'supplier:id,name', 'bankAccount:id,account_name'])
            ->when($f['direction'] ?? null, fn ($q, $d) => $q->where('direction', $d))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['due_to'] ?? null, fn ($q, $d) => $q->whereDate('due_date', '<=', $d))
            ->orderByDesc('due_date')->orderByDesc('id');
    }

    /** أعمدة اللوحة لاتجاه واحد: كل حالة بإجماليها وأقرب شيكاتها استحقاقاً. */
    private function board(Request $request): array
    {
        $direction = $request->get('direction') === 'outgoing' ? 'outgoing' : 'incoming';
        $statuses = $direction === 'incoming' ? ['in_hand', 'deposited', 'collected', 'bounced', 'cancelled'] : ['issued', 'cleared', 'bounced', 'cancelled'];
        $request->merge(['direction' => $direction]);
        $request->query->remove('status');
        $base = $this->query($request);
        $totals = $base->clone()->reorder()->toBase()->selectRaw('status, COUNT(*) as count, SUM(amount) as total')->groupBy('status')->get()->keyBy('status');

        return array_map(fn ($status) => [
            'status' => $status, 'label' => Cheque::STATUSES[$status],
            'count' => (int) ($totals[$status]->count ?? 0), 'total' => round((float) ($totals[$status]->total ?? 0), 2),
            'cheques' => $base->clone()->where('status', $status)->reorder()->orderBy('due_date', in_array($status, ['in_hand', 'deposited', 'issued'], true) ? 'asc' : 'desc')->limit(30)->get()->map(fn (Cheque $c) => $this->row($c)),
        ], $statuses);
    }

    private function row(Cheque $c): array
    {
        return $c->only(['id', 'direction', 'number', 'bank_name', 'bank_account_id', 'amount', 'status', 'client_id', 'invoice_id', 'supplier_id', 'party_name', 'account_id', 'project_id', 'cost_center_id', 'notes', 'party']) + [
            'direction_label' => Cheque::DIRECTIONS[$c->direction], 'status_label' => Cheque::STATUSES[$c->status],
            'bank' => implode(' / ', array_filter([$c->bank_name, $c->bankAccount?->account_name])),
            'issue_date' => $c->issue_date->toDateString(), 'due_date' => $c->due_date->toDateString(), 'settled_at' => $c->settled_at?->toDateString(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Cheque::create($data + ['status' => $data['direction'] === 'incoming' ? 'in_hand' : 'issued', 'created_by' => $request->user()->id]);

        return back()->with('success', 'تم تسجيل الشيك');
    }

    public function update(Request $request, Cheque $cheque): RedirectResponse
    {
        $this->ensurePending($cheque, 'لا يُعدَّل شيك تم تحصيله أو صرفه أو ارتد');
        $cheque->update($this->validated($request, $cheque));

        return back()->with('success', 'تم تحديث الشيك');
    }

    private function ensurePending(Cheque $cheque, string $message): void
    {
        if (! in_array($cheque->status, ['in_hand', 'issued', 'deposited'], true)) {
            throw ValidationException::withMessages(['error' => $message]);
        }
    }

    private function validated(Request $request, ?Cheque $cheque = null): array
    {
        $incoming = ($cheque?->direction ?? $request->input('direction')) === 'incoming';
        $party = $incoming ? 'client_id' : 'supplier_id';
        $data = $request->validateForm([
            'direction' => ['required', Rule::in($cheque ? [$cheque->direction] : array_keys(Cheque::DIRECTIONS))],
            'number' => 'required|string|max:50',
            'bank_name' => [Rule::requiredIf($incoming), 'nullable', 'string', 'max:255'],
            'bank_account_id' => [Rule::requiredIf(! $incoming), 'nullable', Rule::in(BankAccountChoice::linked()->pluck('id'))],
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
            'client_id' => $incoming ? ['nullable', Rule::in(Client::pluck('id'))] : 'exclude',
            'invoice_id' => $incoming ? ['nullable', Rule::in(Invoice::where('client_id', $request->integer('client_id'))->pluck('id'))] : 'exclude',
            'supplier_id' => $incoming ? 'exclude' : ['nullable', Rule::in(Supplier::pluck('id'))],
            'party_name' => [Rule::requiredIf(! $request->filled($party)), 'nullable', 'string', 'max:255'],
            'account_id' => [Rule::requiredIf(! $request->filled($party)), 'nullable', Rule::in(ChartOfAccount::query()->forFinanceContext()->active()->pluck('id'))],
            'project_id' => ['nullable', Rule::in(Project::pluck('id'))],
            'cost_center_id' => ['nullable', CostCenter::existsRule()],
            'notes' => 'nullable|string|max:1000',
        ], [
            'party_name.required' => 'اختر الطرف أو اكتب اسمه', 'account_id.required' => 'اختر الحساب المقابل لطرف غير مسجل',
            'invoice_id.in' => 'الفاتورة لا تخص هذا العميل',
        ]);

        return $request->filled($party) ? array_merge($data, ['party_name' => null, 'account_id' => null]) : $data;
    }

    public function move(Request $request, Cheque $cheque): RedirectResponse
    {
        $data = $request->validateForm([
            'status' => ['required', Rule::in(array_keys(Cheque::STATUSES))],
            'date' => 'nullable|date',
            'bank_account_id' => ['nullable', Rule::in(BankAccountChoice::linked()->pluck('id'))],
        ]);
        $this->documents->moveCheque($cheque, $data['status'], $data['date'] ?? null, $data['bank_account_id'] ?? null);

        return back()->with('success', 'حالة الشيك الآن: '.Cheque::STATUSES[$data['status']]);
    }

    public function destroy(Cheque $cheque): RedirectResponse
    {
        $this->ensurePending($cheque, 'لا يُحذف شيك تم تحصيله أو صرفه أو ارتد');
        $cheque->delete();

        return back()->with('success', 'تم حذف الشيك');
    }
}
