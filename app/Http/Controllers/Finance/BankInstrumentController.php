<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Traits\ExportsTable;
use App\Models\Finance\BankInstrument;
use App\Models\Finance\BankInstrumentMovement;
use App\Models\Finance\ChartOfAccount;
use App\Models\Project;
use App\Models\Supplier;
use App\Services\Finance\BankAccountChoice;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** التسهيلات البنكية وخطابات الضمان والاعتمادات المستندية. */
class BankInstrumentController extends Controller
{
    use ExportsTable;

    public const ROUTES = ['facility' => 'facilities', 'guarantee' => 'guarantees', 'lc' => 'letters-of-credit'];

    public function __construct(private FinanceDocumentService $documents) {}

    public function index(Request $request, string $kind): InertiaResponse
    {
        return Inertia::render('Finance/BankInstruments/Index', [
            'kind' => $kind,
            'path' => '/finance/'.self::ROUTES[$kind],
            'config' => BankInstrument::KINDS[$kind],
            'rows' => $this->rows($request, $kind),
            // كل الأقساط والعمولات المجدولة غير المسددة: المتأخر أولاً ثم القادم
            'installments' => BankInstrumentMovement::whereNull('posted_on')->whereHas('instrument', fn ($q) => $q->where('kind', $kind))
                ->with('instrument')->orderBy('due_date')->orderBy('id')->get()->map(fn ($m) => [
                    'id' => $m->id, 'instrument_id' => $m->bank_instrument_id, 'number' => $m->instrument->number, 'bank_name' => $m->instrument->bank_name,
                    'type_label' => BankInstrument::KINDS[$kind]['movements'][$m->type], 'amount' => $m->amount, 'currency' => $m->instrument->currency,
                    'due_date' => $m->due_date->toDateString(), 'late' => $m->due_date->toDateString() < now()->toDateString(),
                ]),
            'filters' => $request->only(['type', 'status', 'validity']),
            'banks' => BankAccountChoice::options(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request, string $kind)
    {
        $facility = $kind === 'facility';
        $lc = $kind === 'lc';
        $suppliers = $lc ? Supplier::withTrashed()->pluck('name', 'id') : [];
        $projects = $lc ? Project::withTrashed()->pluck('name', 'id') : [];
        $columns = ['الرقم', 'النوع', 'البنك', ...($facility ? [] : ['المستفيد']), 'القيمة', 'العملة', ...($kind === 'guarantee' ? ['المُسيَّل'] : ['المستخدم', 'المتاح']), ...($facility ? [] : ['الغطاء المحجوز']), 'العمولات والمصروفات', 'البداية', 'الانتهاء', 'الحالة', ...($lc ? ['المورد', 'المشروع', 'تاريخ الاستحقاق'] : [])];

        return $this->exportTable($request, BankInstrument::KINDS[$kind]['title'], $kind, $columns, $this->rows($request, $kind)->map(fn ($r) => [
            $r['number'], $r['type_label'], $r['bank_name'], ...($facility ? [] : [$r['beneficiary']]), $r['amount'], $r['currency'], ...($kind === 'guarantee' ? [$r['used']] : [$r['used'], $r['available']]),
            ...($facility ? [] : [$r['cover']]), $r['fees'], $r['start_date'], $r['end_date'], $r['status_label'],
            ...($lc ? [$suppliers[$r['supplier_id']] ?? null, $projects[$r['project_id']] ?? null, $r['due_date']] : []),
        ]));
    }

    private function rows(Request $request, string $kind): Collection
    {
        $config = BankInstrument::KINDS[$kind];
        $f = $request->validate(['type' => ['nullable', Rule::in(array_keys($config['types']))], 'status' => ['nullable', Rule::in(array_keys($config['statuses']))], 'validity' => 'nullable|in:valid,expired']);

        return BankInstrument::with('movements')->where('kind', $kind)
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['validity'] ?? null, fn ($q, $v) => $q->whereDate('end_date', $v === 'expired' ? '<' : '>=', now()->toDateString()))
            ->orderBy('end_date')->get()->map(fn (BankInstrument $i) => $this->row($i));
    }

    private function row(BankInstrument $i): array
    {
        $config = BankInstrument::KINDS[$i->kind];

        return $i->only(['id', 'kind', 'type', 'number', 'bank_name', 'bank_contact', 'bank_account_id', 'beneficiary', 'supplier_id', 'project_id', 'amount', 'currency', 'exchange_rate', 'status', 'documents', 'notes']) + $i->position() + [
            'type_label' => $config['types'][$i->type], 'status_label' => $config['statuses'][$i->status],
            'start_date' => $i->start_date->toDateString(), 'end_date' => $i->end_date->toDateString(), 'due_date' => $i->due_date?->toDateString(),
            'expired' => ! in_array($i->status, BankInstrument::FINAL, true) && $i->end_date->toDateString() < now()->toDateString(),
        ];
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $instrument = BankInstrument::create($this->validated($request, $kind) + ['kind' => $kind, 'created_by' => $request->user()->id]);

        return redirect()->route('finance.bank-instruments.show', $instrument)->with('success', 'تمت الإضافة بنجاح');
    }

    public function update(Request $request, BankInstrument $instrument): RedirectResponse
    {
        $data = $this->validated($request, $instrument->kind, $instrument);
        $position = $instrument->position();
        if ($data['amount'] < max($position['used'], $position['cover'])) {
            throw ValidationException::withMessages(['amount' => 'القيمة أقل من المستخدم أو الغطاء المحجوز']);
        }
        if (in_array($data['status'], BankInstrument::FINAL, true) && ($position['cover'] > 0 || ($instrument->kind === 'facility' && $position['used'] > 0))) {
            throw ValidationException::withMessages(['status' => $position['cover'] > 0 ? 'حرّر الغطاء المحجوز أولاً' : 'سدّد المستخدم من التسهيل أولاً']);
        }
        if ($instrument->kind === 'guarantee' && $data['status'] === 'called' && $position['used'] <= 0) {
            throw ValidationException::withMessages(['status' => 'سجّل حركة «تسييل لصالح المستفيد» أو «مصادرة الغطاء» أولاً حتى يُرحَّل المبلغ المدفوع']);
        }
        $instrument->update($data);

        return back()->with('success', 'تم التحديث بنجاح');
    }

    private function validated(Request $request, string $kind, ?BankInstrument $instrument = null): array
    {
        $config = BankInstrument::KINDS[$kind];
        $data = $request->validateForm([
            'type' => ['required', Rule::in(array_keys($config['types']))],
            'number' => ['required', 'string', 'max:100', Rule::unique('bank_instruments')->where('kind', $kind)->where('bank_name', $request->input('bank_name'))->withoutTrashed()->ignore($instrument?->id)],
            'bank_name' => 'required|string|max:255',
            'bank_contact' => 'nullable|string|max:255',
            'bank_account_id' => ['nullable', Rule::in(BankAccountChoice::linked()->pluck('id'))],
            'beneficiary' => [Rule::requiredIf($kind === 'guarantee'), 'nullable', 'string', 'max:255'],
            'supplier_id' => [Rule::requiredIf($kind === 'lc'), 'nullable', Rule::in(Supplier::pluck('id'))],
            'project_id' => ['nullable', Rule::in(Project::pluck('id'))],
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'currency' => 'required|in:EGP,USD,EUR,GBP',
            'exchange_rate' => 'required|numeric|gt:0|max:99999',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'due_date' => 'nullable|date',
            'status' => ['required', Rule::in(array_keys($config['statuses']))],
            'documents' => 'nullable|array|max:50',
            'documents.*.name' => 'required|string|max:255',
            'documents.*.received' => 'required|boolean',
            'notes' => 'nullable|string|max:2000',
        ], ['number.unique' => 'هذا الرقم مسجل من قبل لنفس البنك', 'supplier_id.required' => 'اختر المورد المستفيد من الاعتماد']);
        if ($data['currency'] === 'EGP') {
            $data['exchange_rate'] = 1;
        }
        if ($kind === 'lc' && empty($data['beneficiary'])) {
            $data['beneficiary'] = Supplier::whereKey($data['supplier_id'])->value('name');
        }

        return $data;
    }

    public function show(BankInstrument $instrument): InertiaResponse
    {
        $labels = BankInstrument::KINDS[$instrument->kind]['movements'];

        return Inertia::render('Finance/BankInstruments/Show', [
            'instrument' => $this->row($instrument) + ['supplier' => $instrument->supplier?->name, 'project' => $instrument->project?->name],
            'path' => '/finance/'.self::ROUTES[$instrument->kind],
            'config' => BankInstrument::KINDS[$instrument->kind],
            'expenseAccounts' => $this->expenseAccounts()->get(['id', 'account_code', 'account_name'])
                ->map(fn ($a) => ['value' => $a->id, 'title' => $a->account_code.' - '.$a->account_name]),
            'movements' => $instrument->movements->sortBy([['due_date', 'asc'], ['id', 'asc']])->values()->map(fn ($m) => $m->only(['id', 'type', 'amount', 'exchange_rate', 'notes']) + [
                'type_label' => $labels[$m->type], 'due_date' => $m->due_date->toDateString(), 'posted_on' => $m->posted_on?->toDateString(),
                'late' => ! $m->posted_on && $m->due_date->toDateString() < now()->toDateString(),
            ]),
            'banks' => BankAccountChoice::options(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** حركة منفذة، أو أقساط شهرية مجدولة تُسدد لاحقاً، أو تعديل/تجديد يُحفظ أثره في السجل. */
    public function storeMovement(Request $request, BankInstrument $instrument): RedirectResponse
    {
        if (in_array($instrument->status, BankInstrument::FINAL, true)) {
            throw ValidationException::withMessages(['error' => 'المستند منتهٍ؛ أعد حالته أولاً لتسجيل حركة']);
        }
        $amendment = $request->input('type') === 'amendment';
        $data = $request->validateForm([
            'type' => ['required', Rule::in(array_keys(BankInstrument::KINDS[$instrument->kind]['movements']))],
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'exchange_rate' => 'nullable|numeric|gt:0|max:99999',
            'due_date' => 'required|date',
            'end_date' => [Rule::requiredIf($amendment), 'nullable', 'date', 'after_or_equal:'.$instrument->start_date->toDateString()],
            'bank_account_id' => ['nullable', Rule::in(BankAccountChoice::linked()->pluck('id'))],
            'account_id' => ['nullable', 'required_if:type,forfeit', Rule::in($this->expenseAccounts()->pluck('id'))],
            'installments' => 'nullable|integer|between:1,120',
            'scheduled' => 'boolean',
            'notes' => 'nullable|string|max:300',
        ]);
        $base = [
            'bank_instrument_id' => $instrument->id, 'tenant_id' => $instrument->tenant_id, 'type' => $data['type'], 'amount' => $data['amount'], 'bank_account_id' => $data['bank_account_id'] ?? null,
            'account_id' => $data['type'] === 'forfeit' ? $data['account_id'] : null,
            'exchange_rate' => $instrument->currency === 'EGP' ? 1 : ($data['exchange_rate'] ?? $instrument->exchange_rate), 'due_date' => $data['due_date'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
        ];

        if ($amendment) {
            $this->documents->atomic(function () use ($instrument, $data, $base) {
                $position = $instrument->position();
                if ($data['amount'] < max($position['used'], $position['cover'])) {
                    throw ValidationException::withMessages(['amount' => 'القيمة أقل من المستخدم أو الغطاء المحجوز']);
                }
                $log = "القيمة من {$instrument->amount} إلى {$data['amount']}، والانتهاء من {$instrument->end_date->toDateString()} إلى {$data['end_date']}";
                BankInstrumentMovement::create([...$base, 'posted_on' => $data['due_date'], 'notes' => trim($log.' - '.$base['notes'], ' -')]);
                $instrument->update(['amount' => $data['amount'], 'end_date' => $data['end_date']]);
            });
        } elseif ($data['scheduled'] ?? false) {
            if (! in_array($data['type'], ['repayment', 'fee'], true)) {
                throw ValidationException::withMessages(['scheduled' => 'الجدولة للأقساط والعمولات فقط']);
            }
            $this->documents->atomic(function () use ($data, $base) {
                for ($i = 0; $i < ($data['installments'] ?? 1); $i++) {
                    BankInstrumentMovement::create([...$base, 'due_date' => Carbon::parse($data['due_date'])->addMonthsNoOverflow($i)->toDateString()]);
                }
            });
        } else {
            $this->documents->postMovement(new BankInstrumentMovement($base), $data['due_date']);
        }

        return back()->with('success', 'تم تسجيل الحركة');
    }

    private function expenseAccounts()
    {
        return ChartOfAccount::query()->forFinanceContext()->active()->postable()->where('account_type', 'expenses')->orderBy('account_code');
    }

    public function postMovement(Request $request, BankInstrumentMovement $bankMovement): RedirectResponse
    {
        $data = $request->validateForm(['date' => 'required|date', 'bank_account_id' => ['nullable', Rule::in(BankAccountChoice::linked()->pluck('id'))]]);
        if (! empty($data['bank_account_id'])) {
            $bankMovement->bank_account_id = $data['bank_account_id'];
        }
        $this->documents->postMovement($bankMovement, $data['date']);

        return back()->with('success', 'تم السداد وترحيل القيد');
    }

    public function destroyMovement(BankInstrumentMovement $bankMovement): RedirectResponse
    {
        if ($bankMovement->type === 'amendment') {
            throw ValidationException::withMessages(['error' => 'سجل التعديلات لا يُحذف؛ سجّل تعديلاً جديداً بالقيم الصحيحة']);
        }
        $this->documents->deleteMovement($bankMovement);

        return back()->with('success', 'تم حذف الحركة');
    }

    public function destroy(BankInstrument $instrument): RedirectResponse
    {
        if ($instrument->movements()->whereNotNull('posted_on')->exists()) {
            throw ValidationException::withMessages(['error' => 'لا يمكن حذف مستند عليه حركات؛ غيّر حالته بدلاً من الحذف']);
        }
        $instrument->delete();

        return redirect('/finance/'.self::ROUTES[$instrument->kind])->with('success', 'تم الحذف');
    }
}
