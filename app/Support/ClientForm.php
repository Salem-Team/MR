<?php

namespace App\Support;

use App\Models\Client;
use App\Services\ClientService;
use Illuminate\Support\Arr;

/** فورم العميل. */
class ClientForm extends FormSettings
{
    public const STEPS = [
        ['key' => 'contact', 'title' => 'التواصل'],
        ['key' => 'source', 'title' => 'المصدر والإسناد'],
        ['key' => 'details', 'title' => 'تفاصيل العميل'],
    ];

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
        'follow_up_at' => ['label' => 'موعد المتابعة (التقويم)', 'types' => ['datetime'], 'step' => 'details', 'locked' => ['required'], 'edit_only' => true],
        'notes' => ['label' => 'الملاحظات', 'types' => ['textarea', 'text'], 'step' => 'details'],
        // المالك طلب ألا يُزال هذا الخيار أبداً
        'portal' => ['label' => 'تفعيل حساب دخول للعميل', 'types' => ['portal'], 'step' => 'details', 'locked' => ['visible', 'required']],
    ];

    public const LISTS = ['unit_type' => 'unit_type', 'unit_location' => 'area', 'unit_finishing' => 'unit_finishing', 'source' => 'lead_source', 'priority' => 'priority'];

    protected static function settingKey(?int $tenantId): string
    {
        return 'crm.client_form.'.($tenantId ?? 0);
    }

    /** فورم هذا العميل: «عميل محتمل» حتى تصل رحلته للمعاينة. @return class-string<ClientForm> */
    public static function for(?Client $client): string
    {
        return $client && ClientService::isPotential($client) ? LeadForm::class : self::class;
    }

    /** أسماء حقول الوحدة كما سمّاها المستخدم. @return array<string, string> */
    public static function unitLabels(?int $tenantId): array
    {
        return Arr::only(static::labels($tenantId), ['unit_type', 'unit_location', 'unit_finishing', 'unit_area']);
    }
}
