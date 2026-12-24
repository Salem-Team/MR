<?php

declare(strict_types=1);

/**
 * Multi-tenant platform: one codebase, one database per tenant, tenant resolved from the request host.
 * Empty PLATFORM_ADMIN_DOMAIN = platform off, and the app behaves as a single-company install.
 */
return [
    'admin_domain' => strtolower(trim((string) env('PLATFORM_ADMIN_DOMAIN', ''))),
    /** Tenants without their own domain are served on {slug}.{apex}. */
    'apex' => strtolower(trim((string) env('PLATFORM_APEX', ''))),
    /** Extra hosts (besides APP_URL and loopback) that serve the original company. */
    'default_hosts' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('PLATFORM_DEFAULT_HOSTS', '')))))),
    /** Shown to the operator as the A record target for custom domains. */
    'server_ip' => env('PLATFORM_SERVER_IP', ''),
    'url_scheme' => env('PLATFORM_URL_SCHEME', 'https'),
    'url_port' => env('PLATFORM_URL_PORT', ''),

    /** Tenant registry database, and the prefix for the per-tenant databases. Defaults derive from DB_DATABASE. */
    'database' => env('PLATFORM_DB_DATABASE'),
    'tenant_database_prefix' => env('PLATFORM_TENANT_DB_PREFIX'),
    'php_binary' => env('PLATFORM_PHP_BINARY'),

    'reserved_slugs' => [
        'www', 'api', 'app', 'admin', 'mail', 'smtp', 'imap', 'ftp', 'ns1', 'ns2', 'cdn', 'static', 'assets', 'staging', 'dev', 'test',
        'dashboard', 'system', 'platform', 'tenants', 'support', 'status', 'blog', 'docs', 'default',
        // already served by other sites on the same apex
        'ai', 'axora-demo', 'azzam', 'cirreraapp', 'crm', 'dar-elkhebra', 'dokan-ward', 'international-center-for-consultancy',
        'jundy', 'mr', 'qt-erp-2026-036', 'rootkcrm', 'sweilam', 'systemrootk', 'vps-test', 'z',
    ],

    /** Identity of the admin panel itself (same palette as rootk-eg.com). */
    'brand' => [
        'displayName' => 'ROOTK Systems',
        'displayNameAr' => 'روتك سيستمز',
        'shortName' => 'ROOTK',
        'websiteTitle' => 'ROOTK Systems',
        'websiteDescription' => 'لوحة إدارة المستأجرين والاشتراكات',
        'logoLightUrl' => '/branding/rootk-mark.svg',
        'logoDarkUrl' => '/branding/rootk-mark-light.svg',
        'faviconUrl' => '/branding/rootk-mark.svg',
        'colors' => [
            'primary_color' => '#1D6FF2',
            'secondary_color' => '#001A5C',
            'accent_color' => '#3B82F6',
            'panel_color' => '#001A5C',
            'primary_hover' => '#00298E',
            'theme_color_light' => '#1D6FF2',
            'theme_color_dark' => '#001A5C',
        ],
    ],

    /**
     * Sellable modules.
     * permissions: slug prefixes from config/permissions_modules.php (a slug shared by several modules needs any one of them).
     * paths: URL prefixes; the longest match wins, so core_paths can carve pages out of a module.
     * requires: switched on together with the module, because its screens cannot work without them.
     */
    'modules' => [
        'crm' => [
            'label' => 'العملاء والمبيعات', 'icon' => 'tabler-users', 'hint' => 'العملاء المحتملون، رحلة العميل، الصفقات',
            'permissions' => ['leads', 'clients', 'crm', 'workflow'], 'paths' => ['leads', 'clients', 'crm', 'api/crm', 'api/v1/crm', 'api/v1/clients', 'reports/clients'],
        ],
        'work' => [
            'label' => 'المشاريع والمهام', 'icon' => 'tabler-folder', 'hint' => 'المشاريع، المهام، العقود، الخرائط الزمنية',
            'permissions' => ['work'], 'paths' => ['work', 'projects', 'api/tasks', 'api/v1/projects', 'api/v1/tasks', 'api/v1/contracts', 'reports/projects'],
            'requires' => ['crm'],
        ],
        'finance' => [
            'label' => 'المالية والحسابات', 'icon' => 'tabler-report-money', 'hint' => 'الفواتير، المدفوعات، عروض الأسعار، المحاسبة',
            'permissions' => ['finance', 'financial_records'], 'paths' => ['finance', 'custodies', 'reports/finance', 'reports/custodies'],
            'requires' => ['crm'],
        ],
        'hr' => [
            'label' => 'الموارد البشرية', 'icon' => 'tabler-id-badge-2', 'hint' => 'الحضور، الإجازات، الرواتب، مؤشرات الأداء',
            'permissions' => ['hr', 'kpis'], 'paths' => ['hr', 'kpis', 'reports/hr'],
        ],
        'inventory' => [
            'label' => 'المخازن والتوريد', 'icon' => 'tabler-building-warehouse', 'hint' => 'الأصناف، المخازن، أوامر التوريد، الأصول',
            'permissions' => ['inventory', 'warehouses', 'assets', 'workflow'], 'paths' => ['inventory', 'assets', 'reports/inventory'],
        ],
        'technical_office' => [
            'label' => 'المكتب الفني', 'icon' => 'tabler-ruler-2', 'hint' => 'طلبات الدراسة، النواقص، أوامر التوريد',
            'permissions' => ['workflow'], 'paths' => ['technical-office'],
            'requires' => ['crm', 'inventory'],
        ],
        'calendar' => ['label' => 'التقويم', 'icon' => 'tabler-calendar', 'hint' => 'المواعيد والتذكيرات', 'permissions' => ['calendar'], 'paths' => ['calendar']],
        'tickets' => ['label' => 'الشكاوى والدعم', 'icon' => 'tabler-ticket', 'hint' => 'تذاكر العملاء والموظفين', 'permissions' => ['tickets'], 'paths' => ['tickets']],
        'qr' => ['label' => 'رموز QR', 'icon' => 'tabler-qrcode', 'hint' => 'إنشاء وتتبع رموز الاستجابة', 'permissions' => ['qr'], 'paths' => ['qr']],
        'reports' => ['label' => 'التقارير الشاملة', 'icon' => 'tabler-chart-bar', 'hint' => 'مركز التقارير لكل الموديولات', 'permissions' => ['reports'], 'paths' => ['reports']],
        'website' => [
            'label' => 'الموقع التعريفي', 'icon' => 'tabler-world', 'hint' => 'صفحة هبوط، خدمات، مقالات',
            'permissions' => ['landing', 'site'], 'paths' => ['landing', 'site', 'services', 'locations', 'resources', 'contact'],
        ],
        'ai' => [
            'label' => 'الذكاء الاصطناعي', 'icon' => 'tabler-sparkles', 'hint' => 'المراقبة الذكية والذكاء المالي',
            'permissions' => ['ai_brain'], 'paths' => ['ai-erp-brain', 'finance/ai-cfo'],
        ],
    ],

    /** Always on: a tenant without the HR module still has to add its users. */
    'core_permissions' => ['hr.employees', 'hr.departments', 'hr.designations'],
    'core_paths' => ['hr/employees', 'hr/departments', 'hr/designations', 'autonomous-system/report-frontend-error', 'autonomous-system/sync-client-logs'],

    /** Defaults in config/module_settings.php that name the original company: a tenant starts with its own name, or empty. */
    'company_fields' => [
        'name' => ['boq.company_name', 'inspection_card.company_name'],
        'blank' => ['boq.company_tagline', 'boq.footer_address', 'boq.footer_email', 'boq.footer_phone', 'boq.footer_website', 'inspection_card.company_numbers', 'inspection_card.engineer_name'],
        'strip' => [' مع المهندس محمد رفعت'],
    ],

    /** Never for a tenant: these act on the whole server (shared log file, config cache, deploys, table sync). */
    'server_paths' => ['autonomous-system', 'api/internal', 'api/deployment'],
];
