<?php

$currencies = ['EGP' => 'جنيه مصري (EGP)', 'SAR' => 'ريال سعودي (SAR)', 'AED' => 'درهم إماراتي (AED)', 'USD' => 'دولار أمريكي (USD)', 'EUR' => 'يورو (EUR)'];
$days = ['sun' => 'الأحد', 'mon' => 'الاثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة', 'sat' => 'السبت'];
$months = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
$taskStatuses = ['todo' => 'قيد الانتظار', 'in_progress' => 'قيد التنفيذ', 'review' => 'قيد المراجعة', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

// Field: key, label, help, type (bool|int|decimal|string|select|multiselect), default, options?, min?, max?, nullable?
return [
    'crm' => [
        'group' => 'مسار المبيعات',
        'title' => 'إدارة العملاء',
        'subtitle' => 'العملة الافتراضية وقواعد العملاء المحتملين',
        'icon' => 'tabler-users',
        'links' => [
            ['group' => 'التنظيم', 'title' => 'المستخدمون', 'description' => 'حسابات الموظفين وبياناتهم', 'icon' => 'tabler-users', 'href' => '/hr/employees', 'can' => ['hr.employees.view']],
            ['group' => 'التنظيم', 'title' => 'الأدوار والصلاحيات', 'description' => 'أدوار المستخدمين وصلاحيات كل دور', 'icon' => 'tabler-shield', 'href' => '/roles', 'can' => ['settings.roles.view']],
            ['group' => 'التنظيم', 'title' => 'الفرق', 'description' => 'فرق المبيعات وأعضاؤها', 'icon' => 'tabler-users-group', 'href' => '/system/settings/crm-teams', 'can' => ['settings.system.view']],
            ['group' => 'مسار المبيعات', 'title' => 'إدارة المراحل', 'description' => 'مراحل متابعة العملاء المحتملين', 'icon' => 'tabler-git-branch', 'href' => '/system/settings/crm-stages', 'can' => ['clients.manage_lead_statuses']],
            ['group' => 'مسار المبيعات', 'title' => 'مصادر العملاء', 'description' => 'من أين يصل العملاء إليك', 'icon' => 'tabler-antenna', 'href' => '/system/settings/crm-options/lead_source', 'can' => ['settings.system.view']],
            ['group' => 'مسار المبيعات', 'title' => 'أسباب الخسارة', 'description' => 'أسباب مقترحة عند خسارة العميل', 'icon' => 'tabler-mood-sad', 'href' => '/system/settings/crm-options/loss_reason', 'can' => ['settings.system.view']],
            ['group' => 'مسار المبيعات', 'title' => 'الأولويات', 'description' => 'درجات أولوية العملاء', 'icon' => 'tabler-flag', 'href' => '/system/settings/crm-options/priority', 'can' => ['settings.system.view']],
            ['group' => 'التشغيل', 'title' => 'أنواع الأنشطة', 'description' => 'تصنيف أنشطة المتابعة', 'icon' => 'tabler-activity', 'href' => '/system/settings/crm-options/activity_type', 'can' => ['settings.system.view']],
            ['group' => 'التشغيل', 'title' => 'أنواع الاجتماعات', 'description' => 'تصنيف الاجتماعات في التقويم', 'icon' => 'tabler-calendar-event', 'href' => '/system/settings/crm-options/meeting_type', 'can' => ['settings.system.view']],
            ['group' => 'التشغيل', 'title' => 'التوزيع التلقائي', 'description' => 'توزيع العملاء الجدد بالدور', 'icon' => 'tabler-arrows-shuffle', 'href' => '/system/settings/crm-assignment', 'can' => ['settings.system.view']],
        ],
        'fields' => [
            ['key' => 'crm.default_currency', 'label' => 'العملة الافتراضية', 'help' => 'العملة المستخدمة افتراضيًا للعملاء.', 'type' => 'select', 'default' => 'EGP', 'options' => $currencies],
            ['key' => 'crm.unique_phone', 'label' => 'منع تكرار رقم الهاتف', 'help' => 'عدم السماح بتسجيل عميلين بنفس رقم الهاتف.', 'type' => 'bool', 'default' => false],
            ['key' => 'crm.require_loss_reason', 'label' => 'إلزام سبب الخسارة', 'help' => 'طلب سبب عند تحويل العميل المحتمل إلى خسارة.', 'type' => 'bool', 'default' => false],
            ['key' => 'crm.allow_reopen_lost', 'label' => 'السماح بإعادة فتح العميل المفقود', 'help' => 'عند الإيقاف لا يمكن نقل العميل من مرحلة الفقد.', 'type' => 'bool', 'default' => true],
            ['key' => 'crm.allow_leave_done', 'label' => 'السماح بنقل العميل بعد إتمام الصفقة', 'help' => 'عند الإيقاف لا يمكن نقل العميل من مرحلة الصفقة المكتملة.', 'type' => 'bool', 'default' => false],
        ],
    ],
    'projects' => [
        'group' => 'التشغيل',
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
        'group' => 'التشغيل',
        'title' => 'الموارد البشرية',
        'subtitle' => 'العطلة الأسبوعية والحضور والرواتب',
        'icon' => 'tabler-id-badge-2',
        'links' => [
            ['group' => 'التنظيم', 'title' => 'الأقسام', 'description' => 'أقسام الشركة', 'icon' => 'tabler-building', 'href' => '/hr/departments', 'can' => ['hr.departments.view']],
            ['group' => 'التنظيم', 'title' => 'المسميات الوظيفية', 'description' => 'وظائف الموظفين', 'icon' => 'tabler-briefcase', 'href' => '/hr/designations', 'can' => ['hr.designations.view']],
            ['group' => 'التشغيل', 'title' => 'الورديات', 'description' => 'مواعيد العمل وتوزيع الموظفين', 'icon' => 'tabler-clock', 'href' => '/hr/shifts', 'can' => ['hr.shifts.view']],
            ['group' => 'التشغيل', 'title' => 'أنواع المكافآت', 'description' => 'أنواع التقدير والتكريم', 'icon' => 'tabler-award', 'href' => '/hr/award-types', 'can' => ['hr.appreciations.view']],
        ],
        'fields' => [
            ['key' => 'hr.weekend_days', 'label' => 'أيام العطلة الأسبوعية', 'help' => 'الأيام التي لا تُحتسب أيام عمل.', 'type' => 'multiselect', 'default' => ['fri', 'sat'], 'options' => $days],
            ['key' => 'hr.attendance_edit_days', 'label' => 'مهلة تعديل الحضور (أيام)', 'help' => 'عدد الأيام المسموح فيها بتعديل سجل الحضور.', 'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365],
            ['key' => 'hr.leave_past_days', 'label' => 'مهلة طلب إجازة بأثر رجعي (أيام)', 'help' => 'أقصى عدد أيام سابقة يمكن طلب إجازة عنها.', 'type' => 'int', 'default' => 7, 'min' => 0, 'max' => 365],
            ['key' => 'hr.salary_day_divisor', 'label' => 'مقسوم أيام الراتب', 'help' => 'عدد الأيام المستخدم لحساب أجر اليوم.', 'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 31],
            ['key' => 'hr.late_grace_minutes', 'label' => 'سماحية التأخير (دقائق)', 'help' => 'دقائق مسموحة قبل احتساب التأخير.', 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 240],
        ],
    ],
    'inventory' => [
        'group' => 'التشغيل',
        'title' => 'المخزون',
        'subtitle' => 'الرصيد السالب وحد التنبيه',
        'icon' => 'tabler-package',
        'links' => [
            ['group' => 'التنظيم', 'title' => 'المخازن', 'description' => 'المخازن ومواقعها', 'icon' => 'tabler-building-warehouse', 'href' => '/inventory/warehouses', 'can' => ['warehouses.main.view']],
            ['group' => 'التنظيم', 'title' => 'إضافة صنف', 'description' => 'تسجيل صنف مخزني جديد', 'icon' => 'tabler-package', 'href' => '/inventory/items/create', 'can' => ['warehouses.main.view', 'warehouses.items.create']],
            ['group' => 'التنظيم', 'title' => 'إعدادات الوحدات', 'description' => 'أنواع الوحدات وحالاتها في بيانات العميل', 'icon' => 'tabler-building', 'href' => '/system/settings/crm-options/unit_type', 'can' => ['clients.manage_unit_options']],
        ],
        'fields' => [
            ['key' => 'inventory.allow_negative_stock', 'label' => 'السماح بالرصيد السالب', 'help' => 'السماح بصرف كمية أكبر من الرصيد المتاح.', 'type' => 'bool', 'default' => false],
            ['key' => 'inventory.low_stock_threshold', 'label' => 'حد انخفاض المخزون', 'help' => 'اتركه فارغًا لتعطيل التنبيه.', 'type' => 'int', 'default' => null, 'min' => 0, 'max' => 1000000, 'nullable' => true],
        ],
    ],
    'accounting' => [
        'group' => 'التشغيل',
        'title' => 'الحسابات',
        'subtitle' => 'العملة والضريبة وبادئات المستندات',
        'icon' => 'tabler-calculator',
        'links' => [
            ['group' => 'التنظيم', 'title' => 'دليل الحسابات', 'description' => 'شجرة الحسابات المحاسبية', 'icon' => 'tabler-list-tree', 'href' => '/finance/chart-of-accounts', 'can' => ['finance.dashboard.view', 'finance.chart_of_accounts.view']],
            ['group' => 'التنظيم', 'title' => 'الحسابات البنكية', 'description' => 'حسابات البنوك والخزائن', 'icon' => 'tabler-building-bank', 'href' => '/finance/bank-accounts', 'can' => ['finance.dashboard.view', 'finance.bank_accounts.view']],
        ],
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
        'group' => 'مسار المبيعات',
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
