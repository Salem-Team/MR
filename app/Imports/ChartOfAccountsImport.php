<?php

namespace App\Imports;

use App\Models\Branch;
use App\Models\Finance\AccountAnalysis;
use App\Models\Finance\ChartOfAccount;
use App\Support\AccountLog;
use App\Support\FinanceBranch;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * استيراد دليل الحسابات: الكل أو لا شيء. رقم موجود = تعديل الحساب، والخانة الفارغة فيه لا تغيّر شيئاً.
 * المعاينة تنفّذ نفس الخطوات ثم تتراجع عنها، فما يظهر فيها هو ما سيُحفظ.
 */
class ChartOfAccountsImport
{
    /** Column key => header label, shared with the template and the export. */
    public const COLUMNS = [
        'account_code' => 'رقم الحساب',
        'account_name' => 'اسم الحساب *',
        'parent_code' => 'رقم الحساب العام',
        'account_type' => 'النوع',
        'opening_balance' => 'الرصيد الافتتاحي',
        'branch' => 'الفرع',
        'cost_center_policy' => 'مركز التكلفة',
        'is_active' => 'الحالة',
        'analysis_type' => 'نوع التحليل',
        'activity_type' => 'نوع النشاط',
        'activity_type_other' => 'اسم النشاط الآخر',
        'statement_impact' => 'يظهر في',
        'accepts_costs' => 'يقبل التكاليف',
        'description' => 'الوصف',
    ];

    public const ANALYSIS_COLUMNS = ['account_code' => 'رقم الحساب', 'general' => 'التحليل العام', 'special' => 'التحليل الخاص'];

    // shortcut: rows are imported inside the web request, move to a queued job if files need more than this.
    private const MAX_ROWS = 1000;

    private const MAX_ANALYSES = 5000;

    private array $errors = [];

    private array $rows = [];

    private array $counts = ['added' => 0, 'updated' => 0, 'same' => 0, 'analyses' => 0];

    /** @var array<int, int> الحساب => الصف الذي ذكره */
    private array $seen = [];

    /** @param  int|null  $lockedBranch  المقصور على فرع لا يضيف لغيره ولا يعدّل حساباته */
    public function __construct(private ?int $lockedBranch = null, private bool $canEdit = true) {}

    /** @param  array<int, array<int, array<int, mixed>>>  $sheets */
    public function run(array $sheets, bool $commit): array
    {
        $accounts = $analyses = null;
        foreach ($sheets as $sheet) {
            $accounts ??= $this->read($sheet, self::COLUMNS, 'account_name');
            $analyses ??= $this->read($sheet, self::ANALYSIS_COLUMNS, 'general');
        }

        if ($accounts === null && $analyses === null) {
            $this->errors[] = 'أعمدة الملف غير مطابقة، استخدم النموذج المتاح للتحميل';
        } elseif (count($accounts ?? []) > self::MAX_ROWS || count($analyses ?? []) > self::MAX_ANALYSES) {
            $this->errors[] = 'الحد الأقصى '.self::MAX_ROWS.' حساب و'.self::MAX_ANALYSES.' تحليل في الملف الواحد';
        } elseif (! $accounts && ! $analyses) {
            $this->errors[] = 'الملف لا يحتوي على حسابات';
        } else {
            DB::beginTransaction();
            try {
                foreach ($accounts ?? [] as $number => $row) {
                    $this->guard("صف {$number}", fn () => $this->account($row, $number));
                }
                foreach ($analyses ?? [] as $number => $row) {
                    $this->guard("التحليلات، صف {$number}", fn () => $this->analysis($row));
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }
            $commit && ! $this->errors ? DB::commit() : DB::rollBack();
        }

        return ['errors' => $this->errors, 'rows' => array_slice($this->rows, 0, 200)] + $this->counts;
    }

    private function guard(string $place, \Closure $work): void
    {
        if ($error = $work()) {
            $this->errors[] = "{$place}: {$error}";
        }
    }

    /** صفوف الورقة برقم صفها في الملف؛ null = ليست هذه الورقة. */
    private function read(array $sheet, array $columns, string $required): ?array
    {
        $labels = array_flip($columns);
        $keys = array_map(fn ($header) => $labels[trim((string) $header)] ?? null, $sheet[0] ?? []);
        if (! in_array($required, $keys, true)) {
            return null;
        }
        $rows = [];
        foreach (array_slice($sheet, 1, null, true) as $index => $cells) {
            $row = array_fill_keys(array_keys($columns), null);
            foreach (array_filter($keys) as $i => $key) {
                $value = trim((string) ($cells[$i] ?? ''));
                $row[$key] = $value === '' ? null : $value;
            }
            if (array_filter($row, fn ($v) => $v !== null)) {
                $rows[$index + 1] = $row;
            }
        }

        return $rows;
    }

    private function account(array $row, int $number): ?string
    {
        $validator = Validator::make($row, [
            'account_code' => 'nullable|max:20',
            'account_name' => 'nullable|max:255',
            'opening_balance' => 'nullable|numeric|min:0',
            'activity_type_other' => 'nullable|max:100',
        ], validation_short_messages(), self::COLUMNS);
        if ($validator->fails()) {
            return implode('، ', $validator->errors()->all());
        }

        $data = Arr::whereNotNull(Arr::only($row, ['account_code', 'account_name', 'opening_balance', 'activity_type_other', 'description']));
        foreach (ChartOfAccount::LABELS as $field => $options) {
            if ($row[$field] === null) {
                continue;
            }
            $value = array_search($row[$field], $options, true);
            if ($value === false) {
                return self::COLUMNS[$field].' غير معروف. اكتب: '.implode(' أو ', $options);
            }
            $data[$field] = is_int($value) ? (bool) $value : $value;
        }
        $parent = $row['parent_code'] ? ChartOfAccount::where('account_code', $row['parent_code'])->first() : null;
        if ($row['parent_code'] && ! $parent) {
            return "الحساب العام {$row['parent_code']} غير موجود في النظام ولا في صف سابق";
        }
        if ($parent) {
            $data['parent_account_id'] = $parent->id;
        }
        if ($row['branch']) {
            $data['branch_id'] = Branch::where('name', $row['branch'])->value('id');
            if (! $data['branch_id']) {
                return "الفرع «{$row['branch']}» غير موجود";
            }
            if ($this->lockedBranch && $data['branch_id'] !== $this->lockedBranch) {
                return 'هذا الفرع خارج صلاحيتك';
            }
        }

        // بلا رقم: نفس الاسم تحت نفس الحساب العام هو الحساب نفسه، فرفع الملف مرتين لا يكرره
        $account = $row['account_code']
            ? ChartOfAccount::withTrashed()->where('account_code', $row['account_code'])->first()
            : ChartOfAccount::where('account_name', $row['account_name'])->where('parent_account_id', $parent?->id)
                ->when($data['account_type'] ?? null, fn ($q, $type) => $q->where('account_type', $type))->first();
        if ($account?->trashed()) {
            return "الرقم {$row['account_code']} محجوز لحساب في سلة المحذوفات، استعده أو غيّر الرقم";
        }
        if ($account && isset($this->seen[$account->id])) {
            return "الحساب مكرر، مذكور في صف {$this->seen[$account->id]}";
        }

        $type = $data['account_type'] ?? $account?->account_type ?? $parent?->account_type;
        $error = match (true) {
            ! $account && ! $row['account_name'] => 'اسم الحساب مطلوب',
            ! $type => 'اكتب نوع الحساب الرئيسي: '.implode(' أو ', ChartOfAccount::LABELS['account_type']),
            isset($data['statement_impact']) && ! in_array($data['statement_impact'], [ChartOfAccount::defaultStatementImpact($type), 'cash_flow', 'equity_changes'], true) => '«يظهر في» لا يناسب نوع الحساب',
            ($data['activity_type'] ?? null) === 'other' && ! $row['activity_type_other'] => 'اكتب اسم النشاط الآخر',
            default => null,
        };
        if ($error) {
            return $error;
        }

        return $account ? $this->change($account, $data, $number) : $this->add($data + ['account_type' => $type], $parent, $number);
    }

    private function add(array $data, ?ChartOfAccount $parent, int $number): ?string
    {
        if ($error = (new ChartOfAccount)->parentError($parent?->id, $data['account_type'])) {
            return $error;
        }
        $opening = (float) ($data['opening_balance'] ?? 0);
        $account = new ChartOfAccount([
            ...$data,
            'account_code' => $data['account_code'] ?? ChartOfAccount::suggestCode($data['account_type'], $parent),
            'opening_balance' => $opening, 'current_balance' => $opening, 'is_active' => $data['is_active'] ?? true,
            'normal_balance' => in_array($data['account_type'], ['assets', 'expenses'], true) ? 'Debit' : 'Credit',
        ]);
        $account->logSource = 'إضافة من ملف Excel';
        $account->save();
        $this->done('added', $account, $number, AccountLog::changes([], $account->only(['account_type', 'parent_account_id', 'branch_id', 'opening_balance'])));

        return null;
    }

    private function change(ChartOfAccount $account, array $data, int $number): ?string
    {
        $account->fill($data);
        $fields = array_keys(array_intersect_key($account->getDirty(), AccountLog::FIELDS));
        $old = collect($fields)->mapWithKeys(fn ($f) => [$f => $account->getOriginal($f)])->all();
        $new = $account->only($fields);
        if (! $fields) {
            $this->done('same', $account, $number);

            return null;
        }
        if (! $this->canEdit) {
            return "الحساب {$account->account_code} موجود، وتعديله يحتاج صلاحية تعديل الحسابات";
        }
        $branch = FinanceBranch::ofAccount($account->id);
        if ($this->lockedBranch && $branch && $branch !== $this->lockedBranch) {
            return 'هذا الحساب تابع لفرع خارج صلاحيتك';
        }
        $stored = $account->fresh();
        if ($errors = $stored->changeErrors($new)) {
            return implode('، ', $errors);
        }
        $stored->logSource = 'تعديل من ملف Excel';
        $stored->update($new);
        $this->done('updated', $stored, $number, AccountLog::changes($old, $new));

        return null;
    }

    private function done(string $action, ChartOfAccount $account, int $number, array $changes = []): void
    {
        $this->seen[$account->id] = $number;
        $this->counts[$action]++;
        if ($action !== 'same') {
            $this->rows[] = ['row' => $number, 'action' => $action, 'account' => "{$account->account_code} {$account->account_name}", 'changes' => $changes];
        }
    }

    private function analysis(array $row): ?string
    {
        $account = ChartOfAccount::where('account_code', (string) $row['account_code'])->first();
        $error = match (true) {
            ! $account => "الحساب {$row['account_code']} غير موجود",
            ! $row['general'] => 'التحليل العام مطلوب',
            max(mb_strlen($row['general']), mb_strlen((string) $row['special'])) > 150 => 'اسم التحليل أطول من 150 حرفاً',
            default => null,
        };
        if ($error) {
            return $error;
        }
        $find = fn (string $name, ?int $parentId) => AccountAnalysis::firstOrNew(
            ['account_id' => $account->id, 'parent_id' => $parentId, 'name' => Str::squish($name)],
            ['tenant_id' => $account->tenant_id],
        );
        $general = $find($row['general'], null);
        $new = [$general];
        if (! $general->exists && ! $this->canEdit) {
            return 'إضافة التحليلات تحتاج صلاحية تعديل الحسابات';
        }
        $general->save();
        if ($row['special']) {
            $new[] = $special = $find($row['special'], $general->id);
            if (! $special->exists && ! $this->canEdit) {
                return 'إضافة التحليلات تحتاج صلاحية تعديل الحسابات';
            }
            $special->save();
        }
        foreach ($new as $analysis) {
            if ($analysis->wasRecentlyCreated) {
                $this->counts['analyses']++;
                AccountLog::write($account, 'analysis', null, null, "إضافة تحليل من ملف Excel: {$analysis->label}");
            }
        }

        return null;
    }
}
