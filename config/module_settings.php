<?php

$currencies = ['EGP' => 'جنيه مصري (EGP)', 'SAR' => 'ريال سعودي (SAR)', 'AED' => 'درهم إماراتي (AED)', 'USD' => 'دولار أمريكي (USD)', 'EUR' => 'يورو (EUR)'];
$days = ['sun' => 'الأحد', 'mon' => 'الاثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة', 'sat' => 'السبت'];
$months = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
$taskStatuses = ['todo' => 'قيد الانتظار', 'in_progress' => 'قيد التنفيذ', 'review' => 'قيد المراجعة', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

// Field: key, label, help, type (bool|int|decimal|string|select|multiselect), default, options?, min?, max?, nullable?
return [
    'crm' => [
        'title' => 'إدارة العملاء',
        'subtitle' => 'العملة الافتراضية وقواعد العملاء المحتملين',
        'icon' => 'tabler-users',
        'fields' => [
            ['key' => 'crm.default_currency', 'label' => 'العملة الافتراضية', 'help' => 'العملة المستخدمة افتراضيًا للعملاء.', 'type' => 'select', 'default' => 'EGP', 'options' => $currencies],
            ['key' => 'crm.unique_phone', 'label' => 'منع تكرار رقم الهاتف', 'help' => 'عدم السماح بتسجيل عميلين بنفس رقم الهاتف.', 'type' => 'bool', 'default' => false],
            ['key' => 'crm.require_loss_reason', 'label' => 'إلزام سبب الخسارة', 'help' => 'طلب سبب عند تحويل العميل المحتمل إلى خسارة.', 'type' => 'bool', 'default' => false],
        ],
    ],
    'projects' => [
        'title' => 'إدارة المشاريع',
        'subtitle' => 'بادئات الترقيم وقواعد التقدم والتأخير',
        'icon' => 'tabler-briefcase',
        'fields' => [
            ['key' => 'projects.project_prefix', 'label' => 'بادئة كود المشروع', 'help' => 'تُضاف قبل رقم المشروع.', 'type' => 'string', 'default' => 'PRJ-'],
            ['key' => 'projects.task_prefix', 'label' => 'بادئة كود المهمة', 'help' => 'تُضاف قبل رقم المهمة.', 'type' => 'string', 'default' => 'TSK-'],
            ['key' => 'projects.progress_in_progress', 'label' => 'نسبة التقدم عند «قيد التنفيذ» %', 'help' => 'نسبة الإنجاز الافتراضية للمهمة قيد التنفيذ.', 'type' => 'int', 'default' => 50, 'min' => 0, 'max' => 100],
            ['key' => 'projects.progress_review', 'label' => 'نسبة التقدم عند «المراجعة» %', 'help' => 'نسبة الإنجاز الافتراضية للمهمة قيد المراجعة.', 'type' => 'int', 'default' => 75, 'min' => 0, 'max' => 100],
            ['key' => 'projects.non_overdue_statuses', 'label' => 'حالات لا تُعد متأخرة', 'help' => 'المهام بهذه الحالات لا تُحتسب متأخرة.', 'type' => 'multiselect', 'default' => ['completed', 'cancelled'], 'options' => $taskStatuses],
        ],
    ],
    'hr' => [
        'title' => 'الموارد البشرية',
        'subtitle' => 'العطلة الأسبوعية والحضور والرواتب',
        'icon' => 'tabler-id-badge-2',
        'fields' => [
            ['key' => 'hr.weekend_days', 'label' => 'أيام العطلة الأسبوعية', 'help' => 'الأيام التي لا تُحتسب أيام عمل.', 'type' => 'multiselect', 'default' => ['fri', 'sat'], 'options' => $days],
            ['key' => 'hr.attendance_edit_days', 'label' => 'مهلة تعديل الحضور (أيام)', 'help' => 'عدد الأيام المسموح فيها بتعديل سجل الحضور.', 'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365],
            ['key' => 'hr.leave_past_days', 'label' => 'مهلة طلب إجازة بأثر رجعي (أيام)', 'help' => 'أقصى عدد أيام سابقة يمكن طلب إجازة عنها.', 'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365],
            ['key' => 'hr.salary_day_divisor', 'label' => 'مقسوم أيام الراتب', 'help' => 'عدد الأيام المستخدم لحساب أجر اليوم.', 'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 31],
            ['key' => 'hr.late_grace_minutes', 'label' => 'سماحية التأخير (دقائق)', 'help' => 'دقائق مسموحة قبل احتساب التأخير.', 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 240],
        ],
    ],
    'inventory' => [
        'title' => 'المخزون',
        'subtitle' => 'الرصيد السالب وحد التنبيه',
        'icon' => 'tabler-package',
        'fields' => [
            ['key' => 'inventory.allow_negative_stock', 'label' => 'السماح بالرصيد السالب', 'help' => 'السماح بصرف كمية أكبر من الرصيد المتاح.', 'type' => 'bool', 'default' => false],
            ['key' => 'inventory.low_stock_threshold', 'label' => 'حد انخفاض المخزون', 'help' => 'اتركه فارغًا لتعطيل التنبيه.', 'type' => 'int', 'default' => null, 'min' => 0, 'max' => 1000000, 'nullable' => true],
        ],
    ],
    'accounting' => [
        'title' => 'الحسابات',
        'subtitle' => 'العملة والضريبة وبادئات المستندات',
        'icon' => 'tabler-calculator',
        'fields' => [
            ['key' => 'accounting.default_currency', 'label' => 'العملة الافتراضية', 'help' => 'العملة الأساسية للحسابات.', 'type' => 'select', 'default' => 'EGP', 'options' => $currencies],
            ['key' => 'accounting.default_tax_rate', 'label' => 'نسبة الضريبة الافتراضية %', 'help' => 'تُطبق افتراضيًا على المستندات.', 'type' => 'decimal', 'default' => 0, 'min' => 0, 'max' => 100],
            ['key' => 'accounting.invoice_prefix', 'label' => 'بادئة الفواتير', 'help' => 'تُضاف قبل رقم الفاتورة.', 'type' => 'string', 'default' => 'INV-'],
            ['key' => 'accounting.expense_prefix', 'label' => 'بادئة المصروفات', 'help' => 'تُضاف قبل رقم المصروف.', 'type' => 'string', 'default' => 'EXP-'],
            ['key' => 'accounting.payment_prefix', 'label' => 'بادئة المدفوعات', 'help' => 'تُضاف قبل رقم الدفعة.', 'type' => 'string', 'default' => 'PAY-'],
            ['key' => 'accounting.decimal_places', 'label' => 'عدد الخانات العشرية', 'help' => 'دقة عرض المبالغ.', 'type' => 'int', 'default' => 2, 'min' => 0, 'max' => 4],
            ['key' => 'accounting.fiscal_year_start_month', 'label' => 'شهر بداية السنة المالية', 'help' => 'الشهر الذي تبدأ فيه السنة المالية.', 'type' => 'select', 'default' => 1, 'options' => $months],
        ],
    ],
    'estimation' => [
        'title' => 'المقايسة',
        'subtitle' => 'بنود المقايسة والأسعار والضريبة',
        'icon' => 'tabler-ruler-measure',
        'fields' => [
            ['key' => 'estimation.price_quote_prefix', 'label' => 'بادئة عرض السعر', 'help' => 'تُضاف قبل رقم عرض السعر.', 'type' => 'string', 'default' => 'PSQ-'],
            ['key' => 'estimation.estimate_prefix', 'label' => 'بادئة التقدير', 'help' => 'تُضاف قبل رقم التقدير.', 'type' => 'string', 'default' => 'EST-'],
            ['key' => 'estimation.default_tax_rate', 'label' => 'نسبة الضريبة الافتراضية %', 'help' => 'تُطبق افتراضيًا على التقديرات.', 'type' => 'decimal', 'default' => 0, 'min' => 0, 'max' => 100],
            ['key' => 'estimation.tax_mode', 'label' => 'طريقة احتساب الضريبة', 'help' => 'على مستوى كل بند أو على المستند ككل.', 'type' => 'select', 'default' => 'document', 'options' => ['per_line' => 'لكل بند', 'document' => 'على المستند']],
            ['key' => 'estimation.estimate_validity_days', 'label' => 'مدة صلاحية التقدير (أيام)', 'help' => 'اتركه فارغًا لعدم تحديد مدة.', 'type' => 'int', 'default' => null, 'min' => 1, 'max' => 3650, 'nullable' => true],
        ],
    ],
];
