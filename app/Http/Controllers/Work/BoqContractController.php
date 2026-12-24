<?php

namespace App\Http\Controllers\Work;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\ClientDocument;
use App\Models\Contract;
use App\Models\ModuleSetting;
use App\Models\User;
use App\Support\Documents\BoqContractTemplate;
use App\Support\Money\ArabicAmountWords;
use App\Support\Pdf\PdfExportHelper;
use App\Support\Platform\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** عقد المقاولات (المقايسة): مستند قابل للتعديل والطباعة لعقود BOQ. */
class BoqContractController extends Controller
{
    private const TEMPLATE_KEY = 'boq_document.template';

    /** مفاتيح البيانات المسموح بها داخل نص العقد بصيغة {key}. */
    private const FIELDS = [
        'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality',
        'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone',
        'client_name', 'client_nationality', 'client_id_number', 'client_address', 'client_phone', 'client_email',
        'unit_number', 'floor', 'unit_address', 'date', 'total', 'amount_words', 'pct1', 'pct2', 'stage_item',
        'duration', 'company_penalty', 'client_penalty', 'snag_days', 'warranty_years', 'notice_days',
    ];

    /** ما يُحفظ في القالب الافتراضي (بيانات العميل والوحدة والمبالغ تبقى خاصة بكل عقد). */
    private const TEMPLATE_FIELDS = [
        'company_name', 'company_register', 'company_tax_card', 'company_address', 'company_rep_name', 'company_rep_nationality',
        'company_rep_religion', 'company_rep_national_id', 'company_rep_title', 'company_rep_phone',
        'pct1', 'pct2', 'duration', 'company_penalty', 'client_penalty', 'snag_days', 'warranty_years', 'notice_days',
    ];

    /** رابط زر «عقد المقايسة» في صفحة مقايسة العميل؛ null لمن لا يملك صلاحية العقود. */
    public static function entryUrl(User $user, Client $client): ?string
    {
        if ($user->role === 'client' || $user->isMoneyBlind() || ! $user->can('work.contracts.view')) {
            return null;
        }
        $id = Contract::where('client_id', $client->id)->where('execution_type', 'boq')->latest('id')->value('id');
        if ($id) {
            return route('work.contracts.boq-document.show', $id);
        }

        return $user->can('work.contracts.create')
            ? route('work.contracts.create', ['client_id' => $client->id, 'execution_type' => 'boq'])
            : null;
    }

    /** زر «عرض العقد» في رحلة العميل: يفتح شكل العقد مباشرة، وينشئ المسودة أولاً لو مفيش. */
    public function start(Request $request, Client $client): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        $this->authorize('view', $client);
        abort_if($user->role === 'client' || $user->isMoneyBlind(), 403);
        $contract = Contract::where('client_id', $client->id)->where('execution_type', 'boq')->latest('id')->first();
        if (! $contract) {
            abort_unless($user->can('work.contracts.create'), 403);
            $contract = Contract::create([
                'contract_number' => 'CNT-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'subject' => 'عقد مقاولات وتنفيذ — '.$client->name,
                'client_id' => $client->id,
                'party_type' => 'client',
                'party_id' => $client->id,
                'execution_type' => 'boq',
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

        $document = $this->document($contract);

        return Inertia::render('Work/Contracts/BoqDocument', [
            'contract' => [
                'id' => $contract->id,
                'contract_number' => $contract->contract_number,
                'client_id' => $contract->client_id,
                'client_name' => $contract->client?->name,
            ],
            'document' => $document,
            // القيم كما تُطبع، لعرضها داخل محرر البنود بدل {key}
            'values' => $this->values($document['fields']),
            'auto' => $this->auto($contract),
            'canEdit' => $request->user()->can('work.contracts.edit'),
            'canSaveTemplate' => $request->user()->can('settings.system.edit'),
        ]);
    }

    public function update(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        // saveQuietly: نص المستند لا يغيّر العقد نفسه (لا فتح مشروع تلقائي)
        $contract->forceFill(['boq_document' => $this->validated($request)])->saveQuietly();

        return back()->with('success', 'تم حفظ عقد المقايسة');
    }

    public function template(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        abort_unless($request->user()->can('settings.system.edit'), 403);
        $doc = $this->validated($request);
        $doc['fields'] = array_intersect_key($doc['fields'], array_flip(self::TEMPLATE_FIELDS));
        ModuleSetting::set(self::TEMPLATE_KEY, $doc);

        return back()->with('success', 'تم حفظ القالب الافتراضي للعقود القادمة');
    }

    public function preview(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);

        return response()->view('work.contracts.boq-document', $this->viewData($contract, PdfExportHelper::fontFaceCssCairo()));
    }

    public function pdf(Request $request, Contract $contract)
    {
        $this->guard($request, $contract);
        $name = branding()->exportFilename('boq_contract_'.$contract->contract_number, 'pdf');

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

        $name = 'عقد المقايسة '.$contract->contract_number;
        ClientDocument::create([
            'client_id' => $contract->client_id,
            'name' => $name,
            'filename' => $filename,
            'original_filename' => 'boq-contract-'.$contract->contract_number.'.pdf',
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
        abort_unless($contract->execution_type === 'boq', 404);
    }

    private function defaultDocument(): array
    {
        $defaults = BoqContractTemplate::defaults();
        $saved = (array) ModuleSetting::get(self::TEMPLATE_KEY, []);

        return array_merge($defaults, $saved, ['fields' => array_merge($defaults['fields'], $saved['fields'] ?? [])]);
    }

    /** المحفوظ على العقد، وإلا القالب الافتراضي مملوءاً من العميل والمقايسة. */
    private function document(Contract $contract): array
    {
        $doc = $contract->boq_document;
        if (! $doc) {
            $doc = $this->defaultDocument();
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
     */
    private function lines(string $body, \Closure $fill): array
    {
        $n = 0;
        $out = [];
        foreach (array_filter(array_map('trim', explode("\n", $body)), 'strlen') as $line) {
            if (str_starts_with($line, '- ')) {
                $out[] = ['type' => 'item', 'n' => ++$n, 'html' => $fill(substr($line, 2))];

                continue;
            }
            if (preg_match('/^(اولاً|أولاً|ثانياً|ثالثاً)/u', $line) || (mb_strlen($line) <= 60 && preg_match('/:-?$/u', $line))) {
                $n = 0;
                $out[] = ['type' => 'sub', 'html' => $fill((string) preg_replace('/\s*:-?$/u', '', $line))];

                continue;
            }
            $cells = [];
            // السطر الذي فيه «،» جملة وليس بيانات
            foreach (str_contains($line, '،') ? [''] : preg_split('/\t|\s{2,}/u', $line) as $part) {
                if (! preg_match('/^([^:،{}]{2,30}?)\s*:\s*(.+)$/u', $part, $m)) {
                    $cells = [];
                    break;
                }
                $cells[] = [$m[1], $fill($m[2])];
            }
            $out[] = $cells ? ['type' => 'row', 'cells' => $cells] : ['type' => 'p', 'html' => $fill($line)];
        }

        return $out;
    }

    private function viewData(Contract $contract, string $fontCss): array
    {
        $doc = $this->document($contract);
        $values = $this->values($doc['fields']);
        $fill = fn (string $line) => preg_replace_callback('/\{([a-z0-9_]+)\}/', function ($m) use ($values) {
            $value = (string) ($values[$m[1]] ?? '');

            return $value !== '' ? '<b>'.e($value).'</b>' : '....................';
        }, e($line));

        $sections = array_map(fn ($s) => [
            'heading' => $s['heading'],
            'lines' => $this->lines($s['body'], $fill),
        ], $doc['sections']);

        // صور بطاقة المعاينة؛ الغلاف يحمل شعار الشركة الأصلية فلا يظهر داخل المستأجرين
        $image = fn (string $name) => is_file($path = public_path("images/inspection/{$name}.jpg"))
            ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path))
            : '';

        return [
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
