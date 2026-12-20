<?php

namespace App\Http\Controllers;

use App\Exports\SimpleTableExport;
use App\Models\Client;
use App\Models\ClientAssignment;
use App\Models\ClientBoq;
use App\Models\ModuleSetting;
use App\Support\Boq\BoqAccountGuide;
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
        $a = ClientAssignment::where('client_id', $client->id)->where('stage', 'meeting')->latest('id')->first();

        return $a?->meta['cost_type'] ?? null;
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
        ];
    }

    public function show(Request $request, Client $client)
    {
        $this->guard($request, $client);

        return Inertia::render('Clients/Boq', [
            'client' => $this->clientPayload($client),
            'boq' => $this->boqPayload($this->boqFor($client)),
            'trades' => array_keys($this->tradeMap()),
            'canEdit' => $request->user()->canBoq('edit'),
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
            'items' => 'nullable|array',
            'items.*.group_no' => 'required|integer|min:1',
            'items.*.group_name' => 'required|string|max:255',
            'items.*.code' => 'nullable|string|max:60',
            'items.*.description' => 'required|string',
            'items.*.unit' => 'required|string|max:30',
            'items.*.qty' => 'required|numeric|min:0',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($client, $v) {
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
                    'unit_price' => $row['unit_price'], 'sort' => $i,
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
            $rows = [[ModuleSetting::get('boq.company_name', '').' - '.ModuleSetting::get('boq.company_tagline', '')], [ModuleSetting::get('boq.title', '').' '.ModuleSetting::get('boq.subtitle', '')]];
            if ($intro = trim((string) ModuleSetting::get('boq.intro', ''))) {
                $rows[] = [$intro];
            }
            $rows[] = [];
            if ($has('project')) {
                $rows[] = ['رقم المقايسة', $data['number'], 'التاريخ', $data['issued_at'], 'العميل', $client->name, 'الموقع', $client->unit_location ?: $client->address];
                $rows[] = [];
            }
            if ($has('items')) {
                $byGroup = collect($data['items'])->groupBy('group_no');
                foreach ($byGroup as $no => $items) {
                    $rows[] = [$no.'. '.$items[0]['group_name']];
                    foreach ($items as $n => $i) {
                        $rows[] = [$no.'.'.($n + 1), $i['code'], $i['description'], $i['unit'], $i['qty'], $i['unit_price'], round($i['qty'] * $i['unit_price'], 2)];
                    }
                    if ($has('group_totals')) {
                        $rows[] = ['', '', 'إجمالي '.$items[0]['group_name'], '', '', '', round($items->sum(fn ($i) => $i['qty'] * $i['unit_price']), 2)];
                    }
                }
            }
            $t = $data['totals'];
            $rows[] = ['', '', 'إجمالي الأعمال', '', '', '', $t['subtotal']];
            if ($has('taxes')) {
                $rows[] = ['', '', 'المصاريف الإدارية ('.$data['admin_pct'].'%)', '', '', '', $t['admin']];
                $rows[] = ['', '', 'ضريبة القيمة المضافة ('.$data['vat_pct'].'%)', '', '', '', $t['vat']];
            }
            if ($has('discount')) {
                $rows[] = ['', '', 'الخصم', '', '', '', $t['discount']];
            }
            $rows[] = ['', '', 'الإجمالي النهائي', '', '', '', $t['total']];

            foreach (preg_split('/\R/u', (string) ModuleSetting::get('boq.notes', '')) as $l) {
                if (trim($l) !== '') {
                    $rows[] = ['', '', '- '.trim($l)];
                }
            }
            if (filled($data['notes'])) {
                $rows[] = ['', '', 'ملاحظات إضافية: '.$data['notes']];
            }
            $foot = array_filter(array_map(fn ($k) => trim((string) ModuleSetting::get('boq.'.$k, '')), ['footer_address', 'footer_email', 'footer_phone', 'footer_website']));
            if ($foot) {
                $rows[] = [implode(' | ', $foot)];
            }

            return Excel::download(
                new SimpleTableExport(['م', 'كود البند', 'وصف الأعمال', 'الوحدة', 'الكمية', 'سعر الوحدة', 'الإجمالي'], $rows, 'مقايسة'),
                'boq-'.$client->id.'.xlsx'
            );
        }

        $txt = fn (string $k) => (string) ModuleSetting::get('boq.'.$k, '');
        $payload = [
            'texts' => collect(['company_name', 'company_tagline', 'title', 'subtitle', 'intro', 'notes', 'footer_address', 'footer_email', 'footer_phone', 'footer_website'])->mapWithKeys(fn ($k) => [$k => $txt($k)])->all(),
            'boq' => $data,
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
        $this->guard($request, $client);
        $boq = $this->boqFor($client);
        $norm = fn (string $s) => preg_replace('/\s+/u', ' ', trim($s));
        $trades = $this->tradeMap();
        $costPlus = $this->costType($client) === 'cost_plus';
        $center = 'موقع '.$client->name;
        $rows = [];
        $seq = 1;
        foreach ($boq->items->groupBy('group_no') as $no => $items) {
            $name = $items[0]->group_name;
            $subs = $trades[$norm($name)] ?? [''];
            foreach ($subs as $sub) {
                $rows[] = [$seq++, $name, $center, $sub, '', '', $costPlus ? 'كوست بلس' : 'مقايسة', $boq->supervision_pct !== null ? (float) $boq->supervision_pct : '', $no, $name];
            }
        }
        $heads = ['التسلسل', 'الحساب', 'مركز التكلفة', 'البيان الفرعي', 'نوع الصرف', 'جهة الصرف', 'نوع المشروع', 'نسبة الإشراف', 'رقم البند في المقايسة', 'اسم البند في المقايسة'];

        if (strtolower((string) $request->query('format', 'pdf')) === 'excel') {
            $export = new class($heads, $rows, 'دليل الحسابات', BoqAccountGuide::expenseTypes(), BoqAccountGuide::sources()) extends SimpleTableExport {
                public function __construct(array $h, array $r, string $t, private array $types, private array $srcs)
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
                        foreach ([['E', $this->types], ['F', $this->srcs]] as [$col, $list]) {
                            if (! $list) {
                                continue;
                            }
                            $dv = new DataValidation;
                            $dv->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(false);
                            $dv->setFormula1('"'.str_replace('"', '""', implode(',', $list)).'"');
                            for ($r = 2; $r <= $last; $r++) {
                                $sheet->getCell($col.$r)->setDataValidation(clone $dv);
                            }
                        }
                    }];
                }
            };

            return Excel::download($export, 'boq-guide-'.$client->id.'.xlsx');
        }

        return PdfExportHelper::downloadPrintQualityPdf(
            'exports.client-boq-guide',
            ['heads' => $heads, 'rows' => $rows, 'client' => $this->clientPayload($client), 'office_name' => (string) branding()->displayName(), 'logo_data_uri' => PdfExportHelper::logoDataUri()],
            'exports.client-boq-guide',
            'boq-guide-'.$client->id.'.pdf',
            ['orientation' => 'landscape', 'landscape' => true],
        );
    }
}
