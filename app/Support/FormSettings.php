<?php

namespace App\Support;

use App\Models\CrmOption;
use App\Models\ModuleSetting;
use App\Services\ClientService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** تعريف فورم (الخطوات والحقول) قابل للتعديل من الإعدادات؛ المصدر الواحد للواجهة والتحقق. */
abstract class FormSettings
{
    /** @var array<int, array{key: string, title: string}> */
    public const STEPS = [];

    /**
     * الحقول الأساسية. types: الأنواع المسموح التبديل بينها (الأول افتراضي).
     * locked: ما لا يمكن تغييره (visible = لا يُخفى، required = الإجباري ثابت).
     * options: اختيارات افتراضية لقائمة تُعدَّل من الإعدادات (بديل LISTS).
     * edit_only: لا يظهر عند الإضافة، فلا يصلح إجبارياً.
     */
    public const FIELDS = [];

    /** الحقول الأساسية التي تأتي اختياراتها من قوائم CRM (الحقل => نوع القائمة). */
    public const LISTS = [];

    /** خطوة «المراجعة» افتراضياً. */
    public const REVIEW = true;

    /** أنواع الحقول الإضافية (تُخزن في عمود custom_fields). */
    public const CUSTOM_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'switch'];

    /** @return array{steps: array<int, array>, review: bool, fields: array<int, array>} */
    public static function get(?int $tenantId): array
    {
        return static::normalize(static::stored($tenantId) ?? []);
    }

    public static function save(?int $tenantId, array $form): void
    {
        ModuleSetting::set(static::settingKey($tenantId), static::normalize($form));
    }

    abstract protected static function settingKey(?int $tenantId): string;

    protected static function stored(?int $tenantId): ?array
    {
        return ModuleSetting::get(static::settingKey($tenantId));
    }

    /** يفرض الثوابت ويكمّل أي حقل أساسي ناقص، فلا يكسر الفورمَ إعدادٌ محفوظ قديم. */
    public static function normalize(array $form): array
    {
        $steps = $form['steps'] ?? [] ?: static::STEPS;
        $stepKeys = array_column($steps, 'key');
        $saved = $form['fields'] ?? [];
        $missing = array_diff(array_keys(static::FIELDS), array_column($saved, 'key'));

        $fields = array_map(function (array $f) use ($stepKeys) {
            $base = static::FIELDS[$f['key']] ?? null;
            $f += [
                'label' => $base['label'] ?? $f['key'], 'type' => $base['types'][0] ?? 'text', 'step' => $base['step'] ?? null,
                'required' => $base['required'] ?? false, 'visible' => true, 'half' => $base['half'] ?? false, 'options' => $base['options'] ?? [],
            ];
            $locked = $base['locked'] ?? [];
            $types = $base['types'] ?? self::CUSTOM_TYPES;

            return [
                'key' => $f['key'],
                'label' => $f['label'],
                'type' => in_array($f['type'], $types, true) ? $f['type'] : $types[0],
                'types' => $types,
                'step' => in_array($f['step'], $stepKeys, true) ? $f['step'] : end($stepKeys),
                'required' => match (true) {
                    in_array('required', $locked, true) => $base['required'] ?? false,
                    $f['type'] === 'switch' => false,
                    default => (bool) $f['required'],
                },
                'visible' => in_array('visible', $locked, true) || $f['visible'],
                'half' => (bool) $f['half'],
                'options' => (! $base || isset($base['options'])) && $f['type'] === 'select' ? (array_values($f['options']) ?: $base['options'] ?? []) : [],
                'custom' => ! $base,
                'locked' => $locked,
                'edit_only' => $base['edit_only'] ?? false,
            ];
        }, [...$saved, ...array_map(fn ($key) => ['key' => $key], array_values($missing))]);

        return ['steps' => array_values($steps), 'review' => (bool) ($form['review'] ?? static::REVIEW), 'fields' => $fields];
    }

    /** أسماء الحقول كما سمّاها المستخدم. @return array<string, string> */
    public static function labels(?int $tenantId): array
    {
        return array_column(static::get($tenantId)['fields'], 'label', 'key');
    }

    public static function isVisible(?int $tenantId, string $key): bool
    {
        return Arr::first(static::get($tenantId)['fields'], fn ($f) => $f['key'] === $key)['visible'];
    }

    public static function isRequired(?int $tenantId, string $key): bool
    {
        $field = Arr::first(static::get($tenantId)['fields'], fn ($f) => $f['key'] === $key);

        return $field['visible'] && $field['required'];
    }

    /** يطبّق إعدادات الفورم على قواعد طلب الإنشاء/التعديل. القيمة الحالية دون تغيير تُقبل دائماً. */
    public static function rules(array $rules, ?int $tenantId, ?Model $record = null): array
    {
        foreach (static::get($tenantId)['fields'] as $f) {
            $path = self::path($f);
            if ($f['type'] === 'portal' || ($f['custom'] && ! $f['visible'])) {
                continue;
            }
            $base = $rules[$path] ?? [];
            $base = is_string($base) ? explode('|', $base) : array_values($base);
            // الإجباري الثابت يحدده الطلب نفسه، حتى لو أُخفي الحقل: الفورم يرسل قيمته الحالية أو الافتراضية
            if (! in_array('required', $f['locked'], true)) {
                $base = [
                    $f['required'] && $f['visible'] ? 'required' : 'nullable',
                    ...array_filter($base, fn ($r) => ! in_array($r, ['required', 'nullable'], true)),
                ];
            }
            $rules[$path] = [...$base, ...($f['visible'] ? self::typeRules($f, data_get($record, $path)) : [])];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(?int $tenantId): array
    {
        return Arr::mapWithKeys(static::get($tenantId)['fields'], fn ($f) => [self::path($f).'.required' => 'حقل '.$f['label'].' مطلوب']);
    }

    /** الحقول الإضافية التي لها قيمة، لصفحة السجل. @return array<int, array{key: string, label: string, value: string}> */
    public static function customValues(Model $record): array
    {
        $rows = [];
        foreach (static::get($record->tenant_id)['fields'] as $f) {
            $value = $f['custom'] && $f['visible'] ? ($record->custom_fields[$f['key']] ?? null) : null;
            if ($value !== null && $value !== '') {
                $rows[] = ['key' => $f['key'], 'label' => $f['label'], 'value' => $f['type'] === 'switch' ? ($value ? 'نعم' : 'لا') : (string) $value];
            }
        }

        return $rows;
    }

    private static function path(array $field): string
    {
        return ($field['custom'] ? 'custom_fields.' : '').$field['key'];
    }

    private static function typeRules(array $f, mixed $current): array
    {
        $check = fn (array $rule, string $message) => function (string $attribute, mixed $value, \Closure $fail) use ($rule, $message, $current) {
            if ($value !== $current && Validator::make(['v' => $value], ['v' => $rule])->fails()) {
                $fail($message);
            }
        };
        $label = 'حقل '.$f['label'];
        $inList = fn (array $names) => $check([\Illuminate\Validation\Rule::in($names)], "$label: اختر قيمة من القائمة");

        if (! $f['custom']) {
            return match (true) {
                $f['type'] === 'number' => [$check(['numeric'], "$label يجب أن يكون رقماً")],
                $f['type'] === 'select' && $f['options'] !== [] => [$inList($f['options'])],
                $f['type'] === 'select' && $f['key'] === 'unit_location' => [$inList(app(ClientService::class)->areaOptions())],
                $f['type'] === 'select' && in_array($f['key'], CrmOption::UNIT_TYPES, true) => [$inList(CrmOption::names($f['key']))],
                default => [],
            };
        }

        return match ($f['type']) {
            'number' => [$check(['numeric'], "$label يجب أن يكون رقماً")],
            'date' => [$check(['date_format:Y-m-d'], "$label يجب أن يكون تاريخاً صحيحاً")],
            'select' => [$inList($f['options'])],
            'switch' => [$check(['boolean'], "$label: قيمة غير صحيحة")],
            default => [$check(['string', 'max:'.($f['type'] === 'textarea' ? 5000 : 255)], "$label أطول من المسموح")],
        };
    }
}
