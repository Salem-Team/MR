<?php

namespace App\Http\Controllers;

use App\Exports\SimpleTableExport;
use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientBoq;
use App\Models\ModuleSetting;
use App\Services\ClientWorkflowService;
use App\Support\Boq\BoqAccountGuide;
use App\Support\Boq\BoqColumns;
use App\Support\Pdf\PdfExportHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;

class ClientBoqController extends Controller
{
    private const SECTIONS = ['company', 'project', 'items', 'group_totals', 'taxes', 'discount'];

    private function guard(Request $request, Client $client): void
    {
        abort_unless($request->user()?->canBoq($request->isMethodSafe() ? 'view' : 'edit'), 403);
        $this->authorize('view', $client);
    }

    private function costType(Client $client): ?string
    {
        return app(ClientWorkflowService::class)->meetingMeta($client)['cost_type'] ?? null;
    }

    /** @return array<string, list<string>> اسم الحساب (بعد التطبيع) => البنود الفرعية مدموجة */
    private function tradeMap(): array
    {
        $map = [];
        foreach (BoqAccountGuide::trades() as $t) {
            $k = preg_replace('/\s+/u', ' ', trim($t['trade']));
            $map[$k] = array_values(array_unique(array_merge($map[$k] ?? [], $t['items'] ?? [])));
        }

        return $map;
    }

    private function boqFor(Client $client): ClientBoq
    {
        return $client->boq()->with('items')->first() ?? new ClientBoq(['status' => 'draft', 'admin_pct' => (float) ModuleSetting::get('boq.default_admin_pct', 10), 'vat_pct' => (float) ModuleSetting::get('boq.default_vat_pct', 14), 'discount' => 0]);
    }

    private function boqPayload(ClientBoq $boq): array
    {
        $boq->loadMissing('items');

        return [
            'id' => $boq->id,
            'number' => $boq->number,
            'issued_at' => $boq->issued_at?->format('Y-m-d'),
            'status' => $boq->status,
            'admin_pct' => (float) $boq->admin_pct,
            'vat_pct' => (float) $boq->vat_pct,
            'discount' => (float) $boq->discount,
            'supervision_pct' => $boq->supervision_pct !== null ? (float) $boq->supervision_pct : null,
            'notes' => $boq->notes,
            'items' => $boq->items->map(fn ($i) => [
                'id' => $i->id, 'group_no' => (int) $i->group_no, 'group_name' => $i->group_name, 'code' => $i->code,
                'sub_statement' => $i->sub_statement, 'notes' => $i->notes, 'extra' => $i->extra ?? (object) [],
                'description' => $i->description, 'unit' => $i->unit, 'qty' => (float) $i->qty, 'unit_price' => (float) $i->unit_price,
            ])->values()->all(),
            'totals' => $boq->totals(),
        ];
    }

    private function clientPayload(Client $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'phone' => $client->phone,
            'address' => $client->address,
            'site' => $client->unit_location ?: $client->address,
            'project_name' => collect($client->project_names ?? [])->filter()->first(),
            'cost_type' => $this->costType($client),
            'code' => $client->id,
            'work_type' => $client->activity_type,
            'area' => $client->unit_area,
        ];
    }

    private function columnPerms($user): array
    {
        return collect(['boq', 'boq_guide'])->mapWithKeys(fn ($s) => [$s => collect(['add', 'edit', 'delete'])->mapWithKeys(fn ($a) => [$a => $user->canManageColumns($s, $a)])->all()])->all();
    }

    public function columns(Request $request, Client $client)
    {
        abort_unless($request->user()?->canBoq('view'), 403); // الإجراء نفسه يُفحص بصلاحيته في BoqColumns::save
        $this->authorize('view', $client);
        $v = $request->validate(['scope' => 'required|in:boq,boq_guide', 'columns' => 'required|array|min:1|max:40']);
        abort_if($v['scope'] === 'boq_guide' && ! $request->user()->canBoqGuide(), 403);
        $cols = BoqColumns::save($v['scope'], $v['columns'], $request->user());

        return response()->json(['columns' => $cols]);
    }

    /**
     * صفوف جدول المقايسة بحسب الأعمدة الظاهرة (مشتركة بين PDF وExcel).
     *
     * @return list<array{kind:string,cells:list<mixed>}>
     */
    private function boqRows(array $data, array $cols, bool $groupTotals): array
    {
        $rows = [];
        foreach (collect($data['items'])->groupBy('group_no') as $no => $items) {
            foreach ($items as $n => $i) {
                $rows[] = ['kind' => 'item', 'cells' => array_map(fn ($c) => match ($c['key']) {
                    'seq' => $no.'.'.($n + 1),
                    'account' => $n === 0 ? $items[0]['group_name'] : '',
                    'sub_statement' => $i['sub_statement'], 'description' => $i['description'], 'unit' => $i['unit'], 'qty' => $i['qty'],
                    'rate' => $i['unit_price'], 'notes' => $i['notes'], 'total' => round($i['qty'] * $i['unit_price'], 2),
                    default => ((array) $i['extra'])[$c['key']] ?? $c['default'],
                }, $cols)];
            }
            if ($groupTotals) {
                $label = array_search('description', array_column($cols, 'key'), true);
                $label = $label === false ? 0 : $label;
                $cells = array_fill(0, count($cols), '');
                $cells[$label] = 'إجمالي '.$items[0]['group_name'];
                if (($t = array_search('total', array_column($cols, 'key'), true)) !== false) {
                    $cells[$t] = round($items->sum(fn ($i) => $i['qty'] * $i['unit_price']), 2);
                }
                $rows[] = ['kind' => 'gtot', 'cells' => $cells];
            }
        }

        return $rows;
    }

    public function show(Request $request, Client $client)
    {
        $this->guard($request, $client);
        $boq = $this->boqFor($client);
        // مقايسة لم تبدأ: كميات حصر المكتب الفني تظهر جاهزة للتسعير، ولا تُحفظ إلا مع حفظ المستخدم
        if ($boq->items->isEmpty()) {
            $boq->setRelation('items', $client->materials()->orderBy('id')->get()->map(fn ($m) => new \App\Models\ClientBoqItem([
                'group_no' => 1, 'group_name' => 'حصر المكتب الفني', 'description' => trim($m->name.' '.$m->spec), 'unit' => $m->unit, 'qty' => $m->quantity, 'unit_price' => 0,
            ])));
        }

        return Inertia::render('Clients/Boq', [
            'client' => $this->clientPayload($client),
            'contractDocumentUrl' => \App\Http\Controllers\Work\BoqContractController::entryUrl($request->user(), $client),
            'boq' => $this->boqPayload($boq),
            'trades' => array_keys($this->tradeMap()),
            'canEdit' => $request->user()->canBoq('edit'),
            'canGuide' => $request->user()->canBoqGuide(),
            'columns' => BoqColumns::all('boq'),
            'guideColumns' => $request->user()->canBoqGuide() ? BoqColumns::all('boq_guide') : [],
            'columnPerms' => $this->columnPerms($request->user()),
        ]);
    }

    public function update(Request $request, Client $client)
    {
        $this->guard($request, $client);

        $v = $request->validate([
            'number' => 'nullable|string|max:60',
            'issued_at' => 'nullable|date',
            'status' => 'required|in:draft,issued',
            'admin_pct' => 'required|numeric|min:0|max:100',
            'vat_pct' => 'required|numeric|min:0|max:100',
            'discount' => 'nullable|numeric|min:0',
            'supervision_pct' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string',
            'work_type' => 'nullable|string|max:255',
            'project_name' => 'nullable|string|max:150',
            'items' => 'nullable|array',
            'items.*.group_no' => 'required|integer|min:1',
            'items.*.group_name' => 'required|string|max:255',
            'items.*.code' => 'nullable|string|max:60',
            'items.*.description' => 'required|string',
            'items.*.unit' => 'required|string|max:30',
            'items.*.qty' => 'required|numeric|min:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.sub_statement' => 'nullable|string|max:255',
            'items.*.notes' => 'nullable|string|max:2000',
            'items.*.extra' => 'nullable|array',
            'items.*.extra.*' => 'nullable|string|max:1000',
        ], [
            'items.*.group_name.required' => 'اكتب اسم المجموعة قبل الحفظ',
            'items.*.description.required' => 'اكتب بيان الأعمال لكل بند',
            'items.*.unit.required' => 'اكتب الوحدة لكل بند',
        ]);

        DB::transaction(function () use ($client, $v) {
            // shown in the BOQ header; stored on the client so the client page and exports agree
            $names = collect($client->project_names ?? [])->filter()->values()->all();
            $names[0] = trim((string) ($v['project_name'] ?? '')) ?: null;
            $client->update(['activity_type' => $v['work_type'] ?? null, 'project_names' => array_values(array_filter($names))]);
            $boq = $client->boq ?? new ClientBoq(['tenant_id' => $client->tenant_id, 'client_id' => $client->id]);
            $boq->fill([
                'number' => $v['number'] ?? null,
                'issued_at' => $v['issued_at'] ?? null,
                'status' => $v['status'],
                'admin_pct' => $v['admin_pct'],
                'vat_pct' => $v['vat_pct'],
                'discount' => $v['discount'] ?? 0,
                'supervision_pct' => $v['supervision_pct'] ?? null,
                'notes' => $v['notes'] ?? null,
            ]);
            $boq->save();
            if (blank($boq->number)) {
                $boq->update(['number' => sprintf('Q-%s-%04d', now()->year, $boq->id)]);
            }
            $boq->items()->delete();
            foreach (array_values($v['items'] ?? []) as $i => $row) {
                $boq->items()->create([
                    'group_no' => $row['group_no'], 'group_name' => $row['group_name'], 'code' => $row['code'] ?? null,
                    'description' => $row['description'], 'unit' => $row['unit'], 'qty' => $row['qty'],
                    'unit_price' => $row['unit_price'], 'sort' => $i, 'sub_statement' => $row['sub_statement'] ?? null, 'notes' => $row['notes'] ?? null,
                    'extra' => collect($row['extra'] ?? [])->only(collect(BoqColumns::all('boq'))->where('system', false)->pluck('key'))->filter(fn ($x) => filled($x))->all() ?: null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'تم حفظ المقايسة');
    }

    public function export(Request $request, Client $client)
    {
        $this->guard($request, $client);
        $boq = $this->boqFor($client);
        $sections = $request->has('sections')
            ? array_values(array_intersect(self::SECTIONS, (array) $request->query('sections')))
            : self::SECTIONS;
        $has = fn (string $s) => in_array($s, $sections, true);
        $data = $this->boqPayload($boq);

        if (strtolower((string) $request->query('format', 'pdf')) === 'excel') {
            $cols = BoqColumns::visible('boq');
            $nc = count($cols);
            $pad = fn (string $label, mixed $v) => [...array_fill(0, max(0, $nc - 2), ''), $label, $v];
            $rows = [[ModuleSetting::get('boq.company_name', '').' - '.ModuleSetting::get('boq.company_tagline', '')], [ModuleSetting::get('boq.title', '').' '.ModuleSetting::get('boq.subtitle', '')]];
            if ($intro = trim((string) ModuleSetting::get('boq.intro', ''))) {
                $rows[] = [$intro];
            }
            $rows[] = [];
            if ($has('project')) {
                $cp = $this->clientPayload($client);
                foreach ([['كود العميل', $cp['code']], ['اسم العميل', $cp['name']], ['نوع العمل', $cp['work_type']], ['اسم الموقع', $cp['site']], ['المساحة', $cp['area']], ['رقم المقايسة', $data['number']], ['التاريخ', $data['issued_at']]] as $r) {
                    $rows[] = $r;
                }
                $rows[] = [];
            }
            if ($has('items')) {
                foreach ($this->boqRows($data, $cols, $has('group_totals')) as $r) {
                    $rows[] = $r['cells'];
                }
            }
            $t = $data['totals'];
            $rows[] = $pad('إجمالي الأعمال', $t['subtotal']);
            if ($has('taxes')) {
                $rows[] = $pad('المصاريف الإدارية ('.$data['admin_pct'].'%)', $t['admin']);
                $rows[] = $pad('ضريبة القيمة المضافة ('.$data['vat_pct'].'%)', $t['vat']);
            }
            if ($has('discount')) {
                $rows[] = $pad('الخصم', $t['discount']);
            }
            $rows[] = $pad('الإجمالي النهائي', $t['total']);

            foreach (preg_split('/\R/u', (string) ModuleSetting::get('boq.notes', '')) as $l) {
                if (trim($l) !== '') {
                    $rows[] = ['- '.trim($l)];
                }
            }
            if (filled($data['notes'])) {
                $rows[] = ['ملاحظات إضافية: '.$data['notes']];
            }
            $foot = array_filter(array_map(fn ($k) => trim((string) ModuleSetting::get('boq.'.$k, '')), ['footer_address', 'footer_email', 'footer_phone', 'footer_website']));
            if ($foot) {
                $rows[] = [implode(' | ', $foot)];
            }

            return Excel::download(
                new SimpleTableExport(array_column($cols, 'label'), $rows, 'مقايسة'),
                'boq-'.$client->id.'.xlsx'
            );
        }

        $txt = fn (string $k) => (string) ModuleSetting::get('boq.'.$k, '');
        $payload = [
            'texts' => collect(['company_name', 'company_tagline', 'title', 'subtitle', 'intro', 'notes', 'footer_address', 'footer_email', 'footer_phone', 'footer_website'])->mapWithKeys(fn ($k) => [$k => $txt($k)])->all(),
            'boq' => $data,
            'cols' => BoqColumns::visible('boq'),
            'item_rows' => $this->boqRows($data, BoqColumns::visible('boq'), $has('group_totals')),
            'client' => $this->clientPayload($client),
            'sections' => $sections,
            'office_name' => (string) branding()->displayName(),
            'generatedAt' => now()->format('Y-m-d H:i'),
            'logo_data_uri' => PdfExportHelper::logoDataUri(),
        ];

        return PdfExportHelper::downloadPrintQualityPdf('exports.client-boq', $payload, 'exports.client-boq', 'boq-'.$client->id.'.pdf');
    }

    public function guide(Request $request, Client $client)
    {
        abort_unless($request->user()?->canBoqGuide(), 403);
        $this->guard($request, $client);
        $boq = $this->boqFor($client);
        $norm = fn (string $s) => preg_replace('/\s+/u', ' ', trim($s));
        $trades = $this->tradeMap();
        $costPlus = $this->costType($client) === 'cost_plus';
        $center = 'موقع '.$client->name;
        $cols = BoqColumns::visible('boq_guide');
        $heads = array_column($cols, 'label');
        $rows = [];
        $seq = 1;
        foreach ($boq->items->groupBy('group_no') as $no => $items) {
            $name = $items[0]->group_name;
            // unknown trade: fall back to the sub-statements typed on the BOQ rows
            foreach ($trades[$norm($name)] ?? ($items->pluck('sub_statement')->filter()->unique()->values()->all() ?: ['']) as $sub) {
                $vals = ['seq' => $seq++, 'account' => $name, 'cost_center' => $center, 'sub_statement' => $sub, 'expense_type' => '', 'source' => '', 'project_type' => $costPlus ? 'كوست بلس' : 'مقايسة',
                    'supervision_pct' => $boq->supervision_pct !== null ? (float) $boq->supervision_pct : '', 'boq_no' => $no, 'boq_name' => $name];
                $rows[] = array_map(fn ($c) => $vals[$c['key']] ?? $c['default'], $cols);
            }
        }
        $keys = array_column($cols, 'key');

        if (strtolower((string) $request->query('format', 'pdf')) === 'excel') {
            $export = new class($heads, $rows, 'دليل الحسابات', [$keys, BoqAccountGuide::expenseTypes(), BoqAccountGuide::sources()]) extends SimpleTableExport {
                public function __construct(array $h, array $r, string $t, private array $lists)
                {
                    parent::__construct($h, $r, $t);
                }

                public function registerEvents(): array
                {
                    $base = parent::registerEvents()[AfterSheet::class];

                    return [AfterSheet::class => function (AfterSheet $e) use ($base): void {
                        $base($e);
                        $sheet = $e->sheet->getDelegate();
                        $last = max(2, count($this->rows) + 1);
                        [$keys, $types, $srcs] = $this->lists;
                        foreach (['expense_type' => $types, 'source' => $srcs] as $key => $list) {
                            $idx = array_search($key, $keys, true);
                            if (! $list || $idx === false) {
                                continue;
                            }
                            $dv = new DataValidation;
                            $dv->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(false);
                            $dv->setFormula1('"'.str_replace('"', '""', implode(',', $list)).'"');
                            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                            for ($r = 2; $r <= $last; $r++) {
                                $sheet->getCell($col.$r)->setDataValidation(clone $dv);
                            }
                        }
                    }];
                }
            };

            return Excel::download($export, 'boq-guide-'.$client->id.'.xlsx');
        }

        $data = ['heads' => $heads, 'rows' => $rows, 'client' => $this->clientPayload($client), 'office_name' => (string) branding()->displayName(), 'logo_data_uri' => PdfExportHelper::logoDataUri()];

        // عرض الدليل داخل السيستم (نفس تصميم ملف PDF) بدون تنزيل.
        if (strtolower((string) $request->query('format')) === 'view') {
            return view('exports.client-boq-guide', $data);
        }

        return PdfExportHelper::downloadPrintQualityPdf(
            'exports.client-boq-guide',
            $data,
            'exports.client-boq-guide',
            'boq-guide-'.$client->id.'.pdf',
            ['orientation' => 'landscape', 'landscape' => true],
        );
    }
}
