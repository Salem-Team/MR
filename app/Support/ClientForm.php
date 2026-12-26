<?php

namespace App\Support;

use App\Models\Client;
use App\Models\CrmOption;
use App\Models\ModuleSetting;
use App\Services\ClientService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** تعريف فورم العميل (الخطوات والحقول) القابل للتعديل من إعدادات CRM؛ المصدر الواحد للواجهة والتحقق. */
class ClientForm
{
    public const STEPS = [
        ['key' => 'contact', 'title' => 'التواصل'],
        ['key' => 'source', 'title' => 'المصدر والإسناد'],
        ['key' => 'details', 'title' => 'تفاصيل العميل'],
    ];

    /**
     * الحقول الأساسية. types: الأنواع المسموح التبديل بينها (الأول افتراضي).
     * locked: ما لا يمكن تغييره (visible = لا يُخفى، required = الإجباري ثابت).
     */
    public const FIELDS = [
        'name' => ['label' => 'اسم العميل', 'types' => ['text'], 'step' => 'contact', 'required' => true, 'locked' => ['visible', 'required']],
        'phone' => ['label' => 'الهاتف', 'types' => ['phone'], 'step' => 'contact', 'required' => true],
        'email' => ['label' => 'البريد الإلكتروني', 'types' => ['email'], 'step' => 'contact'],
        'unit_type' => ['label' => 'نوع الوحدة', 'types' => ['combobox', 'select', 'text'], 'step' => 'contact', 'required' => true, 'half' => true],
        'unit_location' => ['label' => 'مكان الوحدة', 'types' => ['combobox', 'select', 'text'], 'step' => 'contact', 'required' => true, 'half' => true],
        'unit_finishing' => ['label' => 'حالة الوحدة', 'types' => ['combobox', 'select', 'text'], 'step' => 'contact', 'required' => true, 'half' => true],
        'unit_area' => ['label' => 'مساحة الوحدة', 'types' => ['text', 'number'], 'step' => 'contact', 'required' => true, 'half' => true],
        'lead_status_id' => ['label' => 'مرحلة المتابعة', 'types' => ['stage'], 'step' => 'contact'],
        'source' => ['label' => 'المصدر', 'types' => ['select'], 'step' => 'source', 'half' => true],
        'priority' => ['label' => 'الأولوية', 'types' => ['select'], 'step' => 'source', 'half' => true],
        'branch_id' => ['label' => 'الفرع التابع له العميل', 'types' => ['branch'], 'step' => 'source', 'half' => true],
        'assigned_to' => ['label' => 'مسؤول المبيعات', 'types' => ['assignee'], 'step' => 'source', 'half' => true],
        'status' => ['label' => 'الحالة', 'types' => ['select'], 'step' => 'source', 'required' => true, 'locked' => ['required']],
        // يظهر في التعديل فقط، فلا يصلح إجبارياً
        'follow_up_at' => ['label' => 'موعد المتابعة (التقويم)', 'types' => ['datetime'], 'step' => 'details', 'locked' => ['required']],
        'notes' => ['label' => 'الملاحظات', 'types' => ['textarea', 'text'], 'step' => 'details'],
        // المالك طلب ألا يُزال هذا الخيار أبداً
        'portal' => ['label' => 'تفعيل حساب دخول للعميل', 'types' => ['portal'], 'step' => 'details', 'locked' => ['visible', 'required']],
    ];

    /** الحقول الأساسية التي تأتي اختياراتها من قوائم CRM (الحقل => نوع القائمة). */
    public const LISTS = ['unit_type' => 'unit_type', 'unit_location' => 'area', 'unit_finishing' => 'unit_finishing', 'source' => 'lead_source', 'priority' => 'priority'];

    /** أنواع الحقول الإضافية (تُخزن في clients.custom_fields). */
    public const CUSTOM_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'switch'];

    /** @return array{steps: array<int, array>, review: bool, fields: array<int, array>} */
    public static function get(?int $tenantId): array
    {
        return self::normalize(ModuleSetting::get(self::settingKey($tenantId)) ?? []);
    }

    public static function save(?int $tenantId, array $form): void
    {
        ModuleSetting::set(self::settingKey($tenantId), self::normalize($form));
    }

    private static function settingKey(?int $tenantId): string
    {
        return 'crm.client_form.'.($tenantId ?? 0);
    }

    /** يفرض الثوابت ويكمّل أي حقل أساسي ناقص، فلا يكسر الفورمَ إعدادٌ محفوظ قديم. */
    public static function normalize(array $form): array
    {
        $steps = $form['steps'] ?? [] ?: self::STEPS;
        $stepKeys = array_column($steps, 'key');
        $saved = $form['fields'] ?? [];
        $missing = array_diff(array_keys(self::FIELDS), array_column($saved, 'key'));

        $fields = array_map(function (array $f) use ($stepKeys) {
            $base = self::FIELDS[$f['key']] ?? null;
            $f += [
                'label' => $base['label'] ?? $f['key'], 'type' => $base['types'][0] ?? 'text', 'step' => $base['step'] ?? null,
                'required' => $base['required'] ?? false, 'visible' => true, 'half' => $base['half'] ?? false, 'options' => [],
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
                'options' => ! $base && $f['type'] === 'select' ? array_values($f['options']) : [],
                'custom' => ! $base,
                'locked' => $locked,
            ];
        }, [...$saved, ...array_map(fn ($key) => ['key' => $key], array_values($missing))]);

        return ['steps' => array_values($steps), 'review' => (bool) ($form['review'] ?? true), 'fields' => $fields];
    }

    /** أسماء حقول الوحدة كما سمّاها المستخدم. @return array<string, string> */
    public static function unitLabels(?int $tenantId): array
    {
        return Arr::only(array_column(self::get($tenantId)['fields'], 'label', 'key'), ['unit_type', 'unit_location', 'unit_finishing', 'unit_area']);
    }

    public static function isVisible(?int $tenantId, string $key): bool
    {
        return Arr::first(self::get($tenantId)['fields'], fn ($f) => $f['key'] === $key)['visible'];
    }

    public static function isRequired(?int $tenantId, string $key): bool
    {
        $field = Arr::first(self::get($tenantId)['fields'], fn ($f) => $f['key'] === $key);

        return $field['visible'] && $field['required'];
    }

    /** يطبّق إعدادات الفورم على قواعد طلب الإنشاء/التعديل. القيمة الحالية دون تغيير تُقبل دائماً. */
    public static function rules(array $rules, ?int $tenantId, ?Client $client = null): array
    {
        foreach (self::get($tenantId)['fields'] as $f) {
            $path = self::path($f);
            if ($f['key'] === 'portal' || ($f['custom'] && ! $f['visible'])) {
                continue;
            }
            // الحالة تبقى إجبارية في الطلب حتى لو أُخفيت: الفورم يرسل الافتراضي
            $required = $f['required'] && ($f['visible'] || in_array('required', $f['locked'], true));
            $base = array_filter($rules[$path] ?? [], fn ($r) => ! in_array($r, ['required', 'nullable'], true));
            $current = $f['custom'] ? ($client?->custom_fields[$f['key']] ?? null) : $client?->{$f['key']};
            $rules[$path] = [$required ? 'required' : 'nullable', ...array_values($base), ...($f['visible'] ? self::typeRules($f, $current) : [])];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(?int $tenantId): array
    {
        return Arr::mapWithKeys(self::get($tenantId)['fields'], fn ($f) => [self::path($f).'.required' => 'حقل '.$f['label'].' مطلوب']);
    }

    /** الحقول الإضافية التي لها قيمة، لصفحة العميل. @return array<int, array{label: string, value: string}> */
    public static function customValues(Client $client): array
    {
        $rows = [];
        foreach (self::get($client->tenant_id)['fields'] as $f) {
            $value = $f['custom'] && $f['visible'] ? ($client->custom_fields[$f['key']] ?? null) : null;
            if ($value !== null && $value !== '') {
                $rows[] = ['label' => $f['label'], 'value' => $f['type'] === 'switch' ? ($value ? 'نعم' : 'لا') : (string) $value];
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
