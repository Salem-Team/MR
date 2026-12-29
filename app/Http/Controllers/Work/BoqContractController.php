<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\ModuleSetting;
use App\Models\User;
use App\Services\ClientWorkflowService;
use App\Support\Documents\BoqContractTemplate;
use App\Support\Documents\CostPlusContractTemplate;
use App\Support\Money\ArabicAmountWords;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Platform\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** مستند العقد القابل للتعديل والطباعة لعقود BOQ و Cost Plus (حسب execution_type). */
class BoqContractController extends Controller
{
    /** أنواع العقود التي لها مستند؛ boq_document يخزّن مستند أي منها. */
    public const TYPES = [
        'boq' => [
            'template' => BoqContractTemplate::class, 'setting' => 'boq_document.template', 'title' => 'عقد المقايسة',
            'subject' => 'عقد مقاولات وتنفيذ', 'file' => 'boq-contract', 'export' => 'boq_contract',
        ],
        'cost_plus' => [
            'template' => CostPlusContractTemplate::class, 'setting' => 'cost_plus_document.template', 'title' => 'عقد Cost Plus',
            'subject' => 'عقد مقاولة اشراف هندسي', 'file' => 'cost-plus-contract', 'export' => 'cost_plus_contract',
        ],
    ];

    /** مفاتيح البيانات المسموح بها داخل نص العقد بصيغة {key}. */
    private const FIELDS = [
        'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality',
        'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone',
        'client_name', 'client_nationality', 'client_id_number', 'client_address', 'client_phone', 'client_email',
        'unit_number', 'floor', 'unit_address', 'date', 'total', 'amount_words', 'pct1', 'pct2', 'stage_item',
        'duration', 'company_penalty', 'client_penalty', 'snag_days', 'warranty_years', 'notice_days',
        'unit_type', 'unit_composition', 'fee_pct', 'installments', 'finishing_pct', 'furniture_pct', 'advance', 'design3d_cost',
        'duration_months', 'work_days', 'work_from', 'work_to', 'delivery_months', 'delay_penalty',
    ];

    /** أسماء الفراغات في وضع التعديل (لقارئ الشاشة والتلميح). */
    private const LABELS = [
        'company_name' => 'اسم الشركة', 'company_register' => 'السجل التجاري', 'company_tax_card' => 'البطاقة الضريبية', 'company_address' => 'مقر الشركة',
        'company_rep_name' => 'ممثل الشركة', 'company_rep_nationality' => 'جنسية الممثل', 'company_rep_religion' => 'ديانة الممثل',
        'company_rep_national_id' => 'الرقم القومي للممثل', 'company_rep_title' => 'صفة الممثل', 'company_rep_phone' => 'هاتف الممثل',
        'client_name' => 'اسم العميل', 'client_nationality' => 'جنسية العميل', 'client_id_number' => 'الرقم القومي / جواز السفر',
        'client_address' => 'عنوان العميل', 'client_phone' => 'هاتف العميل', 'client_email' => 'بريد العميل',
        'unit_number' => 'رقم الوحدة', 'floor' => 'الدور', 'unit_address' => 'عنوان العقار', 'date' => 'تاريخ العقد', 'total' => 'إجمالي المقايسة',
        'amount_words' => 'المبلغ كتابةً', 'pct1' => 'نسبة الدفعة المقدمة', 'pct2' => 'نسبة الدفعة الثانية', 'stage_item' => 'الدفعة الثانية عند بند رقم',
        'duration' => 'مدة التنفيذ', 'company_penalty' => 'غرامة تأخير الشركة', 'client_penalty' => 'غرامة تأخير العميل',
        'snag_days' => 'مهلة تدارك الملاحظات', 'warranty_years' => 'سنوات الضمان', 'notice_days' => 'مهلة تصحيح الإخلال',
        'unit_type' => 'نوع الوحدة', 'unit_composition' => 'مكونات الوحدة', 'fee_pct' => 'نسبة الطرف الثاني', 'installments' => 'عدد الدفعات',
        'finishing_pct' => 'نسبة التشطيب', 'furniture_pct' => 'نسبة الفرش والأجهزة', 'advance' => 'الدفعة المقدمة (بالألف)', 'design3d_cost' => 'تكلفة التصميم ثلاثي الأبعاد',
        'duration_months' => 'مدة التنفيذ بالأشهر', 'work_days' => 'أيام العمل الفعلية', 'work_from' => 'بداية ساعات العمل', 'work_to' => 'نهاية ساعات العمل',
        'delivery_months' => 'مدة التسليم بالأشهر', 'delay_penalty' => 'غرامة التأخير الأسبوعية',
    ];

    /** تُحسب من البيانات ولا تُكتب يدوياً. */
    private const DERIVED = ['day_name', 'amount1', 'amount2', 'amount3'];

    /** ما يُحفظ في القالب الافتراضي (بيانات العميل والوحدة والمبالغ تبقى خاصة بكل عقد). */
    private const TEMPLATE_FIELDS = [
        'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality',
        'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone',
        'pct1', 'pct2', 'duration', 'company_penalty', 'client_penalty', 'snag_days', 'warranty_years', 'notice_days',
        'finishing_pct', 'furniture_pct', 'design3d_cost', 'duration_months', 'work_days', 'work_from', 'work_to', 'delivery_months', 'delay_penalty',
    ];

    /** نوع مستند العميل حسب طريقة التسعير المسجلة في الاجتماع. */
    public static function typeFor(Client $client): string
    {
        return (app(ClientWorkflowService::class)->meetingMeta($client)['cost_type'] ?? null) === 'cost_plus' ? 'cost_plus' : 'boq';
    }

    /** رابط زر العقد في صفحة مقايسة العميل ورحلته؛ null لمن لا يملك صلاحية العقود. */
    public static function entryUrl(User $user, Client $client): ?string
    {
        if ($user->role === 'client' || $user->isMoneyBlind() || ! $user->can('work.contracts.view')) {
            return null;
        }
        $id = Contract::where('client_id', $client->id)->where('execution_type', self::typeFor($client))->latest('id')->value('id');
        if ($id) {
            return route('work.contracts.boq-document.show', $id);
        }

        return $user->can('work.contracts.create')
            ? route('work.boq-contract.start', $client)
            : null;
    }

    /** زر «عرض العقد» في رحلة العميل: يفتح شكل العقد مباشرة، وينشئ المسودة أولاً لو مفيش. */
    public function start(Request $request, Client $client): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        $this->authorize('view', $client);
        abort_if($user->role === 'client' || $user->isMoneyBlind(), 403);
        $type = $request->validate(['type' => ['nullable', 'in:boq,cost_plus']])['type'] ?? self::typeFor($client);
        $contract = Contract::where('client_id', $client->id)->where('execution_type', $type)->latest('id')->first();
        if (! $contract) {
            abort_unless($user->can('work.contracts.create'), 403);
            $contract = Contract::create([
                'contract_number' => 'CNT-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'subject' => self::TYPES[$type]['subject'].' — '.$client->name,
                'client_id' => $client->id,
                'party_type' => 'client',
                'party_id' => $client->id,
                'execution_type' => $type,
                // قيمة عقد المقايسة هي إجماليها
                'value' => $type === 'boq' ? $client->boq?->totals()['total'] : null,
                'type' => 'other',
                'currency' => 'EGP',
                'status' => 'draft',
                'created_by' => $user->id,
            ]);
            ClientActivity::log($client->id, $user->id, 'contract_created', 'تم إنشاء عقد: '.$contract->contract_number, 'Contract', $contract->id);
        }

        return redirect()->route('work.contracts.boq-document.show', $contract);
    }

    public function show(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);

        return Inertia::render('Work/Contracts/BoqDocument', [
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'client_id' => $contract->client_id,
                'client_name' => $contract->client?->name,
            ],
            'title' => self::TYPES[$contract->execution_type]['title'],
            'document' => $this->document($contract),
            'auto' => $this->auto($contract),
            'canEdit' => $request->user()->can('work.contracts.edit'),
            'canSaveTemplate' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function update(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        // saveQuietly: نص المستند لا يغيّر العقد نفسه (لا فتح مشروع تلقائي)
        $contract->forceFill(['boq_document' => $this->validated($request) + ['kind' => $contract->execution_type]])->saveQuietly();

        return back()->with('success', 'تم حفظ '.self::TYPES[$contract->execution_type]['title']);
    }

    public function template(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        abort_unless($request->user()->can('settings.system.edit'), 403);
        $doc = $this->validated($request);
        $doc['fields'] = array_intersect_key($doc['fields'], array_flip(self::TEMPLATE_FIELDS));
        ModuleSetting::set(self::TYPES[$contract->execution_type]['setting'], $doc);

        return back()->with('success', 'تم حفظ القالب الافتراضي للعقود القادمة');
    }

    public function preview(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);

        $edit = $request->boolean('edit') && $request->user()->can('work.contracts.edit');

        return response()->view('work.contracts.boq-document', $this->viewData($contract, PdfExportHelper::fontFaceCssCairo(), edit: $edit));
    }

    /** للمحرر: القيم المشتقة من البيانات غير المحفوظة، ومعها شكل المستند عند تغيّر البنود. */
    public function render(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        $doc = $this->validated($request);
        $doc['fields'] = array_merge(array_fill_keys(self::FIELDS, ''), $doc['fields']);

        return response()->json([
            'values' => $this->values($doc['fields']),
            'html' => $request->boolean('html')
                ? view('work.contracts.boq-document', $this->viewData($contract, '', $doc, true))->render()
                : null,
        ]);
    }

    public function pdf(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        $name = branding()->exportFilename(self::TYPES[$contract->execution_type]['export'].'_'.$contract->contract_number, 'pdf');

        return PdfExportHelper::pdfDownloadResponse($this->pdfBytes($contract), $name);
    }

    public function storeClientDocument(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        abort_unless($contract->client, 422, 'العقد غير مرتبط بعميل');

        $bytes = $this->pdfBytes($contract);
        $filename = time().'_'.Str::random(10).'.pdf';
        $path = 'clients/documents/'.$filename;
        Storage::disk('public')->put($path, $bytes);

        $type = self::TYPES[$contract->execution_type];
        $name = $type['title'].' '.$contract->contract_number;
        ClientDocument::create([
            'client_id' => $contract->client_id,
            'name' => $name,
            'filename' => $filename,
            'original_filename' => $type['file'].'-'.$contract->contract_number.'.pdf',
            'file_path' => $path,
            'file_size' => strlen($bytes),
            'mime_type' => 'application/pdf',
            'file_type' => ClientDocument::CONTRACT_TYPE,
            'uploaded_by' => $request->user()->id,
        ]);
        ClientActivity::log($contract->client_id, $request->user()->id, 'document_uploaded', 'تم رفع مستند: '.$name, 'ClientDocument');

        return back()->with('success', 'تم حفظ العقد في مستندات العميل');
    }

    private function guard(Request $request, Contract $contract): void
    {
        // المستند يحمل بيانات ممثل الشركة، فلا يُفتح من حسابات بوابة العملاء
        abort_if($request->user()->role === 'client', 403);
        abort_unless(isset(self::TYPES[$contract->execution_type]), 404);
    }

    private function defaultDocument(string $type): array
    {
        $defaults = self::TYPES[$type]['template']::defaults();
        $saved = (array) ModuleSetting::get(self::TYPES[$type]['setting'], []);

        return array_merge($defaults, $saved, ['fields' => array_merge($defaults['fields'], $saved['fields'] ?? [])]);
    }

    /** المحفوظ على العقد، وإلا القالب الافتراضي مملوءاً من العميل والمقايسة. */
    private function document(Contract $contract): array
    {
        $doc = $contract->boq_document;
        // مستند محفوظ لنوع آخر (تغيّر نوع العقد بعد الحفظ) لا يُعرض
        if (! $doc || ($doc['kind'] ?? 'boq') !== $contract->execution_type) {
            $doc = $this->defaultDocument($contract->execution_type);
            $doc['fields'] = array_merge($doc['fields'], array_filter($this->auto($contract), fn ($v) => $v !== ''));
        }
        $doc['fields'] = array_merge(array_fill_keys(self::FIELDS, ''), array_map('strval', $doc['fields']));

        return $doc;
    }

    /** @return array<string, string> */
    private function auto(Contract $contract): array
    {
        $client = $contract->client;
        $boq = $client?->boq()->with('items')->first();
        // المبلغ «المقدر» يُقرّب للجنيه حتى يطابق التفقيط
        $total = round((float) ($boq?->totals()['total'] ?: $contract->value));

        return array_map('strval', [
            'client_name' => $client?->name,
            'client_phone' => $client?->phone,
            'client_email' => $client?->email,
            'client_address' => $client?->address,
            'unit_address' => $client?->unit_location ?: $client?->visit_location,
            'total' => $total > 0 ? $total : '',
            'date' => ($contract->start_date ?? now())->format('Y-m-d'),
            'unit_type' => $client?->unit_type,
            // نسبة العقد (Cost Plus فقط) تملأ نسبة البند الخامس ونسبة التشطيب
            'fee_pct' => $pct = $contract->fee_percent !== null ? (float) $contract->fee_percent : '',
            'finishing_pct' => $pct,
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'basmala' => ['nullable', 'string', 'max:255'],
            'sign_first' => ['nullable', 'string', 'max:100'],
            'sign_second' => ['nullable', 'string', 'max:100'],
            'fields' => ['required', 'array:'.implode(',', self::FIELDS)],
            'fields.*' => ['nullable', 'max:500'],
            'fields.date' => ['nullable', 'date'],
            'fields.total' => ['nullable', 'numeric', 'min:0'],
            'fields.pct1' => ['nullable', 'numeric', 'between:0,100'],
            'fields.pct2' => ['nullable', 'numeric', 'between:0,100'],
            'fields.fee_pct' => ['nullable', 'numeric', 'between:0,100'],
            'fields.finishing_pct' => ['nullable', 'numeric', 'between:0,100'],
            'fields.furniture_pct' => ['nullable', 'numeric', 'between:0,100'],
            'sections' => ['required', 'array', 'max:100'],
            'sections.*.heading' => ['nullable', 'string', 'max:255'],
            'sections.*.body' => ['nullable', 'string', 'max:20000'],
        ]);
        $data['fields'] = array_map('strval', $data['fields']);
        $data['sections'] = array_values(array_map(fn ($s) => ['heading' => (string) ($s['heading'] ?? ''), 'body' => (string) ($s['body'] ?? '')], $data['sections']));

        return array_map(fn ($v) => $v ?? '', $data);
    }

    /** قيم {key} كما تُطبع؛ الفارغ يُطبع نقاطاً. */
    private function values(array $fields): array
    {
        $money = fn (float $n) => number_format($n, floor($n) === $n ? 0 : 2);
        $v = $fields;
        $date = ($fields['date'] ?? '') !== '' ? Carbon::parse($fields['date']) : null;
        $v['date'] = $date?->format('d / m / Y') ?? '';
        $v['day_name'] = $date?->locale('ar')->dayName ?? '';
        if (is_numeric($fields['total'] ?? null)) {
            $total = (float) $fields['total'];
            $a1 = round($total * (float) $fields['pct1'] / 100, 2);
            $a2 = round($total * (float) $fields['pct2'] / 100, 2);
            $v['total'] = $money($total);
            $v['amount1'] = $money($a1);
            $v['amount2'] = $money($a2);
            $v['amount3'] = $money(max(0, round($total - $a1 - $a2, 2)));
            if (($v['amount_words'] ?? '') === '') {
                // النص الأصلي يحيط التفقيط بـ«فقط … جنيه مصري لا غير»
                $v['amount_words'] = (string) preg_replace('/^فقط | جنيهاً مصرياً.*$/u', '', ArabicAmountWords::format(round($total), 'EGP'));
            }
        }

        return $v;
    }

    /**
     * تنسيق النص العادي تلقائياً: «- » بند مرقّم، «اسم : قيمة» صف بيانات (أكثر من قيمة تفصلها مسافتان)،
     * وسطر يبدأ بـ«أولاً/ثانياً» أو قصير ينتهي بنقطتين عنوان فرعي. غير ذلك فقرة.
     * في وضع التعديل يحمل كل سطر رقمه، وعلامات التنسيق المحذوفة من العرض (data-g) ليُعاد تركيبه كنص.
     */
    private function lines(string $body, \Closure $fill, bool $edit): array
    {
        $n = 0;
        $out = [];
        $glue = fn (string $text) => $edit && $text !== '' ? '<i data-g="'.e($text).'"></i>' : '';
        $source = array_filter(array_map('trim', explode("\n", $body)), 'strlen');
        // البند الفارغ يحتاج سطراً يُكتب فيه
        foreach ($source ?: ($edit ? [''] : []) as $i => $line) {
            if (str_starts_with($line, '- ') || ($edit && $line === '-')) {
                $out[] = ['i' => $i, 'type' => 'item', 'n' => ++$n, 'html' => $glue('- ').$fill(substr($line, 2))];

                continue;
            }
            if (preg_match('/^(اولاً|أولاً|ثانياً|ثالثاً)/u', $line) || (mb_strlen($line) <= 60 && preg_match('/:-?$/u', $line))) {
                $n = 0;
                preg_match('/\s*:-?$/u', $line, $end);
                $suffix = $end[0] ?? '';
                $out[] = ['i' => $i, 'type' => 'sub', 'html' => $fill(substr($line, 0, strlen($line) - strlen($suffix))).$glue($suffix)];

                continue;
            }
            $cells = [];
            // السطر الذي فيه «،» جملة وليس بيانات
            foreach (str_contains($line, '،') ? [''] : preg_split('/\t|\s{2,}/u', $line) as $part) {
                if (! preg_match('/^([^:،{}]{2,30}?)\s*:\s*(.+)$/u', $part, $m)) {
                    $cells = [];
                    break;
                }
                $cells[] = [$glue($cells ? '    ' : '').$fill($m[1]), $glue(' : ').$fill($m[2])];
            }
            $out[] = $cells ? ['i' => $i, 'type' => 'row', 'cells' => $cells] : ['i' => $i, 'type' => 'p', 'html' => $fill($line)];
        }

        return $out;
    }

    /** سطر وضع التعديل: نص قابل للكتابة وفراغات مربوطة بالبيانات، وكل ما يكتبه المستخدم مهرَّب. */
    private function editable(string $line, array $values, array $fields): string
    {
        $text = fn (string $t) => '<span data-t contenteditable="plaintext-only">'.e($t).'</span>';
        $html = '';
        $plain = '';
        foreach (preg_split('/(\{[a-z0-9_]+\})/', $line, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            $key = preg_match('/^\{([a-z0-9_]+)\}$/', $part, $m) ? $m[1] : '';
            $derived = in_array($key, self::DERIVED, true);
            if (! $derived && ! isset(self::LABELS[$key])) {
                $plain .= $part;

                continue;
            }
            $html .= $plain === '' ? '' : $text($plain);
            $plain = '';
            $html .= match (true) {
                $derived => '<span class="f" data-v="'.$key.'">'.e($values[$key] ?? '').'</span>',
                $key === 'date' => '<input type="date" class="f" data-key="date" aria-label="'.self::LABELS[$key].'" value="'.e($fields['date']).'">',
                default => '<span class="f" data-key="'.$key.'" role="textbox" aria-label="'.self::LABELS[$key].'" title="'.self::LABELS[$key].'" contenteditable="plaintext-only" spellcheck="false">'.e($values[$key] ?? '').'</span>',
            };
        }

        return $html.($plain === '' && $html !== '' ? '' : $text($plain));
    }

    private function viewData(Contract $contract, string $fontCss, ?array $doc = null, bool $edit = false): array
    {
        $doc ??= $this->document($contract);
        $values = $this->values($doc['fields']);
        $fill = $edit
            ? fn (string $line) => $this->editable($line, $values, $doc['fields'])
            : fn (string $line) => preg_replace_callback('/\{([a-z0-9_]+)\}/', function ($m) use ($values) {
                $value = (string) ($values[$m[1]] ?? '');

                return $value !== '' ? '<b>'.e($value).'</b>' : '....................';
            }, e($line));

        $sections = array_map(fn ($s) => [
            'heading' => $s['heading'],
            'lines' => $this->lines($s['body'], $fill, $edit),
        ], $doc['sections']);

        // صور بطاقة المعاينة؛ الغلاف يحمل شعار الشركة الأصلية فلا يظهر داخل المستأجرين
        $image = fn (string $name) => is_file($path = public_path("images/inspection/{$name}.jpg"))
            ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path))
            : '';

        return [
            'edit' => $edit, 'company' => $edit ? $this->editable('{company_name}', $values, $doc['fields']) : e($doc['fields']['company_name']),
            'doc' => $doc, 'sections' => $sections, 'fontCss' => $fontCss, 'logo' => PdfExportHelper::logoDataUri(),
            'cover' => Tenancy::current() ? '' : $image('header'),
        ];
    }

    public function pdfBytes(Contract $contract): string
    {
        return PdfExportHelper::printQualityBytes(
            'work.contracts.boq-document',
            $this->viewData($contract, PdfExportHelper::fontFaceCssCairo()),
            fn (): string => (string) PdfExportHelper::loadPdfFromHtml(
                view('work.contracts.boq-document', $this->viewData($contract, PdfExportHelper::fontFaceCssForDompdf()))->render()
            )->output(),
        );
    }
}
