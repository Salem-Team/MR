<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

/** فورم المشروع. */
class ProjectForm extends FormSettings
{
    /** الأولى ما يلزم لفتح مشروع مقاولات أو تشطيبات، والثانية اختيارية. */
    public const STEPS = [['key' => 'project', 'title' => 'بيانات المشروع'], ['key' => 'more', 'title' => 'تفاصيل أكتر']];

    public const REVIEW = false;

    public const FIELDS = [
        'name' => ['label' => 'اسم المشروع', 'types' => ['text'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['visible', 'required']],
        'client_id' => ['label' => 'العميل', 'types' => ['client'], 'step' => 'project', 'half' => true],
        'work_type' => ['label' => 'نوع الأعمال', 'types' => ['select', 'text'], 'step' => 'project', 'half' => true, 'options' => ['تشطيب', 'تصميم وتنفيذ', 'تصميم فقط', 'مقاولات وإنشاءات', 'ترميم ورفع كفاءة', 'أخرى']],
        // الوحدة والموقع بنفس أسماء بيانات العميل، وتُملأ منها عند اختياره
        'unit_type' => ['label' => 'نوع الوحدة', 'types' => ['combobox', 'select', 'text'], 'step' => 'project', 'half' => true],
        'unit_area' => ['label' => 'المساحة (م²)', 'types' => ['text', 'number'], 'step' => 'project', 'half' => true],
        'site_address' => ['label' => 'عنوان الموقع أو رابط الخريطة', 'types' => ['text', 'textarea'], 'step' => 'project', 'half' => true],
        'project_manager_id' => ['label' => 'مهندس / مدير المشروع', 'types' => ['employee'], 'step' => 'project', 'half' => true],
        'status' => ['label' => 'الحالة', 'types' => ['select'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['required']],
        // عمود إجباري في القاعدة
        'start_date' => ['label' => 'بداية التنفيذ', 'types' => ['date'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['visible', 'required']],
        'end_date' => ['label' => 'التسليم المتوقع', 'types' => ['date'], 'step' => 'project', 'half' => true],
        'budget.honorarium' => ['label' => 'الأتعاب', 'types' => ['money'], 'step' => 'project', 'required' => true, 'half' => true],
        'budget.fees' => ['label' => 'الرسوم', 'types' => ['money'], 'step' => 'more', 'half' => true],
        'currency' => ['label' => 'العملة', 'types' => ['text'], 'step' => 'more', 'half' => true, 'locked' => ['required']],
        'team_members' => ['label' => 'فريق العمل', 'types' => ['employees'], 'step' => 'more'],
        'description' => ['label' => 'نطاق الأعمال', 'types' => ['textarea', 'text'], 'step' => 'more'],
        'city' => ['label' => 'المدينة / المنطقة', 'types' => ['text'], 'step' => 'more', 'half' => true],
        'government_entity' => ['label' => 'الجهة المالكة', 'types' => ['text'], 'step' => 'more', 'half' => true],
        // يُولَّد تلقائياً لو تُرك فارغاً عند الإضافة، وإجباري عند التعديل
        'code' => ['label' => 'كود المشروع', 'types' => ['code'], 'step' => 'more', 'half' => true, 'locked' => ['required']],
        'attachments' => ['label' => 'مرفقات المشروع', 'types' => ['files'], 'step' => 'more', 'locked' => ['required']],
        'renewal_reminder_date' => ['label' => 'تاريخ تذكير التجديد / المراجعة', 'types' => ['date'], 'step' => 'more', 'half' => true, 'locked' => ['required'], 'edit_only' => true],
        'renewal_note' => ['label' => 'وصف التذكير', 'types' => ['text', 'textarea'], 'step' => 'more', 'half' => true, 'locked' => ['required'], 'edit_only' => true],
    ];

    public const LISTS = ['unit_type' => 'unit_type'];

    protected static function settingKey(?int $tenantId): string
    {
        return 'projects.project_form.'.($tenantId ?? 0);
    }

    /** الرسوم/الأتعاب إجبارية لهذا المستخدم؟ من لا يرى الميزانية لا يُطالب بها. */
    public static function requiresMoney(string $key, ?User $user, ?Project $project = null): bool
    {
        return static::isRequired($user?->tenant_id, $key)
            && ! $project?->hidesBudgetFrom($user)
            && ! ($key === 'budget.honorarium' && $user?->can('work.projects.optional_honorarium'));
    }

    /** الفورم كما يراه هذا المستخدم. */
    public static function forUser(User $user, ?Project $project = null): array
    {
        $form = static::get($user->tenant_id);
        $hideBudget = (bool) $project?->hidesBudgetFrom($user);
        foreach ($form['fields'] as &$f) {
            if ($f['type'] === 'money') {
                $f['visible'] = $f['visible'] && ! $hideBudget;
                $f['required'] = static::requiresMoney($f['key'], $user, $project);
            }
        }

        return $form;
    }
}
