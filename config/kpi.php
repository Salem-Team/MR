<?php

declare(strict_types=1);

/**
 * واجهات KPI: قيم العرض والقوائم (مصدر واحد للخادم → Inertia).
 * منطق الحساب يبقى في KpiCalculationService؛ المفاتيح هنا يجب أن تطابق أنواع القواعد المدعومة.
 */
return [
    'calculation_types' => [
        ['value' => 'dynamic', 'label' => 'ديناميكي (حساب تلقائي)'],
        ['value' => 'manual', 'label' => 'يدوي (إدخال يدوي)'],
    ],

    'rule_types' => [
        ['value' => 'task_completion_percentage', 'label' => 'نسبة إتمام المهام', 'project_scoped' => true],
        ['value' => 'task_count', 'label' => 'عدد المهام', 'project_scoped' => true],
        ['value' => 'hr_attendance_rate', 'label' => 'معدل الحضور (موارد بشرية)', 'project_scoped' => false],
        ['value' => 'hr_employee_performance_avg', 'label' => 'متوسط أداء الموظفين', 'project_scoped' => false],
        ['value' => 'finance_invoice_total', 'label' => 'إجمالي الفواتير (مالية)', 'project_scoped' => true],
        ['value' => 'finance_expense_total', 'label' => 'إجمالي المصروفات (مالية)', 'project_scoped' => true],
        ['value' => 'finance_net_profit', 'label' => 'صافي الربح (إيرادات − مصروفات)', 'project_scoped' => true],
        ['value' => 'project_avg_progress', 'label' => 'متوسط تقدم المشاريع', 'project_scoped' => true],
        ['value' => 'project_completion_rate', 'label' => 'نسبة المشاريع المكتملة', 'project_scoped' => true],
        ['value' => 'project_delayed_count', 'label' => 'مشاريع متأخرة (عدد)', 'project_scoped' => true],
    ],

    'performance_directions' => [
        ['value' => 'higher_is_better', 'label' => 'كلما زادت القيمة كان أفضل'],
        ['value' => 'lower_is_better', 'label' => 'كلما قلت القيمة كان أفضل (مثل المصروف)'],
    ],

    'hr_metrics' => [
        ['value' => 'performance_score', 'label' => 'درجة الأداء'],
        ['value' => 'attendance_percentage', 'label' => 'نسبة الحضور المسجلة'],
    ],

    'units' => [
        ['value' => 'percentage', 'label' => 'نسبة مئوية (%)'],
        ['value' => 'number', 'label' => 'عدد'],
        ['value' => 'currency', 'label' => 'عملة'],
    ],

    'period_types' => [
        ['value' => 'day', 'label' => 'يوم'],
        ['value' => 'week', 'label' => 'أسبوع'],
        ['value' => 'month', 'label' => 'شهر'],
        ['value' => 'quarter', 'label' => 'ربع سنوي'],
        ['value' => 'year', 'label' => 'سنة'],
        ['value' => 'custom', 'label' => 'مخصص'],
    ],

    'task_statuses' => [
        ['value' => 'todo', 'label' => 'قيد الانتظار'],
        ['value' => 'in_progress', 'label' => 'قيد التنفيذ'],
        ['value' => 'review', 'label' => 'مراجعة'],
        ['value' => 'completed', 'label' => 'مكتملة'],
        ['value' => 'cancelled', 'label' => 'ملغاة'],
    ],

    'defaults' => [
        'target_value' => 90,
        'unit' => 'percentage',
    ],

    'default_calculation_rule' => [
        'type' => 'task_completion_percentage',
        'performance_direction' => 'higher_is_better',
        'project_id' => null,
        'metric' => 'performance_score',
        'count_incomplete_as_present' => true,
        'status_filter' => ['todo', 'in_progress', 'review', 'completed'],
    ],

    /** تسميات حالة الأداء (KPI / فترات) */
    'performance_status' => [
        'on_track' => ['label' => 'على المسار', 'color' => 'success'],
        'at_risk' => ['label' => 'في خطر', 'color' => 'warning'],
        'off_track' => ['label' => 'خارج المسار', 'color' => 'error'],
    ],

    'index' => [
        'is_active_filter_options' => [
            ['value' => '', 'label' => 'الكل'],
            ['value' => '1', 'label' => 'نشط'],
            ['value' => '0', 'label' => 'غير نشط'],
        ],
        'table_headers' => [
            ['title' => 'اسم المؤشر', 'key' => 'name', 'sortable' => true],
            ['title' => 'الإدارة', 'key' => 'department', 'sortable' => true],
            ['title' => 'نوع الحساب', 'key' => 'calculation_type', 'sortable' => true],
            ['title' => 'القيمة المستهدفة', 'key' => 'target_value', 'sortable' => true],
            ['title' => 'القيمة الحالية', 'key' => 'current_value', 'sortable' => true],
            ['title' => 'الإنجاز %', 'key' => 'achievement', 'sortable' => true],
            ['title' => 'الأداء', 'key' => 'performance', 'sortable' => true],
            ['title' => 'الحالة', 'key' => 'is_active', 'sortable' => true],
            ['title' => 'الإجراءات', 'key' => 'actions', 'sortable' => false],
        ],
        'activity_series_name' => 'عدد القياسات',
        'chart_pie_label_order' => ['on_track', 'at_risk', 'off_track'],
    ],

    'report' => [
        'series_target' => 'المستهدف',
        'series_actual' => 'الفعلي',
        'series_measured' => 'القيمة المقاسة',
        'y_axis_value_prefix' => 'القيمة',
    ],
];
