<?php

$currencies = ['EGP' => 'جنيه مصري (EGP)', 'SAR' => 'ريال سعودي (SAR)', 'AED' => 'درهم إماراتي (AED)', 'USD' => 'دولار أمريكي (USD)', 'EUR' => 'يورو (EUR)'];
$days = ['sun' => 'الأحد', 'mon' => 'الاثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة', 'sat' => 'السبت'];
$months = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
$taskStatuses = ['todo' => 'قيد الانتظار', 'in_progress' => 'قيد التنفيذ', 'review' => 'قيد المراجعة', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

$boqGuide = json_decode((string) @file_get_contents(__DIR__.'/../database/data/boq_account_guide.json'), true) ?: ['trades' => [], 'expense_types' => [], 'sources' => []];
$boqGuideTemplate = implode("\n", array_map(fn ($t) => implode("\n", [$t['trade'], ...array_map(fn ($i) => '- '.$i, $t['items'])]), $boqGuide['trades']));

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
    'boq' => [
        'group' => 'التشغيل',
        'title' => 'المقايسة',
        'subtitle' => 'النصوص الثابتة في ملف المقايسة الذي يُرسل للعميل',
        'icon' => 'tabler-file-invoice',
        'fields' => [
            ['key' => 'boq.company_name', 'label' => 'اسم الشركة', 'help' => 'يظهر في رأس الملف.', 'type' => 'text', 'default' => 'MR Architecture Studio'],
            ['key' => 'boq.company_tagline', 'label' => 'وصف الشركة', 'help' => 'سطر تحت اسم الشركة.', 'type' => 'text', 'default' => 'للاستشارات الهندسية وإدارة المشاريع', 'nullable' => true],
            ['key' => 'boq.title', 'label' => 'عنوان المقايسة', 'help' => 'العنوان الرئيسي في الملف.', 'type' => 'text', 'default' => 'مقايسة أعمال وتشطيبات'],
            ['key' => 'boq.subtitle', 'label' => 'العنوان الفرعي', 'help' => 'تحت العنوان الرئيسي.', 'type' => 'text', 'default' => '(BOQ) بيان كميات وأسعار', 'nullable' => true],
            ['key' => 'boq.intro', 'label' => 'فقرة تمهيدية', 'help' => 'نص اختياري يظهر تحت العنوان.', 'type' => 'textarea', 'default' => '', 'nullable' => true],
            ['key' => 'boq.notes', 'label' => 'الملاحظات الثابتة', 'help' => 'كل سطر ملاحظة مستقلة.', 'type' => 'textarea', 'default' => "الأسعار شاملة توريد وتنفيذ الأعمال حسب المواصفات.\nالأسعار سارية لمدة 30 يوم من تاريخ الإصدار.\nأي تعديلات في الكميات أو المواصفات يتم إعادة التسعير.", 'nullable' => true],
            ['key' => 'boq.footer_address', 'label' => 'العنوان (التذييل)', 'help' => '', 'type' => 'text', 'default' => 'القاهرة الجديدة - التجمع الخامس', 'nullable' => true],
            ['key' => 'boq.footer_email', 'label' => 'البريد (التذييل)', 'help' => '', 'type' => 'text', 'default' => 'info@mr-arch.com', 'nullable' => true],
            ['key' => 'boq.footer_phone', 'label' => 'الهاتف (التذييل)', 'help' => '', 'type' => 'text', 'default' => '+20 100 123 4567', 'nullable' => true],
            ['key' => 'boq.footer_website', 'label' => 'الموقع الإلكتروني (التذييل)', 'help' => '', 'type' => 'text', 'default' => 'www.mr-arch.com', 'nullable' => true],
            ['key' => 'boq.default_admin_pct', 'label' => 'نسبة المصاريف الإدارية الافتراضية %', 'help' => 'للمقايسات الجديدة.', 'type' => 'decimal', 'default' => 10, 'min' => 0, 'max' => 100],
            ['key' => 'boq.default_vat_pct', 'label' => 'نسبة الضريبة الافتراضية %', 'help' => 'للمقايسات الجديدة.', 'type' => 'decimal', 'default' => 14, 'min' => 0, 'max' => 100],
        ],
    ],
    'boq_guide' => [
        'group' => 'التشغيل',
        'title' => 'دليل الحسابات للمشاريع',
        'subtitle' => 'البنود والبيانات الفرعية التي تظهر في دليل الحسابات الداخلي لكل مقايسة',
        'icon' => 'tabler-list-tree',
        'fields' => [
            ['key' => 'boq_guide.template', 'label' => 'الحسابات والبيانات الفرعية', 'help' => 'اكتب اسم الحساب (نوع الأعمال) في سطر، وتحته كل بيان فرعي في سطر يبدأ بـ "- ".', 'type' => 'textarea', 'default' => $boqGuideTemplate, 'nullable' => true],
            ['key' => 'boq_guide.expense_types', 'label' => 'أنواع الصرف', 'help' => 'كل نوع في سطر.', 'type' => 'textarea', 'default' => implode("\n", $boqGuide['expense_types']), 'nullable' => true],
            ['key' => 'boq_guide.sources', 'label' => 'جهات الصرف', 'help' => 'كل جهة في سطر.', 'type' => 'textarea', 'default' => implode("\n", $boqGuide['sources']), 'nullable' => true],
        ],
    ],
    'quote3d' => [
        'group' => 'مسار المبيعات',
        'title' => 'تصميم عرض سعر 3D',
        'subtitle' => 'النصوص الثابتة في ملف عرض السعر',
        'icon' => 'tabler-cube',
        'fields' => [
            ['key' => 'quote3d.title', 'label' => 'عنوان العرض', 'help' => '', 'type' => 'text', 'default' => 'العرض الفني والمالي'],
            ['key' => 'quote3d.project_label', 'label' => 'عنوان المشروع', 'help' => '', 'type' => 'text', 'default' => 'المشروع'],
            ['key' => 'quote3d.owner_label', 'label' => 'عنوان المالك', 'help' => '', 'type' => 'text', 'default' => 'المالك'],
            ['key' => 'quote3d.area_label', 'label' => 'عنوان مساحة الوحدة', 'help' => '', 'type' => 'text', 'default' => 'مساحة الوحدة'],
            ['key' => 'quote3d.description_title', 'label' => 'عنوان وصف الأعمال', 'help' => '', 'type' => 'text', 'default' => 'وصف الأعمال'],
            ['key' => 'quote3d.works_3d_title', 'label' => 'عنوان أعمال 3D', 'help' => '', 'type' => 'text', 'default' => 'أعمال التصميمات ثلاثية الأبعاد (3D)'],
            ['key' => 'quote3d.works_interior_title', 'label' => 'عنوان أعمال التصميم الداخلي', 'help' => '', 'type' => 'text', 'default' => 'أعمال التصميم الداخلي للوحدة بالكامل'],
            ['key' => 'quote3d.scope_title', 'label' => 'عنوان نطاق الأعمال', 'help' => '', 'type' => 'text', 'default' => 'نطاق الأعمال'],
            ['key' => 'quote3d.financial_title', 'label' => 'عنوان العرض المالي', 'help' => '', 'type' => 'text', 'default' => 'العرض المالي'],
            ['key' => 'quote3d.cost_label', 'label' => 'نص تكلفة الأعمال', 'help' => '', 'type' => 'text', 'default' => 'تكلفة إجمالي الأعمال السابق ذكرها:'],
            ['key' => 'quote3d.duration_prefix', 'label' => 'نص قبل المدة الزمنية', 'help' => 'يظهر قبل مدة التنفيذ.', 'type' => 'text', 'default' => 'وذلك في مدة زمنية قدرها'],
            ['key' => 'quote3d.duration_suffix', 'label' => 'نص بعد المدة الزمنية', 'help' => 'يظهر بعد مدة التنفيذ.', 'type' => 'text', 'default' => 'لا يشمل العطلات والإجازات الرسمية.', 'nullable' => true],
            ['key' => 'quote3d.payment_title', 'label' => 'عنوان طريقة السداد', 'help' => '', 'type' => 'text', 'default' => 'طريقة السداد'],
            ['key' => 'quote3d.notes_title', 'label' => 'عنوان الملاحظات', 'help' => '', 'type' => 'text', 'default' => 'ملاحظات'],
            ['key' => 'quote3d.thanks', 'label' => 'عبارة الختام', 'help' => '', 'type' => 'text', 'default' => 'وتفضلوا بقبول وافر التحية والتقدير..', 'nullable' => true],
            ['key' => 'quote3d.sign_left', 'label' => 'خانة التوقيع (الأولى)', 'help' => '', 'type' => 'text', 'default' => 'مدير المكتب الفني', 'nullable' => true],
            ['key' => 'quote3d.sign_right', 'label' => 'خانة التوقيع (الثانية)', 'help' => '', 'type' => 'text', 'default' => 'اسم العميل', 'nullable' => true],
            // قيم تُعبّأ تلقائياً في نموذج عرض سعر جديد (قابلة للتعديل لكل عرض)
            ['key' => 'quote3d.default_subtitle', 'label' => 'العنوان الفرعي الافتراضي', 'help' => 'يُعبّأ في كل عرض جديد.', 'type' => 'text', 'default' => 'أعمال التصميمات الوحدة السكنية'],
            ['key' => 'quote3d.default_city', 'label' => 'المدينة الافتراضية', 'help' => '', 'type' => 'text', 'default' => 'القاهرة'],
            ['key' => 'quote3d.default_project', 'label' => 'المشروع الافتراضي', 'help' => '', 'type' => 'text', 'default' => 'تشطيب وحدة سكنية'],
            ['key' => 'quote3d.default_duration', 'label' => 'مدة التنفيذ الافتراضية', 'help' => 'مثال: 45 يوم عمل (شهر ونصف).', 'type' => 'text', 'default' => '45 يوم عمل (شهر ونصف)'],
            ['key' => 'quote3d.default_works_3d', 'label' => 'بنود أعمال 3D', 'help' => 'كل بند في سطر.', 'type' => 'textarea', 'default' => "لقطات الريسبشن.\nلقطات الليفنج.\nلقطات من التراس.\nلقطات المطبخ.\nلقطات من السلم.\nلقطات من غرفة الماستر شامل الدريسنج والحمام.\nلقطات من الحمام الرئيسي.\nلقطات من الغرف.", 'nullable' => true],
            ['key' => 'quote3d.default_works_interior', 'label' => 'بنود أعمال التصميم الداخلي', 'help' => 'كل بند في سطر.', 'type' => 'textarea', 'default' => "لوحات الأعمال الصحية.\nلوحات الأسقف.\nلوحات تجاليد وديكورات الحوائط.\nلوحات الكهرباء.\nلوحات الإضاءة.\nلوحات التكييفات.\nمقايسة أعمال متكاملة تشمل جداول الكميات والمساحات وتوصيف البنود.", 'nullable' => true],
            ['key' => 'quote3d.default_scope', 'label' => 'نطاق الأعمال', 'help' => 'كل فقرة في سطر.', 'type' => 'textarea', 'default' => "مراجعة الرفع المساحي للوحدة وعمل معاينة لها عن طريق المهندسين المختصين وضبط اللوحات المعمارية للوحدة بالمقاسات الحقيقية من الواقع لتقديم لوحات As Built.\nدراسة متطلبات العميل واحتياجاته والعمل على الوصول إلى تصميم معماري متكامل مع دراسة جميع الفراغات لتقديم أفضل الحلول للمساحات وتوزيع الفرش والإضاءة طبقاً للطراز المعماري الذي يفضله العميل مع التعديل مرتين فقط مع مراعاة المواصفات الفنية والكود المصري للمنشآت السكنية.\nتقديم اقتراحات للطراز المعماري المختار ( Mood board ) مع عرض الاقتراحات للألوان وأشكال الديكورات والفرش ووحدات الإضاءة ووحدات الحمام والخلاطات والاكسسوارات وأدوات الزينة وأنواع الأرضيات.\nتقديم باكدج متكامل يتكون من ملف PDF لعدد من اللوحات المعمارية لكل دور، مع ملف PDF لعرض التصميم بصورة ثلاثية الأبعاد 3D.", 'nullable' => true],
            ['key' => 'quote3d.default_payment', 'label' => 'طريقة السداد (النسب)', 'help' => 'كل دفعة في سطر، ويمكن تغيير النسب والنصوص.', 'type' => 'textarea', 'default' => "85% دفعة مقدمة بقيمة ...... ج.م.\n15% عند تقديم الباكج متكامل.", 'nullable' => true],
            ['key' => 'quote3d.default_notes', 'label' => 'الملاحظات', 'help' => 'كل ملاحظة في سطر (مثل نسبة الضريبة ومدة سريان العرض).', 'type' => 'textarea', 'default' => "العرض لا يشمل ضريبة القيمة المضافة وتمثل 14%.\nالعرض ساري لمدة 14 يوماً من تاريخ التقديم.\nالأعمال تشمل فقط الأعمال المذكورة في العرض الفني، وأي أعمال إضافية يُقدَّم لها عرض منفصل.\nيتم تقديم جميع الأعمال المتفق عليها في ملفات PDF وإرسالها للعميل بأي وسيلة يتم الاتفاق عليها.", 'nullable' => true],
        ],
    ],
];
