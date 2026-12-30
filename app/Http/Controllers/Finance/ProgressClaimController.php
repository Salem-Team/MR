<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Models\Contract;
use App\Models\Finance\ProgressClaim;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProgressClaimController extends Controller
{
    use ExportsTable;

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request, string $direction): InertiaResponse
    {
        $claims = $this->query($request, $direction)->paginate($this->perPage($request))->withQueryString();
        $rows = $this->rows($claims->getCollection(), $direction);
        $approved = ProgressClaim::where('direction', $direction)->where('status', 'approved');

        return Inertia::render('Finance/ProgressClaims/Index', [
            'direction' => $direction,
            'title' => ProgressClaim::DIRECTIONS[$direction],
            'claims' => $claims->setCollection($rows),
            'statuses' => ProgressClaim::STATUSES,
            'filters' => $request->only(['status', 'project_id', 'party_id']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'parties' => $direction === 'client' ? \App\Models\Client::whereIn('id', ProgressClaim::where('direction', 'client')->select('client_id'))->get(['id', 'name']) : $this->subcontractors(),
            'totals' => [
                'submitted' => (float) ProgressClaim::where('direction', $direction)->where('status', 'submitted')->sum('net'),
                'approved' => (float) (clone $approved)->sum('net'),
                'remaining' => round($this->rows((clone $approved)->get(), $direction)->sum('remaining'), 2),
                'retention' => round((float) (clone $approved)->sum('retention_amount') - (float) (clone $approved)->sum('retention_released'), 2),
            ],
        ]);
    }

    public function export(Request $request, string $direction)
    {
        $rows = $this->rows($this->query($request, $direction)->get(), $direction);

        return $this->exportTable($request, ProgressClaim::DIRECTIONS[$direction], 'progress_claims_'.$direction,
            ['الرقم', 'الطرف', 'المشروع', 'التاريخ', 'الاستحقاق', 'الحالة', 'إجمالي الأعمال', 'المحتجز', 'الصافي', 'المسدد', 'المتبقي'],
            $rows->map(fn ($r) => [$r['number'], $r['party'], $r['project'], $r['claim_date'], $r['due_date'], $r['status_label'], $r['gross'], $r['retention_left'], $r['net'], $r['paid'], $r['remaining']]));
    }

    private function query(Request $request, string $direction)
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(ProgressClaim::STATUSES))], 'project_id' => 'nullable|integer', 'party_id' => 'nullable|integer']);

        return ProgressClaim::with(['project:id,name', 'client:id,name', 'supplier:id,name'])->where('direction', $direction)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['project_id'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->when($filters['party_id'] ?? null, fn ($q, $id) => $q->where($direction === 'client' ? 'client_id' : 'supplier_id', $id))
            ->latest('claim_date')->latest('id');
    }

    /** المسدد: تحصيل فواتير المستخلص للعميل، ودفعات المقاول موزعة على أقدم مستحقاته. */
    private function rows(Collection $claims, string $direction): Collection
    {
        $approved = $claims->where('status', 'approved');
        $open = [];
        if ($direction === 'client') {
            foreach (\App\Models\Finance\Invoice::whereIn('progress_claim_id', $approved->pluck('id'))
                ->withSum(['payments as paid_total' => fn ($q) => $q->where('status', 'completed')], 'amount')->withCredited()->get() as $invoice) {
                $open[$invoice->progress_claim_id] = ($open[$invoice->progress_claim_id] ?? 0) + $invoice->toEgp((float) $invoice->total - (float) $invoice->credited_total - (float) $invoice->paid_total);
            }
        } elseif ($approved->isNotEmpty()) {
            foreach ($this->documents->payableAging(now()->addYears(50))['invoices'] as $row) {
                if (in_array($row['reference_type'], ['progress_claim', 'progress_claim_retention'], true)) {
                    $open[$row['reference_id']] = ($open[$row['reference_id']] ?? 0) + $row['remaining'];
                }
            }
        }

        return $claims->map(function (ProgressClaim $c) use ($open) {
            $due = $c->status === 'approved' ? round($c->net + $c->retention_released, 2) : 0;
            $remaining = round(min($open[$c->id] ?? 0, $due), 2);

            return [
                'id' => $c->id, 'number' => $c->number, 'party' => $c->party_name, 'project' => $c->project?->name,
                'claim_date' => $c->claim_date->toDateString(), 'due_date' => $c->due_date?->toDateString(),
                'status' => $c->status, 'status_label' => ProgressClaim::STATUSES[$c->status], 'gross' => $c->gross, 'net' => $c->net,
                'retention_left' => $c->status === 'approved' ? round($c->retention_amount - $c->retention_released, 2) : 0,
                'paid' => round($due - $remaining, 2), 'remaining' => $remaining,
            ];
        })->values();
    }

    private function subcontractors(): Collection
    {
        return Supplier::where('kind', 'subcontractor')->orderBy('name')->get(['id', 'name']);
    }

    public function create(Request $request, string $direction): InertiaResponse
    {
        return $this->form($request, $direction, null);
    }

    public function edit(Request $request, ProgressClaim $claim): InertiaResponse
    {
        abort_unless($claim->status === 'draft', 404);

        return $this->form($request, $claim->direction, $claim);
    }

    private function form(Request $request, string $direction, ?ProgressClaim $claim): InertiaResponse
    {
        $projectId = $request->integer('project_id') ?: $claim?->project_id;
        $supplierId = $request->integer('supplier_id') ?: $claim?->supplier_id;
        $clientId = Project::whereKey($projectId)->value('client_id');
        // المستخلص التالي يبدأ من بنود وشروط السابق، وكمياته تصبح «سابق»
        $last = $projectId && ($direction === 'client' || $supplierId)
            ? ProgressClaim::series($direction, $projectId, $supplierId)->when($claim, fn ($q) => $q->where('id', '<', $claim->id))->latest('id')->first() : null;

        return Inertia::render('Finance/ProgressClaims/Form', [
            'direction' => $direction,
            'claim' => $claim,
            'projects' => Project::with('client:id,name')->when($direction === 'client', fn ($q) => $q->whereNotNull('client_id'))->orderBy('name')->get(['id', 'name', 'client_id']),
            'contracts' => Contract::orderByDesc('id')->get(['id', 'title', 'contract_number', 'project_id', 'client_id'])
                ->map(fn ($c) => ['id' => $c->id, 'title' => trim($c->contract_number.' - '.$c->title, ' -'), 'project_id' => $c->project_id, 'client_id' => $c->client_id]),
            'subcontractors' => $direction === 'subcontractor' ? $this->subcontractors() : [],
            'previous' => $last ? $last->only(['contract_id', 'retention_percent', 'tax_percent', 'withholding_percent']) + ['number' => $last->number, 'items' => array_map(fn ($i) => [
                ...$i, 'previous_quantity' => round($i['previous_quantity'] + $i['quantity'], 4), 'quantity' => 0, 'amount' => 0,
            ], $last->items)] : null,
            'advance_available' => $this->documents->advanceAvailable($direction, $direction === 'client' ? $clientId : $supplierId),
        ]);
    }

    public function store(Request $request, string $direction): RedirectResponse
    {
        $data = $this->validated($request, $direction);
        // الكمية السابقة تُنقل من آخر مستخلص: لا يُبنى على مسودة قد تتغير أو تُحذف
        if (ProgressClaim::series($direction, (int) $data['project_id'], (int) ($data['supplier_id'] ?? 0))->whereIn('status', ['draft', 'submitted'])->exists()) {
            throw ValidationException::withMessages(['error' => 'في مستخلص سابق لنفس المشروع لم يُعتمد بعد؛ اعتمده أو احذفه أولاً']);
        }
        $claim = ProgressClaim::create($data + ['direction' => $direction, 'created_by' => $request->user()->id]);

        return redirect()->route('finance.progress-claims.show', $claim)->with('success', 'تم حفظ المستخلص '.$claim->number);
    }

    public function update(Request $request, ProgressClaim $claim): RedirectResponse
    {
        $this->ensure($claim, 'draft', 'لا يُعدَّل إلا مستخلص مسودة');
        $claim->update($this->validated($request, $claim->direction, $claim));

        return redirect()->route('finance.progress-claims.show', $claim)->with('success', 'تم تحديث المستخلص');
    }

    private function validated(Request $request, string $direction, ?ProgressClaim $claim = null): array
    {
        $client = $direction === 'client';
        $projectId = (int) $request->input('project_id');
        $clientId = Project::whereKey($projectId)->value('client_id');
        $data = $request->validateForm([
            'project_id' => ['required', Rule::in(Project::when($client, fn ($q) => $q->whereNotNull('client_id'))->pluck('id'))],
            'supplier_id' => $client ? 'exclude' : ['required', Rule::in($this->subcontractors()->pluck('id'))],
            'contract_id' => ['nullable', Rule::in(Contract::where(fn ($q) => $q->where('project_id', $projectId)
                ->when($clientId, fn ($q) => $q->orWhere('client_id', $clientId)))->pluck('id'))],
            'claim_date' => 'required|date',
            'due_date' => 'nullable|date|after_or_equal:claim_date',
            'items' => 'required|array|min:1|max:500',
            'items.*.description' => 'required|string|max:500',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.contract_quantity' => 'nullable|numeric|min:0|max:999999999',
            'items.*.previous_quantity' => 'nullable|numeric|min:0|max:999999999',
            'items.*.quantity' => 'required|numeric|max:999999999|min:-999999999', // السالب تسوية لكمية سابقة
            'items.*.unit_price' => 'required|numeric|min:0|max:999999999',
            'retention_percent' => 'required|numeric|between:0,100',
            'tax_percent' => 'required|numeric|between:0,100',
            'withholding_percent' => 'required|numeric|between:0,100',
            'advance_deduction' => 'required|numeric|min:0|max:9999999999999',
            'other_deductions' => 'required|numeric|min:0|max:9999999999999',
            'deductions_note' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ], ['items.required' => 'أضف بنداً واحداً على الأقل', 'project_id.in' => 'اختر مشروعاً له عميل', 'contract_id.in' => 'العقد لا يخص هذا المشروع أو عميله']);
        $data['items'] = $this->carryQuantities($data['items'], ProgressClaim::series($direction, $projectId, (int) ($data['supplier_id'] ?? 0))
            ->when($claim, fn ($q) => $q->where('id', '<', $claim->id))->latest('id')->first());
        if ($client) {
            $data['client_id'] = Project::whereKey($data['project_id'])->value('client_id');
        }

        return $data;
    }

    /** الكمية السابقة من آخر مستخلص لا مما يُكتب، والتراكمي لا يتعدى كمية العقد. */
    private function carryQuantities(array $items, ?ProgressClaim $last): array
    {
        // shortcut: البنود تُطابق بالبيان والوحدة؛ لو احتجنا إعادة تسمية بند يلزم معرّف ثابت للبند
        $key = fn (array $i) => trim($i['description']).'|'.trim((string) ($i['unit'] ?? ''));
        $done = [];
        foreach ($last?->items ?? [] as $i) {
            $done[$key($i)][] = round($i['previous_quantity'] + $i['quantity'], 4);
        }

        foreach ($items as &$item) {
            if ($last) {
                $item['previous_quantity'] = isset($done[$key($item)]) ? (array_shift($done[$key($item)]) ?? 0) : 0;
            }
            $total = (float) ($item['previous_quantity'] ?? 0) + (float) $item['quantity'];
            $contract = (float) ($item['contract_quantity'] ?? 0);
            if ($total < -0.0001 || ($contract > 0 && $total > $contract + 0.0001)) {
                throw ValidationException::withMessages(['error' => "البند «{$item['description']}»: الإجمالي المنفذ ".round($total, 4).' خارج كمية العقد '.round($contract, 4)]);
            }
        }

        return $items;
    }

    private function ensure(ProgressClaim $claim, string $status, string $message): void
    {
        if ($claim->status !== $status) {
            throw ValidationException::withMessages(['error' => $message]);
        }
    }

    public function show(Request $request, ProgressClaim $claim): InertiaResponse
    {
        $claim->load(['project:id,name', 'client:id,name', 'supplier:id,name', 'contract:id,title,contract_number', 'approver:id,name', 'invoices:id,progress_claim_id,invoice_number,total,status']);

        return Inertia::render('Finance/ProgressClaims/Show', [
            'claim' => $claim,
            'summary' => $this->rows(collect([$claim]), $claim->direction)->first(),
        ]);
    }

    public function print(Request $request, ProgressClaim $claim)
    {
        $rows = collect($claim->items)->map(fn ($i) => [
            $i['description'], $i['unit'], $i['contract_quantity'], $i['previous_quantity'], $i['quantity'], $i['previous_quantity'] + $i['quantity'],
            $i['contract_quantity'] > 0 ? round(($i['previous_quantity'] + $i['quantity']) / $i['contract_quantity'] * 100, 1).'%' : '', number_format($i['unit_price'], 2), number_format($i['amount'], 2),
        ]);
        foreach ([
            'إجمالي الأعمال' => $claim->gross, 'ضريبة القيمة المضافة' => $claim->tax_amount, 'محتجز ضمان الأعمال' => -$claim->retention_amount,
            'خصم وإضافة' => -$claim->withholding_amount, 'استرداد دفعة مقدمة' => -$claim->advance_deduction, 'خصومات أخرى' => -$claim->other_deductions, 'الصافي المستحق' => $claim->net,
        ] as $label => $value) {
            $value && $rows->push([$label, '', '', '', '', '', '', '', number_format($value, 2)]);
        }
        $request->merge(['format' => 'pdf']);

        return $this->exportTable($request, 'مستخلص رقم '.$claim->number, $claim->number,
            ['البند', 'الوحدة', 'كمية العقد', 'السابق', 'الحالي', 'الإجمالي', 'الإنجاز', 'السعر', 'القيمة'], $rows, [
                $claim->direction === 'client' ? 'العميل' : 'المقاول' => $claim->party_name, 'المشروع' => $claim->project?->name,
                'التاريخ' => $claim->claim_date->toDateString(), 'الحالة' => ProgressClaim::STATUSES[$claim->status],
            ]);
    }

    public function submit(ProgressClaim $claim): RedirectResponse
    {
        $this->ensure($claim, 'draft', 'المستخلص مقدم بالفعل');
        if ($claim->net < 0) {
            throw ValidationException::withMessages(['error' => 'الخصومات أكبر من قيمة المستخلص']);
        }
        $claim->update(['status' => 'submitted']);

        return back()->with('success', 'تم تقديم المستخلص للاعتماد');
    }

    public function returnToDraft(ProgressClaim $claim): RedirectResponse
    {
        $this->ensure($claim, 'submitted', 'لا يُعاد إلا مستخلص مقدم للاعتماد');
        $claim->update(['status' => 'draft']);

        return back()->with('success', 'أُعيد المستخلص للتعديل');
    }

    public function approve(Request $request, ProgressClaim $claim): RedirectResponse
    {
        $this->documents->approveClaim($claim, $request->user()->id);

        return back()->with('success', 'تم اعتماد المستخلص وترحيل قيده');
    }

    public function cancel(ProgressClaim $claim): RedirectResponse
    {
        $this->documents->cancelClaim($claim);

        return back()->with('success', 'تم إلغاء المستخلص وعكس قيوده');
    }

    public function releaseRetention(Request $request, ProgressClaim $claim): RedirectResponse
    {
        $data = $request->validateForm(['amount' => 'required|numeric|gt:0', 'date' => 'required|date']);
        $this->documents->releaseRetention($claim, round((float) $data['amount'], 2), $data['date']);

        return back()->with('success', 'تم الإفراج عن المحتجز');
    }

    public function destroy(ProgressClaim $claim): RedirectResponse
    {
        $this->ensure($claim, 'draft', 'لا يُحذف إلا مستخلص مسودة؛ المعتمد يُلغى');
        $claim->delete();

        return redirect()->route($claim->direction === 'client' ? 'finance.client-claims.index' : 'finance.subcontractor-claims.index')->with('success', 'تم حذف المستخلص');
    }
}
