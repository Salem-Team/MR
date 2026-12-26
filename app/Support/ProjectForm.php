<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;

/** فورم المشروع. */
class ProjectForm extends FormSettings
{
    public const STEPS = [['key' => 'project', 'title' => 'بيانات المشروع']];

    public const REVIEW = false;

    public const FIELDS = [
        // يُولَّد تلقائياً لو تُرك فارغاً عند الإضافة، وإجباري عند التعديل
        'code' => ['label' => 'كود المشروع', 'types' => ['code'], 'step' => 'project', 'half' => true, 'locked' => ['required']],
        'name' => ['label' => 'اسم المشروع', 'types' => ['text'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['visible', 'required']],
        'client_id' => ['label' => 'العميل', 'types' => ['client'], 'step' => 'project', 'half' => true],
        'status' => ['label' => 'الحالة', 'types' => ['select'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['required']],
        'description' => ['label' => 'وصف المشروع', 'types' => ['textarea', 'text'], 'step' => 'project'],
        'government_entity' => ['label' => 'الجهة / الجهة الحكومية', 'types' => ['text'], 'step' => 'project', 'half' => true],
        'city' => ['label' => 'المدينة', 'types' => ['text'], 'step' => 'project', 'half' => true],
        // عمود إجباري في القاعدة
        'start_date' => ['label' => 'تاريخ البدء', 'types' => ['date'], 'step' => 'project', 'required' => true, 'half' => true, 'locked' => ['visible', 'required']],
        'end_date' => ['label' => 'تاريخ الانتهاء', 'types' => ['date'], 'step' => 'project', 'half' => true],
        'budget.fees' => ['label' => 'الرسوم', 'types' => ['money'], 'step' => 'project', 'half' => true],
        'budget.honorarium' => ['label' => 'الأتعاب', 'types' => ['money'], 'step' => 'project', 'required' => true, 'half' => true],
        'currency' => ['label' => 'العملة', 'types' => ['text'], 'step' => 'project', 'half' => true, 'locked' => ['required']],
        'project_manager_id' => ['label' => 'مدير المشروع', 'types' => ['employee'], 'step' => 'project', 'half' => true],
        'team_members' => ['label' => 'أعضاء الفريق', 'types' => ['employees'], 'step' => 'project'],
        'renewal_reminder_date' => ['label' => 'تاريخ تذكير التجديد / المراجعة', 'types' => ['date'], 'step' => 'project', 'half' => true, 'locked' => ['required'], 'edit_only' => true],
        'renewal_note' => ['label' => 'وصف التذكير', 'types' => ['text', 'textarea'], 'step' => 'project', 'half' => true, 'locked' => ['required'], 'edit_only' => true],
        'attachments' => ['label' => 'مرفقات المشروع', 'types' => ['files'], 'step' => 'project', 'locked' => ['required']],
    ];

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
