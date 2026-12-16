import { ROUTES } from '@/routes/app-paths'

/**
 * Sidebar — SaaS: موديولات + أقسام (isSection) + صلاحيات لكل رابط.
 * الترتيب: لوحة التحكم → العملاء والفروع → إدارة العمل → المالية → الموارد البشرية
 * → المخازن والأصول → أدوات يومية (تقويم/شكاوى) → إدارة الموقع → التقارير الشاملة
 * → الأدوار والصلاحيات → التدقيق والمراقبة → الإعدادات الشخصية.
 * العناوين المعروضة للمستخدم: عربي فقط (بدون اختصارات لاتينية في واجهة السايدبار).
 * الأيقونات: Tabler فقط (tabler-*).
 */
export default [
  // ─── 1. لوحة التحكم ──────────────────────────────────────────────────
  {
    title: 'لوحة التحكم',
    icon: { icon: 'tabler-smart-home' },
    to: ROUTES.DASHBOARD,
    permission: 'dashboard.view',
  },

  // ─── 2. العملاء والفروع ──────────────────────────────────────────────
  {
    title: 'العملاء والفروع',
    to: '/crm/dashboard',
    icon: { icon: 'tabler-users' },
    children: [
      { title: 'نظرة عامة', to: '/crm/dashboard', icon: { icon: 'tabler-layout-dashboard' }, permission: 'crm.deals.view' },
      { title: 'العملاء', to: '/leads', icon: { icon: 'tabler-users' }, permission: 'clients.view' },
      { title: 'الصفقات', to: '/crm/deals', icon: { icon: 'tabler-heart-handshake' }, permission: 'crm.deals.view' },
      { title: 'الفروع', to: '/branches', icon: { icon: 'tabler-building' }, permission: 'branches.view' },
    ],
  },

  // ─── المكتب الفني (موديول مستقل) ─────────────────────────────────────
  {
    title: 'المكتب الفني',
    to: '/technical-office/overview',
    icon: { icon: 'tabler-building-factory-2' },
    children: [
      { title: 'نظرة عامة', to: '/technical-office/overview', icon: { icon: 'tabler-layout-dashboard' }, permission: 'workflow.materials.view' },
      { title: 'طلبات الدراسة', to: '/technical-office', icon: { icon: 'tabler-clipboard-list' }, permission: 'workflow.materials.view' },
      { title: 'النواقص', to: '/technical-office/shortages', icon: { icon: 'tabler-alert-triangle' }, permission: 'workflow.materials.view' },
      { title: 'طلبات أمر التوريد', to: '/technical-office/shortages?tab=orders', icon: { icon: 'tabler-truck-delivery' }, permission: 'workflow.materials.view' },
    ],
  },

  // ─── 3. إدارة العمل ─────────────────────────────────────────────────
  {
    title: 'إدارة العمل',
    icon: { icon: 'tabler-briefcase' },
    children: [
      { title: 'المشاريع والمهام', isSection: true },
      { title: 'المشاريع', to: '/work/projects', icon: { icon: 'tabler-folder' }, permission: 'work.projects.view' },
      { title: 'المهام', to: '/work/tasks', icon: { icon: 'tabler-checklist' }, permission: 'work.tasks.view' },
      { title: 'لوحة المهام المرئية', to: ROUTES.WORK_TASKS_KANBAN, icon: { icon: 'tabler-layout-kanban' }, permission: 'work.tasks.view' },
      { title: 'الخرائط الزمنية', to: '/work/roadmap', icon: { icon: 'tabler-map-pins' }, permission: 'work.roadmap.view', showIfHasRoadmapTasks: true },
      { title: 'المقايسات', isSection: true },
      {
        title: 'المقايسات',
        to: '/finance/price-quotes',
        icon: { icon: 'tabler-ruler-measure' },
        permissionsAny: ['finance.price_quotes.view', 'finance.estimates.view', 'finance.proposals.view'],
      },
      { title: 'التعاقدات', isSection: true },
      { title: 'العقود', to: '/work/contracts', icon: { icon: 'tabler-file-text' }, permission: 'work.contracts.view' },
    ],
  },

  // ─── 4. المالية والحسابات ───────────────────────────────────────────
  {
    title: 'المالية والحسابات',
    icon: { icon: 'tabler-report-money' },
    children: [
      { title: 'نظرة عامة', isSection: true },
      { title: 'لوحة المالية', to: '/finance', icon: { icon: 'tabler-dashboard' }, permission: 'finance.dashboard.view' },
      {
        title: 'الذكاء المالي',
        to: '/finance/ai-cfo',
        icon: { icon: 'tabler-brain' },
        /* يطابق AllowAiCfoAccess: لوحة المالية، التقارير، أو أدوات الذكاء */
        permissionsAny: [
          'finance.dashboard.view',
          'settings.ai_brain.view',
          'finance.reports.view',
          'finance.chart_of_accounts.view',
        ],
      },
      { title: 'المحاسبة العامة', isSection: true },
      { title: 'دليل الحسابات', to: '/finance/chart-of-accounts', icon: { icon: 'tabler-list-tree' }, permission: 'finance.chart_of_accounts.view' },
      { title: 'قيود اليومية', to: '/finance/journal-entries', icon: { icon: 'tabler-notebook' }, permission: 'finance.journal_entries.view' },
      { title: 'الفترات المالية', to: '/finance/fiscal-periods', icon: { icon: 'tabler-calendar-stats' }, permission: 'finance.fiscal_periods.view' },
      { title: 'المستندات التجارية', isSection: true },
      { title: 'الفواتير', to: '/finance/invoices', icon: { icon: 'tabler-file-text' }, permission: 'finance.invoices.view' },
      {
        title: 'المقايسات وعروض الأسعار',
        to: '/finance/price-quotes',
        icon: { icon: 'tabler-ruler-measure' },
        permissionsAny: ['finance.price_quotes.view', 'finance.estimates.view', 'finance.proposals.view'],
      },
      { title: 'طلبات المالية', to: '/finance/workflow-queue', icon: { icon: 'tabler-truck-delivery' }, permission: 'finance.price_quotes.view' },
      { title: 'الفواتير الحكومية', to: '/finance/government-invoices', icon: { icon: 'tabler-building-bank' }, permission: 'finance.government_invoices.view' },
      { title: 'إشعارات الائتمان', to: '/finance/credit-notes', icon: { icon: 'tabler-receipt-refund' }, permission: 'finance.credit_notes.view' },
      { title: 'ملفات العملاء', to: '/finance/client-files', icon: { icon: 'tabler-folder-open' }, permission: 'finance.client_files.view' },
      { title: 'التحصيل والبنوك', isSection: true },
      { title: 'المدفوعات', to: '/finance/payments', icon: { icon: 'tabler-cash' }, permission: 'finance.payments.view' },
      { title: 'الحسابات المصرفية', to: '/finance/bank-accounts', icon: { icon: 'tabler-cash-banknote' }, permission: 'finance.bank_accounts.view' },
      { title: 'التسويات المصرفية', to: '/finance/reconciliations', icon: { icon: 'tabler-checkup-list' }, permission: 'finance.reconciliations.view' },
      { title: 'المصروفات والعهد', isSection: true },
      { title: 'المصروفات', to: '/finance/expenses', icon: { icon: 'tabler-receipt-2' }, permission: 'finance.expenses.view' },
      { title: 'الصندوق الصغير', to: '/finance/petty-cash', icon: { icon: 'tabler-cash' }, permission: 'finance.petty_cash.view' },
      {
        title: 'عهودي (صرفي)',
        to: '/custodies/mine?page=1&per_page=15',
        icon: { icon: 'tabler-user-dollar' },
        showIfHasAssignedCustodies: true,
        prefetch: true,
      },
      { title: 'العهد المالية', to: '/custodies?page=1&per_page=15', icon: { icon: 'tabler-shield-dollar' }, permission: 'finance.custodies.view', prefetch: true },
      { title: 'التقارير المالية', isSection: true },
      { title: 'ميزان المراجعة', to: '/finance/reports/trial-balance', icon: { icon: 'tabler-scale' }, permission: 'finance.reports.view' },
      { title: 'دفتر الأستاذ العام', to: '/finance/reports/general-ledger', icon: { icon: 'tabler-book' }, permission: 'finance.reports.view' },
      { title: 'الميزانية العمومية', to: '/finance/reports/balance-sheet', icon: { icon: 'tabler-report-analytics' }, permission: 'finance.reports.view' },
      { title: 'قائمة الدخل', to: '/finance/reports/income-statement', icon: { icon: 'tabler-chart-pie' }, permission: 'finance.reports.view' },
      { title: 'التدفق النقدي', to: '/finance/reports/cash-flow', icon: { icon: 'tabler-arrows-exchange' }, permission: 'finance.reports.view' },
      { title: 'كشف حساب العميل', to: '/finance/reports/client-statement', icon: { icon: 'tabler-file-analytics' }, permission: 'finance.reports.view' },
      { title: 'الذمم المدينة', to: '/finance/reports/accounts-receivable', icon: { icon: 'tabler-arrow-back-up' }, permission: 'finance.reports.view' },
      { title: 'الذمم الدائنة', to: '/finance/reports/accounts-payable', icon: { icon: 'tabler-arrow-forward-up' }, permission: 'finance.reports.view' },
      { title: 'تقرير المصروفات', to: '/finance/reports/expense-report', icon: { icon: 'tabler-report-money' }, permission: 'finance.reports.view' },
      { title: 'ربحية المشاريع', to: '/finance/reports/project-profitability', icon: { icon: 'tabler-trending-up' }, permission: 'finance.reports.view' },
      { title: 'تقرير مخصص', to: '/finance/reports/custom', icon: { icon: 'tabler-adjustments' }, permission: 'finance.reports.view' },
    ],
  },

  // ─── 5. الموارد البشرية ────────────────────────────────────────────
  {
    title: 'الموارد البشرية',
    icon: { icon: 'tabler-users-group' },
    children: [
      { title: 'الهيكل والموارد', isSection: true },
      { title: 'لوحة الموارد البشرية', to: '/hr', icon: { icon: 'tabler-dashboard' }, permission: 'hr.dashboard.view' },
      { title: 'الموظفين', to: '/hr/employees', icon: { icon: 'tabler-user' }, permission: 'hr.employees.view' },
      { title: 'الأقسام', to: '/hr/departments', icon: { icon: 'tabler-building' }, permission: 'hr.departments.view' },
      { title: 'المسميات الوظيفية', to: '/hr/designations', icon: { icon: 'tabler-briefcase' }, permission: 'hr.designations.view' },
      { title: 'الورديات', to: '/hr/shifts', icon: { icon: 'tabler-clock-hour-4' }, permission: 'hr.shifts.view' },
      { title: 'الوقت والحضور', isSection: true },
      { title: 'الإجازات', to: '/hr/leaves', icon: { icon: 'tabler-calendar-off' }, permission: 'hr.leaves.view' },
      {
        title: 'الحضور',
        to: '/hr/attendance',
        icon: { icon: 'tabler-calendar-check' },
        permissionsAny: ['hr.attendance.view', 'hr.attendance.checkin', 'hr.attendance.create'],
      },
      {
        title: 'خريطة الحضور المباشر',
        to: '/hr/attendance/live-map',
        icon: { icon: 'tabler-map-pins' },
        permission: 'hr.attendance.view_all',
      },
      { title: 'الرواتب والطلبات', isSection: true },
      { title: 'الرواتب', to: '/hr/salaries', icon: { icon: 'tabler-wallet' }, permission: 'hr.salaries.view' },
      { title: 'قوالب سكيما المرتبات', to: '/hr/payroll-schema', icon: { icon: 'tabler-calculator' }, permission: 'hr.salaries.view_all' },
      { title: 'جرد المرتبات', to: '/hr/salaries/inventory', icon: { icon: 'tabler-file-spreadsheet' }, permission: 'hr.salaries.view' },
      { title: 'طلبات الأذونات', to: '/hr/permission-requests', icon: { icon: 'tabler-file-check' }, permission: 'hr.permission_requests.view' },
      { title: 'طلبات الإجازات القصيرة', to: '/hr/short-leave-requests', icon: { icon: 'tabler-clock-pause' }, permission: 'hr.short_leave.view' },
      { title: 'طلبات السلف', to: '/hr/salary-advance-requests', icon: { icon: 'tabler-currency-dollar' }, permission: 'hr.salary_advance.view' },
      { title: 'الحوافز والأداء', isSection: true },
      { title: 'الحوافز والتقدير', to: '/hr/appreciations', icon: { icon: 'tabler-award' }, permission: 'hr.appreciations.view' },
      { title: 'أنواع التقدير', to: '/hr/award-types', icon: { icon: 'tabler-category' }, permission: 'hr.appreciations.edit' },
      { title: 'مؤشرات الأداء', to: '/kpis', icon: { icon: 'tabler-chart-bar' }, permission: 'kpis.view' },
    ],
  },

  // ─── 6. المخزون ─────────────────────────────────────────────────────
  {
    title: 'المخزون',
    to: '/inventory',
    icon: { icon: 'tabler-package' },
    children: [
      { title: 'نظرة عامة على المخزون', to: '/inventory', icon: { icon: 'tabler-layout-dashboard' }, permission: 'warehouses.main.view' },
      { title: 'الأصناف والخامات', to: '/inventory/items', icon: { icon: 'tabler-package' }, permission: 'warehouses.items.view' },
      { title: 'المخازن', to: '/inventory/warehouses', icon: { icon: 'tabler-building-warehouse' }, permission: 'warehouses.main.view' },
      { title: 'حركات المخزون', to: '/inventory/warehouses/movements', icon: { icon: 'tabler-arrow-left-right' }, permission: 'warehouses.movements.view' },
      { title: 'النواقص', to: '/inventory/shortages', icon: { icon: 'tabler-alert-triangle' }, permission: 'workflow.materials.view' },
      { title: 'المرتجع', to: '/inventory/returns', icon: { icon: 'tabler-arrow-back-up' }, permission: 'workflow.materials.view' },
      { title: 'أوامر التوريد', to: '/inventory/supply?tab=orders', icon: { icon: 'tabler-truck-delivery' }, permission: 'warehouses.supply_orders.view' },
      { title: 'الأصول والعهد', to: '/assets', icon: { icon: 'tabler-device-desktop' }, permission: 'assets.main.view' },
      { title: 'الموردون', to: '/inventory/supply?tab=suppliers', icon: { icon: 'tabler-building-store' }, permission: 'warehouses.suppliers.view' },
      { title: 'التقارير', to: '/inventory/reports', icon: { icon: 'tabler-report-analytics' }, permission: 'warehouses.reports.view' },
    ],
  },

  // ─── 8. أدوات يومية ──────────────────────────────────────────────────
  {
    title: 'أدوات يومية',
    icon: { icon: 'tabler-apps' },
    children: [
      { title: 'التقويم', to: '/calendar', icon: { icon: 'tabler-calendar' }, permission: 'calendar.view' },
      { title: 'الشكاوي', to: '/tickets', icon: { icon: 'tabler-ticket' }, permission: 'tickets.view' },
      { title: 'رموز الاستجابة السريعة', to: '/qr', icon: { icon: 'tabler-qrcode' }, permission: 'qr.view' },
    ],
  },

  // ─── 9. إدارة الموقع ─────────────────────────────────────────────────
  {
    title: 'إدارة الموقع',
    icon: { icon: 'tabler-world' },
    children: [
      {
        title: 'مركز محتوى الموقع',
        to: ROUTES.LANDING_CONTENT,
        icon: { icon: 'tabler-layout-dashboard' },
        permissionsAny: [
          'landing.content.view',
          'site.contact_infos.view',
          'site.services.view',
          'site.resource_articles.view',
          'site.blog_settings.edit',
          'site.article_leads.view',
          'landing.contacts.view',
          'landing.trusted.view',
          'landing.stats.view',
          'landing.about.view',
          'landing.footer.view',
        ],
      },
      { title: 'محتوى الواجهة', isSection: true },
      { title: 'معلومات الاتصال (الهيدر والموقع)', to: ROUTES.SITE_CONTACT_INFOS, icon: { icon: 'tabler-phone' }, permission: 'site.contact_infos.view' },
      { title: 'خدمات الموقع', to: ROUTES.SITE_SERVICES, icon: { icon: 'tabler-briefcase' }, permission: 'site.services.view' },
      { title: 'مقالات الموقع', to: ROUTES.SITE_RESOURCE_ARTICLES, icon: { icon: 'tabler-article' }, permission: 'site.resource_articles.view' },
      { title: 'إعدادات قسم المقالات', to: ROUTES.SITE_BLOG_SETTINGS, icon: { icon: 'tabler-settings' }, permission: 'site.blog_settings.edit' },
      { title: 'الزوار والثقة', isSection: true },
      { title: 'العملاء المحتملين (المقالات)', to: ROUTES.SITE_ARTICLE_LEADS, icon: { icon: 'tabler-user-plus' }, permission: 'site.article_leads.view' },
      { title: 'رسائل زوار الموقع', to: ROUTES.LANDING_CONTACTS, icon: { icon: 'tabler-mail' }, permission: 'landing.contacts.view' },
      { title: 'قسم يثق بنا', to: ROUTES.LANDING_TRUST, icon: { icon: 'tabler-building-community' }, permission: 'landing.trusted.view' },
      { title: 'محتوى الصفحة الرئيسية', to: ROUTES.LANDING_ABOUT, icon: { icon: 'tabler-home-edit' }, permission: 'landing.about.view' },
      { title: 'قسم أرقامنا تتحدث', to: ROUTES.LANDING_STATS, icon: { icon: 'tabler-chart-infographic' }, permission: 'landing.stats.view' },
      { title: 'الفوتر والخريطة', to: ROUTES.LANDING_FOOTER, icon: { icon: 'tabler-layout-bottombar' }, permission: 'landing.footer.view' },
    ],
  },

  // ─── 10. التقارير الشاملة ───────────────────────────────────────────
  {
    title: 'التقارير الشاملة',
    icon: { icon: 'tabler-file-report' },
    to: '/reports',
    permission: 'reports.view',
  },

  // ─── 11. الأدوار والصلاحيات ────────────────────────────────────────
  {
    title: 'الأدوار والصلاحيات',
    icon: { icon: 'tabler-shield' },
    to: '/roles',
    permission: 'settings.roles.view',
  },

  // ─── 12. التدقيق والمراقبة ─────────────────────────────────────────
  {
    title: 'التدقيق والمراقبة',
    icon: { icon: 'tabler-eye-check' },
    children: [
      { title: 'السجلات والمراقبة', isSection: true },
      { title: 'سجل أحداث النظام', to: '/system-log', icon: { icon: 'tabler-history' }, permission: 'audit_logs.view' },
      { title: 'مراقبة الأداء', to: '/observability', icon: { icon: 'tabler-chart-dots' }, permission: 'audit_logs.view' },
    ],
  },

  // ─── 13. الإعدادات ─────────────────────────────────────────────────
  {
    title: 'الإعدادات',
    icon: { icon: 'tabler-settings' },
    children: [
      { title: 'النظام', isSection: true },
      { title: 'إعدادات النظام', to: '/system/settings', icon: { icon: 'tabler-settings-cog' }, permission: 'settings.system.view' },
      { title: 'حسابي', isSection: true },
      { title: 'الملف الشخصي', to: '/pages/user-profile/profile', icon: { icon: 'tabler-user-circle' } },
      { title: 'إعدادات الحساب والأمان', to: '/account/settings', icon: { icon: 'tabler-lock' } },
      { title: 'نشاط الأمان', to: '/account/security', icon: { icon: 'tabler-shield-lock' } },
    ],
  },
]
