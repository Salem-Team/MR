<?php

namespace App\Imports;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\CrmOption;
use App\Models\LeadStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * يقرأ كل أوراق الملف: صف العناوين يُحدد بمحتواه (قد يسبقه عنوان بالتاريخ)،
 * وصفوف «اليوم d/m/Y» تحدد تاريخ إنشاء العملاء التالين لها.
 */
class ClientsImport
{
    /** العمود => العناوين المقبولة بعد التطبيع */
    private const HEADERS = [
        'name' => ['اسم العميل', 'الاسم', 'name'],
        'phone' => ['رقم التليفون', 'رقم الهاتف', 'الهاتف', 'phone'],
        'unit_type' => ['نوع الوحده'],
        'unit_location' => ['مكان الوحده'],
        'unit_finishing' => ['حاله الوحده'],
        'unit_area' => ['مساحه الوحده'],
        'source' => ['اسم المنصه', 'المصدر'],
        'notes' => ['الملاحظات', 'ملاحظات', 'نتيجه المكالمه', 'notes'],
        'email' => ['البريد الالكتروني', 'email'],
        'company' => ['اسم الشركه', 'company', 'company_name'],
        'address' => ['العنوان', 'address'],
        'tax_number' => ['الرقم الضريبي', 'tax_number'],
        'status' => ['الحاله', 'الحاله (active/inactive)', 'status'],
        'whatsapp' => ['whatsapp'],
        'facebook' => ['facebook'],
        'instagram' => ['instagram'],
    ];

    /** كتابات شائعة لأسماء المنصات (بعد التطبيع) */
    private const SOURCE_ALIASES = ['انستجرام' => 'انستغرام', 'انستقرام' => 'انستغرام'];

    private int $created = 0;

    private int $merged = 0;

    private array $errors = [];

    /** @var array<string, int> عدد صفوف العملاء في كل ورقة */
    private array $sheetRows = [];

    /** @var array<string, int> الهاتف الموحد => رقم العميل */
    private array $phones = [];

    /** @var array<int, true> عملاء أنشأهم هذا الملف */
    private array $createdIds = [];

    private array $defaults = [];

    public function __construct(private User $user) {}

    // shortcut: الاستيراد داخل طلب الويب؛ انقله إلى job إذا تجاوزت الملفات بضعة آلاف صف.
    public function import(string $path): void
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);

        $this->defaults = [
            'branch_id' => $this->user->shouldScopeQueriesToBranch()
                ? $this->user->branch_id
                : Branch::query()->orderBy('name')->value('id'),
            'lead_status_id' => LeadStatus::query()->where('is_default', true)->value('id'),
            'status' => 'active',
        ];
        foreach (Client::query()->whereNotNull('phone')->orderBy('id')->toBase()->get(['id', 'phone']) as $client) {
            if ($phone = self::phone($client->phone)) {
                $this->phones[$phone] ??= (int) $client->id;
            }
        }

        $sheets = $reader->load($path)->getAllSheets();
        foreach ($sheets as $sheet) {
            $this->importSheet($sheet);
        }
    }

    public function result(): array
    {
        return ['created' => $this->created, 'merged' => $this->merged, 'sheets' => $this->sheetRows, 'errors' => $this->errors];
    }

    private function importSheet(Worksheet $sheet): void
    {
        $title = $sheet->getTitle();
        $rows = $sheet->rangeToArray('A1:'.$sheet->getHighestDataColumn().$sheet->getHighestDataRow(), null, true, false);
        $columns = null;
        $date = null;
        $hasContent = false;

        foreach ($rows as $index => $cells) {
            $cells = array_map(self::cell(...), $cells);
            $hasContent = $hasContent || array_filter($cells) !== [];

            if ($columns === null) {
                $date = self::date($cells) ?? $date;
                $columns = self::columns($cells);

                continue;
            }

            $row = array_map(fn (int $i) => $cells[$i] ?? null, $columns);

            // صف فاصل: تاريخ دون اسم أو هاتف (التاريخ قد يقع في أي عمود، ومنها هذان)
            $separator = self::date($cells);
            if ($separator && collect([$row['name'], $row['phone']])->every(fn ($v) => $v === null || self::date([$v]))) {
                $date = $separator;

                continue;
            }

            if (array_filter($row) === [] || self::columns($cells) !== null) {
                continue;
            }

            $this->sheetRows[$title] = ($this->sheetRows[$title] ?? 0) + 1;
            $this->importRow($row, $date, 'ورقة «'.$title.'» صف '.($index + 1).': ');
        }

        // ورقة تعليمات النموذج بلا عناوين عمدًا
        if ($columns === null && $hasContent && ! str_starts_with($title, 'تعليمات')) {
            $this->errors[] = 'ورقة «'.$title.'»: لم يتم العثور على صف العناوين (اسم العميل، رقم التليفون)';
        }
    }

    private function importRow(array $row, ?Carbon $date, string $line): void
    {
        $rawPhone = $row['phone'] ?? null;
        $row['phone'] = self::phone($rawPhone);
        if ($rawPhone !== null && $row['phone'] === null) {
            $this->errors[] = $line.'رقم الهاتف غير صالح';

            return;
        }
        if (isset($row['status'])) {
            $row['status'] = strtolower($row['status']);
        }
        foreach (['facebook', 'instagram'] as $field) {
            if (isset($row[$field]) && ! preg_match('#^https?://#i', $row[$field])) {
                $row[$field] = 'https://'.ltrim($row[$field], '/');
            }
        }

        $validator = Validator::make($row, Client::contactRules() + Client::unitRules() + [
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:active,inactive'],
        ], validation_short_messages() + Client::CONTACT_MESSAGES, array_map(fn (array $labels) => $labels[0], self::HEADERS));

        if ($validator->fails()) {
            $this->errors[] = $line.implode('، ', $validator->errors()->all());

            return;
        }

        $existing = isset($row['phone'], $this->phones[$row['phone']])
            ? Client::find($this->phones[$row['phone']])
            : (isset($row['email']) ? Client::where('email', $row['email'])->first() : null);

        if ($existing && ! isset($this->createdIds[$existing->id]) && ! Gate::forUser($this->user)->allows('update', $existing)) {
            $this->errors[] = $line.'العميل مسجل بالفعل ولا تملك صلاحية تعديله';

            return;
        }
        if (! $existing && ! isset($row['name'])) {
            $this->errors[] = $line.'اسم العميل مطلوب';

            return;
        }

        try {
            DB::transaction(function () use ($row, $date, $existing) {
                if (isset($row['source'])) {
                    $row['source'] = $this->source($row['source']);
                }
                $existing ? $this->merge($existing, $row) : $this->create($row, $date);
            });
        } catch (\Throwable $e) {
            report($e);
            $this->errors[] = $line.'تعذر الحفظ';
        }
    }

    private function create(array $row, ?Carbon $date): void
    {
        $client = new Client(array_filter($row) + $this->defaults);
        if ($date) {
            $client->created_at = $date;
        }
        $prev = Client::$skipJourneyStart;
        Client::$skipJourneyStart = true;
        try {
            $client->save();
        } finally {
            Client::$skipJourneyStart = $prev;
        }
        ClientActivity::log($client->id, $this->user->id, 'client_created', 'تم استيراد العميل من ملف');

        $this->createdIds[$client->id] = true;
        if ($client->phone) {
            $this->phones[$client->phone] = $client->id;
        }
        $this->created++;
    }

    /** المكرر: تُملأ الحقول الفارغة فقط، والملاحظة المختلفة تضاف إلى السجل. */
    private function merge(Client $client, array $row): void
    {
        $note = $row['notes'] ?? null;
        unset($row['notes'], $row['status']);

        $client->fill(array_filter($row, fn ($value, $key) => $value !== null && blank($client->{$key}), ARRAY_FILTER_USE_BOTH));
        $changed = $client->isDirty();
        $client->save();

        // ملاحظة سبق تسجيلها (إعادة رفع الملف) لا تعود فتصبح الأحدث
        if ($note !== null && $note !== $client->notes
            && ! $client->activities()->where('action', 'note')->where('description', $note)->exists()) {
            $client->addNote($note);
            $changed = true;
        }
        if ($changed) {
            ClientActivity::log($client->id, $this->user->id, 'client_updated', 'تم استكمال بيانات العميل من ملف');
        }
        $this->merged++;
    }

    /** اسم المصدر المسجل، أو يضاف خيارًا جديدًا حتى يظل التعديل اللاحق صالحًا. */
    private function source(string $value): string
    {
        $key = self::normalize($value);
        $key = self::SOURCE_ALIASES[$key] ?? $key;
        $options = CrmOption::query()->where('type', 'lead_source')->get();

        return $options->first(fn (CrmOption $option) => self::normalize($option->name) === $key)?->name
            ?? CrmOption::create([
                'tenant_id' => $this->user->tenant_id, 'type' => 'lead_source', 'name' => $value,
                'sort_order' => (int) $options->max('sort_order') + 1, 'is_active' => true,
            ])->name;
    }

    /** نص الخلية؛ الفارغة أو المكونة من نقاط فقط = null. */
    private static function cell(mixed $value): ?string
    {
        // الأرقام الكبيرة لا تتحول إلى صيغة أسية
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }
        $value = trim((string) preg_replace('/\p{Cf}+/u', '', (string) $value));

        return preg_match('/^[.…\s]*$/u', $value) ? null : $value;
    }

    private static function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) preg_replace('/[\s\x{00A0}*]+/u', ' ', (string) $value)));

        return strtr($value, ['ة' => 'ه', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي']);
    }

    /** @return array<string, int>|null خريطة العمود => موضعه إذا كان الصف صف العناوين */
    private static function columns(array $cells): ?array
    {
        $headers = array_map(self::normalize(...), $cells);
        $columns = [];
        foreach (self::HEADERS as $field => $labels) {
            foreach ($labels as $label) {
                if (($i = array_search($label, $headers, true)) !== false) {
                    $columns[$field] = $i;
                    break;
                }
            }
        }

        return isset($columns['name'], $columns['phone']) ? $columns : null;
    }

    private static function digits(string $value): string
    {
        return strtr($value, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), str_split('0123456789')));
    }

    private static function date(array $cells): ?Carbon
    {
        foreach ($cells as $cell) {
            if ($cell !== null && str_contains($cell, 'يوم')
                && preg_match('#(\d{1,2})\s*/\s*(\d{1,2})\s*/\s*(\d{4})#', self::digits($cell), $m)
                && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1], 12);
            }
        }

        return null;
    }

    /** الأرقام المحلية تُسترد صفرها، والدولية تبدأ بـ +. */
    public static function phone(?string $value): ?string
    {
        $value = self::digits(trim((string) $value));
        $plus = str_starts_with($value, '+') || str_starts_with($value, '00');
        $digits = preg_replace(['/\D/', '/^00/'], '', $value);

        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }
        if (preg_match('/^201\d{9}$/', $digits)) {
            return '0'.substr($digits, 2);
        }
        if ($plus) {
            return '+'.$digits;
        }
        if ($digits[0] === '0') {
            return $digits;
        }

        return strlen($digits) >= 11 ? '+'.$digits : '0'.$digits;
    }
}
