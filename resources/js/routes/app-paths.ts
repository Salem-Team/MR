/**
 * Single source of truth for app paths (Inertia/Laravel).
 * Use these constants for router.visit(), <Link :href="">, and sidebar nav
 * so frontend and backend stay in sync. Do not hardcode paths elsewhere.
 *
 * For dynamic routes (e.g. /clients/123), build with: `${ROUTES.CLIENTS_INDEX}/${id}`
 */

export const ROUTES = {
  // Auth & home
  LOGIN: '/login',
  LOGOUT: '/logout',
  REGISTER: '/register',
  HOME: '/',
  LANDING: '/',
  LANDING_CONTACTS: '/landing/contacts',
  LANDING_CONTENT: '/landing/content',
  LANDING_TRUST: '/landing/trust',
  LANDING_STATS: '/landing/stats',
  LANDING_ABOUT: '/landing/about',
  LANDING_FOOTER: '/landing/footer',
  SITE_CONTACT_INFOS: '/site/contact-infos',
  SITE_SERVICES: '/site/services',
  SITE_RESOURCE_ARTICLES: '/site/resource-articles',
  SITE_BLOG_SETTINGS: '/site/blog-settings',
  SITE_ARTICLE_LEADS: '/site/article-leads',
  SYSTEM_SETTINGS: '/system/settings',
  /** توافق خلفي: يشيران إلى إدارة الموقع (كانا /contact و /services) */
  CONTACT: '/site/contact-infos',
  SERVICES: '/site/services',
  DASHBOARD: '/dashboard',

  // User profile
  USER_PROFILE: (tab: string) => `/pages/user-profile/${tab}`,

  // Clients
  CLIENTS_INDEX: '/leads',
  CLIENTS_CREATE: '/leads/create',

  // Work
  WORK_PROJECTS_INDEX: '/work/projects',
  WORK_PROJECTS_CREATE: '/work/projects/create',
  WORK_TASKS_INDEX: '/work/tasks',
  WORK_TASKS_KANBAN: '/work/tasks/kanban',
  WORK_TASKS_CREATE: '/work/tasks/create',
  WORK_CONTRACTS_INDEX: '/work/contracts',
  WORK_CONTRACTS_CREATE: '/work/contracts/create',
  WORK_TIMESHEET_INDEX: '/work/timesheet',
  WORK_ROADMAP_INDEX: '/work/roadmap',

  // Branches
  BRANCHES_INDEX: '/branches',

  // HR
  HR_INDEX: '/hr',
  HR_EMPLOYEES_INDEX: '/hr/employees',
  HR_EMPLOYEES_CREATE: '/hr/employees/create',
  HR_DEPARTMENTS_INDEX: '/hr/departments',
  HR_DESIGNATIONS_INDEX: '/hr/designations',
  HR_SHIFTS_INDEX: '/hr/shifts',
  HR_LEAVES_INDEX: '/hr/leaves',
  HR_ATTENDANCE_INDEX: '/hr/attendance',
  HR_SALARIES_INDEX: '/hr/salaries',
  HR_SALARIES_INVENTORY: '/hr/salaries/inventory',
  HR_PERMISSION_REQUESTS_INDEX: '/hr/permission-requests',
  HR_SHORT_LEAVE_REQUESTS_INDEX: '/hr/short-leave-requests',
  HR_SALARY_ADVANCE_REQUESTS_INDEX: '/hr/salary-advance-requests',
  HR_ATTENDANCE_CORRECTION_REQUESTS: '/hr/attendance/correction-requests',

  // Roles & permissions
  ROLES_INDEX: '/roles',
  ROLES_DASHBOARD: '/roles/dashboard',
  ROLES_CREATE: '/roles/create',
  PERMISSIONS_INDEX: '/roles',

  // Calendar, Tickets, QR, Warehouses, Assets, KPIs, Custodies
  CALENDAR_INDEX: '/calendar',
  TICKETS_INDEX: '/tickets',
  QR_INDEX: '/qr',
  INVENTORY_INDEX: '/inventory',
  WAREHOUSES_INDEX: '/inventory/warehouses',
  WAREHOUSES_MOVEMENTS: '/inventory/warehouses/movements',
  WAREHOUSES_TRANSFERS: '/inventory/warehouses/transfers',
  WAREHOUSES_DAMAGE: '/inventory/warehouses/damage',
  ASSETS_INDEX: '/assets',
  ASSETS_CREATE: '/assets/create',
  KPI_INDEX: '/kpis',
  /** دائماً مع page/per_page — يتوافق مع إعادة التوجيه في CustodyController@index ويمنع طلب Inertia مكرر من الجدول */
  CUSTODIES_INDEX: '/custodies?page=1&per_page=15',

  // Finance
  FINANCE_INDEX: '/finance',
  FINANCE_CHART_OF_ACCOUNTS_INDEX: '/finance/chart-of-accounts',
  FINANCE_JOURNAL_ENTRIES_INDEX: '/finance/journal-entries',
  FINANCE_INVOICES_INDEX: '/finance/invoices',
  FINANCE_PAYMENTS_INDEX: '/finance/payments',
  FINANCE_EXPENSES_INDEX: '/finance/expenses',
  FINANCE_BANK_ACCOUNTS_INDEX: '/finance/bank-accounts',
  FINANCE_CREDIT_NOTES_INDEX: '/finance/credit-notes',
  /** موحّد: التقديرات + المقترحات */
  FINANCE_PRICE_QUOTES_INDEX: '/finance/price-quotes',
  FINANCE_ESTIMATES_INDEX: '/finance/estimates',
  FINANCE_PROPOSALS_INDEX: '/finance/proposals',
  FINANCE_GOVERNMENT_INVOICES_INDEX: '/finance/government-invoices',
  FINANCE_PETTY_CASH_INDEX: '/finance/petty-cash',
  FINANCE_FISCAL_PERIODS_INDEX: '/finance/fiscal-periods',
  FINANCE_RECONCILIATIONS_INDEX: '/finance/reconciliations',
  FINANCE_CLIENT_FILES_INDEX: '/finance/client-files',

  // Reports
  REPORTS_INDEX: '/reports',

} as const

/**
 * Map legacy route names (from Vue Router / mock router) to paths.
 * Used by main.js mock router so router.push({ name }) works correctly.
 */
export const ROUTE_NAME_TO_PATH: Record<string, string> = {
  'dashboard': ROUTES.DASHBOARD,
  'dashboards-crm': ROUTES.DASHBOARD,
  'dashboards-analytics': ROUTES.DASHBOARD,
  'dashboards-ecommerce': '/apps/ecommerce/dashboard',
  'dashboards-logistics': '/dashboards/logistics',
  'dashboards-academy': '/dashboards/academy',
  'index': ROUTES.DASHBOARD,
  'landing': ROUTES.LANDING,
  'landing.contact': '/landing/contact',
  'landing.contacts.index': ROUTES.LANDING_CONTACTS,
  'landing.content.index': ROUTES.LANDING_CONTENT,
  'landing.trust.index': ROUTES.LANDING_TRUST,
  'landing.about.index': ROUTES.LANDING_ABOUT,
  'landing.stats.index': ROUTES.LANDING_STATS,
  'landing.footer.index': ROUTES.LANDING_FOOTER,
  'contact.index': ROUTES.CONTACT,
  'services.index': ROUTES.SERVICES,
  'login': ROUTES.LOGIN,
  'clients': ROUTES.CLIENTS_INDEX,
  'clients.index': ROUTES.CLIENTS_INDEX,
  'work.projects.index': ROUTES.WORK_PROJECTS_INDEX,
  'work.tasks.index': ROUTES.WORK_TASKS_INDEX,
  'work.tasks.kanban': ROUTES.WORK_TASKS_KANBAN,
  'work.contracts.index': ROUTES.WORK_CONTRACTS_INDEX,
  'roles.index': ROUTES.ROLES_INDEX,
  'roles.dashboard': ROUTES.ROLES_DASHBOARD,
  'permissions.index': ROUTES.PERMISSIONS_INDEX,
  'hr.employees.index': ROUTES.HR_EMPLOYEES_INDEX,
  'finance.index': ROUTES.FINANCE_INDEX,
  'apps-calendar': ROUTES.CALENDAR_INDEX,
  'apps-roles': ROUTES.ROLES_INDEX,
  'pages-account-settings-tab': '/pages/account-settings',
  'pages-user-profile-tab': '/pages/user-profile/overview',
}

/**
 * Resolve a route target (string path or object with name/path) to a URL.
 * Use in mock router and any component that needs to navigate.
 */
export function resolveRouteToPath(to: string | { path?: string; name?: string } | null | undefined): string {
  if (typeof to === 'string')
    return to.startsWith('/') ? to : `/${to}`

  if (to && typeof to === 'object') {
    if (to.path && typeof to.path === 'string' && to.path.startsWith('/'))
      return to.path
    if (to.name && ROUTE_NAME_TO_PATH[to.name])
      return ROUTE_NAME_TO_PATH[to.name]
    if (to.path)
      return to.path.startsWith('/') ? to.path : `/${to.path}`
    if (to.name)
      return ROUTE_NAME_TO_PATH[to.name] ?? `/${String(to.name)}`
  }
  // Do NOT default to /dashboard — stay on current page to avoid wrong redirects
  if (typeof window !== 'undefined' && window.location?.pathname && window.location.pathname !== '/')
    return window.location.pathname

  return ROUTES.HOME
}
