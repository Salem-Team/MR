<?php

return [

    'enabled' => env('ADAPTIVE_UX_ENABLED', true),

    /** Seconds — aggregated payload per user (avoid recomputing on every request). */
    'cache_ttl_seconds' => (int) env('ADAPTIVE_UX_CACHE_TTL', 600),

    'thresholds' => [
        'new_user_max_account_days' => 14,
        'new_user_max_events_90d' => 25,
        'power_user_events_90d' => 200,
        /** If account older than 60 days and this many events → power. */
        'power_user_events_90d_alt' => 80,
    ],

    /** Flag paths where many repeated page_views in 24h may indicate friction. */
    'friction' => [
        'repeat_page_views_24h' => 5,
    ],

    /**
     * Role-based visit «boost» for shortcut ordering (no ML). Real tracked views still count;
     * boosts help cold-start and nudge relevant modules per role. Omitted paths unchanged.
     *
     * @var array<string, list<array{path: string, boost: int, permission: ?string}>>
     */
    'role_path_boost' => [
        'default' => [
            ['path' => '/dashboard', 'boost' => 3, 'permission' => 'dashboard.view'],
        ],
        'employee' => [
            ['path' => '/work/tasks', 'boost' => 14, 'permission' => 'work.tasks.view'],
            ['path' => '/work/projects', 'boost' => 12, 'permission' => 'work.projects.view'],
            ['path' => '/hr/attendance', 'boost' => 10, 'permission' => 'hr.attendance.view'],
            ['path' => '/calendar', 'boost' => 6, 'permission' => null],
        ],
        'staff' => [
            ['path' => '/work/tasks', 'boost' => 14, 'permission' => 'work.tasks.view'],
            ['path' => '/work/projects', 'boost' => 12, 'permission' => 'work.projects.view'],
            ['path' => '/clients', 'boost' => 8, 'permission' => 'clients.view'],
            ['path' => '/calendar', 'boost' => 6, 'permission' => null],
        ],
        'manager' => [
            ['path' => '/work/projects', 'boost' => 12, 'permission' => 'work.projects.view'],
            ['path' => '/hr/employees', 'boost' => 10, 'permission' => 'hr.employees.view'],
            ['path' => '/work/tasks', 'boost' => 10, 'permission' => 'work.tasks.view'],
            ['path' => '/tickets', 'boost' => 6, 'permission' => 'tickets.view'],
        ],
        'admin' => [
            ['path' => '/clients', 'boost' => 10, 'permission' => 'clients.view'],
            ['path' => '/work/projects', 'boost' => 10, 'permission' => 'work.projects.view'],
            ['path' => '/finance/invoices', 'boost' => 8, 'permission' => 'finance.invoices.view'],
        ],
        'superadmin' => [
            ['path' => '/observability', 'boost' => 6, 'permission' => null],
            ['path' => '/work/projects', 'boost' => 12, 'permission' => 'work.projects.view'],
        ],
        'client' => [
            ['path' => '/tickets', 'boost' => 10, 'permission' => 'tickets.view'],
            ['path' => '/calendar', 'boost' => 6, 'permission' => null],
        ],
        'partner' => [
            ['path' => '/work/projects', 'boost' => 10, 'permission' => 'work.projects.view'],
            ['path' => '/tickets', 'boost' => 8, 'permission' => 'tickets.view'],
        ],
    ],

    /**
     * Exact path => Arabic label for shortcuts / friction messages.
     * Extend as you add high-traffic CRM routes.
     */
    'path_labels' => [
        '/dashboard' => 'لوحة التحكم',
        '/work/projects' => 'المشاريع',
        '/work/tasks' => 'المهام',
        '/work/tasks/kanban' => 'لوحة المهام',
        '/clients' => 'العملاء',
        '/calendar' => 'التقويم',
        '/notifications/history' => 'سجل الإشعارات',
        '/hr/employees' => 'الموظفون',
        '/hr/attendance' => 'الحضور',
        '/finance/invoices' => 'الفواتير',
        '/tickets' => 'التذاكر',
        '/observability' => 'مراقبة النظام',
    ],

];
