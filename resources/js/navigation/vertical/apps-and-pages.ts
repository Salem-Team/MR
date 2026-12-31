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
      { title: 'عميل محتمل', to: '/leads?potential=1', icon: { icon: 'tabler-user-plus' }, permission: 'leads.view' },
      { title: 'العملاء', to: '/leads', icon: { icon: 'tabler-users' }, permission: 'clients.view' },
      { title: 'الصفقات', to: '/crm/deals', icon: { icon: 'tabler-heart-handshake' }, permission: 'crm.deals.view' },
      { title: 'العقود', to: '/work/contracts', icon: { icon: 'tabler-file-text' }, permission: 'work.contracts.view' },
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
      { title: 'المهام', isSection: true },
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
    ],
  },

  // ─── 4. المالية والحسابات ───────────────────────────────────────────
  {
    title: 'المالية والحسابات',
    icon: { icon: 'tabler-report-money' },
    children: [
      {
        title: 'نظرة عامة',
        to: '/finance',
        icon: { icon: 'tabler-dashboard' },
        tabs: [
          { title: 'نظرة عامة', to: '/finance', permission: 'finance.dashboard.view' },
          { title: 'الذكاء المالي', to: '/finance/ai-cfo', permissionsAny: ['finance.dashboard.view', 'settings.ai_brain.view', 'finance.reports.view', 'finance.chart_of_accounts.view'] },
        ],
      },
      { title: 'طلبات المالية', to: '/finance/workflow-queue', icon: { icon: 'tabler-truck-delivery' }, permission: 'finance.price_quotes.view' },
      {
        title: 'الفواتير',
        to: '/finance/invoices',
        icon: { icon: 'tabler-file-text' },
        tabs: [
          { title: 'الفواتير', to: '/finance/invoices', permission: 'finance.invoices.view' },
          { title: 'الفواتير الحكومية', to: '/finance/government-invoices', permission: 'finance.government_invoices.view' },
          { title: 'إشعارات الائتمان', to: '/finance/credit-notes', permission: 'finance.credit_notes.view' },
          { title: 'ملفات العملاء', to: '/finance/client-files', permission: 'finance.client_files.view' },
          { title: 'المقايسات وعروض الأسعار', to: '/finance/price-quotes', permissionsAny: ['finance.price_quotes.view', 'finance.estimates.view', 'finance.proposals.view'] },
        ],
      },
      {
        title: 'المستخلصات',
        to: '/finance/client-claims',
        icon: { icon: 'tabler-file-stack' },
        tabs: [
          { title: 'مستخلصات العملاء', to: '/finance/client-claims', permission: 'finance.progress_claims.view' },
          { title: 'مستخلصات المقاولين', to: '/finance/subcontractor-claims', permission: 'finance.progress_claims.view' },
        ],
      },
      {
        title: 'الموردين والالتزامات',
        to: '/finance/suppliers',
        icon: { icon: 'tabler-users-group' },
        tabs: [
          { title: 'حسابات الموردين والمقاولين', to: '/finance/suppliers', permission: 'finance.suppliers.view' },
          { title: 'فواتير الموردين', to: '/finance/supplier-invoices', permission: 'finance.suppliers.view' },
          { title: 'دفعات الموردين', to: '/finance/supplier-payments', permission: 'finance.supplier_payments.view' },
          { title: 'الالتزامات', to: '/finance/liabilities', permission: 'finance.liabilities.view' },
        ],
      },
      {
        title: 'الخزنة والبنوك',
        to: '/finance/payments',
        icon: { icon: 'tabler-cash-banknote' },
        tabs: [
          { title: 'المدفوعات', to: '/finance/payments', permission: 'finance.payments.view' },
          { title: 'سندات القبض والصرف', to: '/finance/vouchers', permission: 'finance.vouchers.view' },
          { title: 'الشيكات', to: '/finance/cheques', permission: 'finance.cheques.view' },
          { title: 'حركة الخزائن والبنوك', to: '/finance/treasury', permission: 'finance.treasury.view' },
          { title: 'الخزائن والحسابات المصرفية', to: '/finance/bank-accounts', permission: 'finance.bank_accounts.view' },
          { title: 'التسويات المصرفية', to: '/finance/reconciliations', permission: 'finance.reconciliations.view' },
        ],
      },
      {
        title: 'التسهيلات والضمانات',
        to: '/finance/facilities',
        icon: { icon: 'tabler-certificate' },
        tabs: [
          { title: 'التسهيلات البنكية', to: '/finance/facilities', permission: 'finance.bank_instruments.view' },
          { title: 'خطابات الضمان', to: '/finance/guarantees', permission: 'finance.bank_instruments.view' },
          { title: 'الاعتمادات المستندية', to: '/finance/letters-of-credit', permission: 'finance.bank_instruments.view' },
        ],
      },
      {
        title: 'المصروفات',
        to: '/finance/expenses',
        icon: { icon: 'tabler-receipt-2' },
        tabs: [
          { title: 'المصروفات', to: '/finance/expenses', permission: 'finance.expenses.view' },
          { title: 'الصندوق الصغير', to: '/finance/petty-cash', permission: 'finance.petty_cash.view' },
        ],
      },
      {
        title: 'العهد',
        to: '/custodies?page=1&per_page=15',
        icon: { icon: 'tabler-shield-dollar' },
        tabs: [
          { title: 'العهد المالية', to: '/custodies?page=1&per_page=15', permission: 'finance.custodies.view' },
          { title: 'عهودي (صرفي)', to: '/custodies/mine?page=1&per_page=15', showIfHasAssignedCustodies: true },
        ],
      },
      {
        title: 'المحاسبة',
        to: '/finance/chart-of-accounts',
        icon: { icon: 'tabler-list-tree' },
        tabs: [
          { title: 'دليل الحسابات', to: '/finance/chart-of-accounts', permission: 'finance.chart_of_accounts.view' },
          { title: 'قيود اليومية', to: '/finance/journal-entries', permission: 'finance.journal_entries.view' },
          { title: 'الفترات المالية', to: '/finance/fiscal-periods', permission: 'finance.fiscal_periods.view' },
          { title: 'مراكز التكلفة', to: '/finance/cost-centers', permission: 'finance.cost_centers.view' },
        ],
      },
      {
        title: 'التقارير المالية',
        to: '/finance/reports',
        icon: { icon: 'tabler-report-analytics' },
        tabs: [
          { title: 'نظرة عامة', to: '/finance/reports', permission: 'finance.reports.view' },
          { title: 'أداء الفروع', to: '/finance/reports/branches', permission: 'finance.reports.view' },
          { title: 'ميزان المراجعة', to: '/finance/reports/trial-balance', permission: 'finance.reports.view' },
          { title: 'دفتر الأستاذ العام', to: '/finance/reports/general-ledger', permission: 'finance.reports.view' },
          { title: 'الميزانية العمومية', to: '/finance/reports/balance-sheet', permission: 'finance.reports.view' },
          { title: 'قائمة الدخل', to: '/finance/reports/income-statement', permission: 'finance.reports.view' },
          { title: 'التدفق النقدي', to: '/finance/reports/cash-flow', permission: 'finance.reports.view' },
          { title: 'كشف حساب العميل', to: '/finance/reports/client-statement', permission: 'finance.reports.view' },
          { title: 'الذمم المدينة', to: '/finance/reports/accounts-receivable', permission: 'finance.reports.view' },
          { title: 'الذمم الدائنة', to: '/finance/reports/accounts-payable', permission: 'finance.reports.view' },
          { title: 'تقرير المصروفات', to: '/finance/reports/expense-report', permission: 'finance.reports.view' },
          { title: 'ربحية المشاريع', to: '/finance/reports/project-profitability', permission: 'finance.reports.view' },
          { title: 'تقرير مراكز التكلفة', to: '/finance/reports/cost-centers', permission: 'finance.reports.view' },
          { title: 'تقرير التحليل العام والخاص', to: '/finance/reports/analyses', permission: 'finance.reports.view' },
          { title: 'تقرير مخصص', to: '/finance/reports/custom', permission: 'finance.reports.view' },
          { title: 'الموازنة مقابل الفعلي', to: '/finance/budgets', permission: 'finance.budgets.view' },
          { title: 'تقرير الإيرادات', to: '/finance/reports/revenue', permission: 'finance.reports.view' },
        ],
      },
      { title: 'إعدادات الحسابات', to: '/finance/settings', icon: { icon: 'tabler-settings' }, permission: 'settings.system.view' },
    ],
  },

  // ─── 5. الموارد البشرية ────────────────────────────────────────────
  {
    title: 'الموارد البشرية',
    icon: { icon: 'tabler-users-group' },
    to: '/hr',
    toPermission: 'hr.dashboard.view',
    children: [
      // التدريب (/hr/training) والعقوبات (/hr/penalties) مخفيين بطلب العميل، الصفحات والبيانات باقية
      { title: 'لوحة الموارد البشرية', to: '/hr', icon: { icon: 'tabler-dashboard' }, permission: 'hr.dashboard.view' },
      { title: 'الموظفين', to: '/hr/employees', icon: { icon: 'tabler-user' }, permission: 'hr.employees.view' },
      {
        title: 'التوظيف',
        to: '/hr/recruitment/applicants',
        icon: { icon: 'tabler-user-plus' },
        tabs: [
          { title: 'المتقدمين للوظائف', to: '/hr/recruitment/applicants', permission: 'hr.recruitment.view' },
          { title: 'الوظائف المطلوبة', to: '/hr/recruitment/openings', permission: 'hr.recruitment.view' },
        ],
      },
      {
        title: 'الحضور',
        to: '/hr/attendance',
        icon: { icon: 'tabler-calendar-check' },
        tabs: [
          { title: 'سجل الحضور', to: '/hr/attendance', permissionsAny: ['hr.attendance.view', 'hr.attendance.checkin', 'hr.attendance.create'] },
          { title: 'الخريطة المباشرة', to: '/hr/attendance/live-map', permission: 'hr.attendance.view_all' },
          { title: 'ساعات العمل على المشاريع', to: '/work/timesheet', permission: 'work.timesheets.view' },
        ],
      },
      {
        title: 'الإجازات والأذونات',
        to: '/hr/leaves',
        icon: { icon: 'tabler-calendar-off' },
        tabs: [
          { title: 'الإجازات', to: '/hr/leaves', permission: 'hr.leaves.view' },
          { title: 'الإجازات القصيرة', to: '/hr/short-leave-requests', permission: 'hr.short_leave.view' },
          { title: 'الأذونات', to: '/hr/permission-requests', permission: 'hr.permission_requests.view' },
        ],
      },
      {
        title: 'الرواتب',
        to: '/hr/salaries',
        icon: { icon: 'tabler-wallet' },
        tabs: [
          { title: 'الرواتب', to: '/hr/salaries', permission: 'hr.salaries.view' },
          { title: 'جرد المرتبات', to: '/hr/salaries/inventory', permission: 'hr.salaries.view' },
          { title: 'الإضافات والخصومات', to: '/hr/salary-adjustments', permission: 'hr.salary_adjustment.view' },
          { title: 'الساعات الإضافية', to: '/hr/overtime', permission: 'hr.overtime.view' },
          { title: 'السلف', to: '/hr/salary-advance-requests', permission: 'hr.salary_advance.view' },
        ],
      },
      { title: 'التأمينات', to: '/hr/insurance', icon: { icon: 'tabler-shield-check' }, permission: 'hr.employees.view' },
      {
        title: 'الأداء والتقدير',
        to: '/hr/appreciations',
        icon: { icon: 'tabler-award' },
        tabs: [
          { title: 'الحوافز والتقدير', to: '/hr/appreciations', permission: 'hr.appreciations.view' },
          { title: 'مؤشرات الأداء', to: '/kpis', permission: 'kpis.view' },
        ],
      },
      { title: 'تقارير الموارد البشرية', to: '/hr/reports', icon: { icon: 'tabler-report-analytics' }, permission: 'hr.reports.view' },
      {
        title: 'إعدادات الموارد البشرية',
        to: '/hr/settings',
        icon: { icon: 'tabler-settings' },
        permissionsAny: ['settings.system.view', 'hr.settings.manage'],
      },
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
      { title: 'الموردون', to: '/inventory/supply?tab=suppliers', icon: { icon: 'tabler-building-store' }, permission: 'warehouses.suppliers.view' },
      { title: 'أوامر التوريد', to: '/inventory/supply?tab=orders', icon: { icon: 'tabler-truck-delivery' }, permission: 'warehouses.supply_orders.view' },
      { title: 'النواقص', to: '/inventory/shortages', icon: { icon: 'tabler-alert-triangle' }, permission: 'workflow.materials.view' },
      { title: 'حركات المخزون', to: '/inventory/warehouses/movements', icon: { icon: 'tabler-arrow-left-right' }, permission: 'warehouses.movements.view' },
      { title: 'المرتجع', to: '/inventory/returns', icon: { icon: 'tabler-arrow-back-up' }, permission: 'workflow.materials.view' },
      { title: 'الجرد السنوي', to: '/inventory/counts', icon: { icon: 'tabler-clipboard-check' }, permission: 'warehouses.count.view' },
      { title: 'الأصول والعهد', to: '/assets', icon: { icon: 'tabler-device-desktop' }, permission: 'assets.main.view' },
      { title: 'التقارير', to: '/inventory/reports', icon: { icon: 'tabler-report-analytics' }, permission: 'warehouses.reports.view' },
      { title: 'مراكز التكلفة', to: '/finance/cost-centers', icon: { icon: 'tabler-target' }, permission: 'finance.cost_centers.view' },
      { title: 'تقرير مراكز التكلفة', to: '/finance/reports/cost-centers', icon: { icon: 'tabler-chart-pie' }, permission: 'finance.reports.view' },
    ],
  },

  // ─── 7. إدارة المشاريع ───────────────────────────────────────────────
  {
    title: 'إدارة المشاريع',
    icon: { icon: 'tabler-building-skyscraper' },
    to: '/projects/overview',
    children: [
      { title: 'نظرة عامة', to: '/projects/overview', icon: { icon: 'tabler-layout-dashboard' }, permission: 'work.projects.view' },
      { title: 'المشاريع', to: '/projects', icon: { icon: 'tabler-folder' }, permission: 'work.projects.view' },
      { title: 'التنفيذ والموارد', to: '/projects/execution', icon: { icon: 'tabler-tools' }, permission: 'work.projects.view' },
      { title: 'التكاليف والمستندات', to: '/projects/costs', icon: { icon: 'tabler-report-money' }, permission: 'work.projects.view' },
      { title: 'التقارير', to: '/projects/reports', icon: { icon: 'tabler-report-analytics' }, permission: 'work.projects.view' },
      { title: 'مراكز التكلفة', to: '/finance/cost-centers', icon: { icon: 'tabler-target' }, permission: 'finance.cost_centers.view' },
      { title: 'تقرير مراكز التكلفة', to: '/finance/reports/cost-centers', icon: { icon: 'tabler-chart-pie' }, permission: 'finance.reports.view' },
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
      { title: 'سلة المحذوفات', to: '/system/trash', icon: { icon: 'tabler-trash' }, permission: 'settings.trash.restore' },
      { title: 'حسابي', isSection: true },
      { title: 'الملف الشخصي', to: '/pages/user-profile/profile', icon: { icon: 'tabler-user-circle' } },
      { title: 'إعدادات الحساب والأمان', to: '/account/settings', icon: { icon: 'tabler-lock' } },
      { title: 'نشاط الأمان', to: '/account/security', icon: { icon: 'tabler-shield-lock' } },
    ],
  },
]
