<?php

namespace App\Support\Boq;

use App\Models\ModuleSetting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** تعريف أعمدة المقايسة ودليل الحسابات (إعداد JSON): أعمدة أساسية لا تُحذف + أعمدة مخصصة تُدار بالصلاحيات. */
class BoqColumns
{
    public const SCOPES = ['boq' => 'boq.columns', 'boq_guide' => 'boq_guide.columns'];

    private const DEFAULTS = [
        'boq' => [
            ['seq', 'م', 'text'], ['account', 'الحساب', 'text'], ['sub_statement', 'البيان الفرعي', 'text'], ['description', 'بيان مالي بالأعمال', 'text'],
            ['unit', 'الوحدة', 'text'], ['qty', 'الكمية', 'number'], ['rate', 'الفئة', 'money'], ['notes', 'الملاحظات', 'text'], ['total', 'الاجمالي', 'money'],
        ],
        'boq_guide' => [
            ['seq', 'التسلسل', 'text'], ['account', 'الحساب', 'text'], ['cost_center', 'مركز التكلفة', 'text'], ['sub_statement', 'البيان الفرعي', 'text'],
            ['expense_type', 'نوع الصرف', 'select'], ['source', 'جهة الصرف', 'select'], ['project_type', 'نوع المشروع', 'text'], ['supervision_pct', 'نسبة الإشراف', 'number'],
            ['boq_no', 'رقم البند في المقايسة', 'text'], ['boq_name', 'اسم البند في المقايسة', 'text'],
        ],
    ];

    private const TYPES = ['text', 'number', 'money', 'date', 'select'];

    /** @return list<array{key:string,label:string,type:string,visible:bool,order:int,system:bool,default:string}> مرتبة، كل الأعمدة (المخفية أيضاً). */
    public static function all(string $scope): array
    {
        $stored = collect((array) ModuleSetting::get(self::SCOPES[$scope], []))->filter(fn ($c) => is_array($c) && isset($c['key']))->keyBy('key');
        $cols = [];
        foreach (self::DEFAULTS[$scope] as $i => [$key, $label, $type]) {
            $s = $stored->pull($key, []);
            $cols[] = ['key' => $key, 'label' => (string) ($s['label'] ?? $label), 'type' => $type, 'visible' => (bool) ($s['visible'] ?? true), 'order' => (int) ($s['order'] ?? $i), 'system' => true, 'default' => ''];
        }
        foreach ($stored as $s) {
            $cols[] = ['key' => (string) $s['key'], 'label' => (string) ($s['label'] ?? $s['key']), 'type' => in_array($s['type'] ?? '', self::TYPES, true) ? $s['type'] : 'text', 'visible' => (bool) ($s['visible'] ?? true), 'order' => (int) ($s['order'] ?? 99), 'system' => false, 'default' => (string) ($s['default'] ?? '')];
        }
        usort($cols, fn ($a, $b) => $a['order'] <=> $b['order']);

        return array_values($cols);
    }

    /** @return list<array<string,mixed>> */
    public static function visible(string $scope): array
    {
        return array_values(array_filter(self::all($scope), fn ($c) => $c['visible']));
    }

    /**
     * يحدّد الإجراءات (add|edit|delete) بمقارنة القديم بالجديد؛ $fields هي الحقول التي يُعدّ تغييرها تعديلاً.
     *
     * @param  list<array<string,mixed>>  $old
     * @param  list<array<string,mixed>>  $new
     * @return list<string>
     */
    public static function actions(array $old, array $new, array $fields): array
    {
        $o = collect($old)->keyBy('key');
        $n = collect($new)->keyBy('key');
        $acts = [];
        $n->diffKeys($o)->isNotEmpty() && $acts[] = 'add';
        $o->diffKeys($n)->isNotEmpty() && $acts[] = 'delete';
        $edited = $n->intersectByKeys($o)->contains(fn ($c, $k) => collect($fields)->contains(fn ($f) => ($c[$f] ?? null) != ($o[$k][$f] ?? null)))
            || $o->keys()->intersect($n->keys())->values()->all() !== $n->keys()->intersect($o->keys())->values()->all();
        $edited && $acts[] = 'edit';

        return $acts;
    }

    /** يتحقق ويحفظ التعريف الجديد؛ يرفض حذف الأعمدة الأساسية، ويطلب الصلاحية لكل إجراء. */
    public static function save(string $scope, array $incoming, User $user): array
    {
        $old = self::all($scope);
        $oldByKey = collect($old)->keyBy('key');
        $new = [];
        foreach (array_values($incoming) as $i => $c) {
            $key = (string) ($c['key'] ?? '');
            $label = trim((string) ($c['label'] ?? ''));
            $type = (string) ($c['type'] ?? 'text');
            if ($label === '' || mb_strlen($label) > 60 || ! in_array($type, self::TYPES, true) || ! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || isset($new[$key])) {
                throw ValidationException::withMessages(['columns' => 'تعريف عمود غير صالح']);
            }
            $system = $oldByKey[$key]['system'] ?? false;
            $new[$key] = ['key' => $key, 'label' => $label, 'type' => $system ? $oldByKey[$key]['type'] : $type, 'visible' => (bool) ($c['visible'] ?? true), 'order' => $i, 'system' => $system, 'default' => $system ? '' : mb_substr(trim((string) ($c['default'] ?? '')), 0, 200)];
            if (! $system && ! isset($oldByKey[$key]) && ! str_starts_with($key, 'c_')) {
                throw ValidationException::withMessages(['columns' => 'مفتاح العمود المخصص يجب أن يبدأ بـ c_']);
            }
        }
        foreach ($oldByKey->where('system', true) as $k => $_) {
            if (! isset($new[$k])) {
                throw ValidationException::withMessages(['columns' => 'لا يمكن حذف عمود أساسي']);
            }
        }
        $new = array_values($new);
        foreach (self::actions($old, $new, ['label', 'visible', 'default', 'type']) as $a) {
            abort_unless($user->canManageColumns($scope, $a), 403);
        }
        ModuleSetting::set(self::SCOPES[$scope], $new);
        ModuleSetting::forgetCache();

        return self::all($scope);
    }
}
