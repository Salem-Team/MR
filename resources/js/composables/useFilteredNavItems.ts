import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { ROUTES } from '@/routes/app-paths'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'
import { tenantDeniesPath } from '@/utils/tenantModules'

/**
 * عناوين عناصر «إدارة الموقع» المرتبطة بقسم المقالات/الموارد:
 * — قائمة المحتوى، إعدادات القسم، العملاء المحتملين — تُبنى من `section_label` (Inertia shared).
 */
function withBlogSectionSidebarTitle(
  items: NavItemWithPermission[],
  sectionLabel: string | undefined,
): NavItemWithPermission[] {
  const effective = (sectionLabel && String(sectionLabel).trim()) || 'مقالات الموقع'
  const articlesTo = ROUTES.SITE_RESOURCE_ARTICLES
  const settingsTo = ROUTES.SITE_BLOG_SETTINGS
  const leadsTo = ROUTES.SITE_ARTICLE_LEADS

  return items.map((item) => {
    const next: NavItemWithPermission = { ...item }
    if (typeof next.to === 'string' && next.title && !next.isSection) {
      if (next.to === articlesTo)
        next.title = effective
      else if (next.to === settingsTo)
        next.title = `إعدادات قسم ${effective}`
      else if (next.to === leadsTo)
        next.title = `العملاء المحتملين (${effective})`
    }
    if (next.children?.length)
      next.children = withBlogSectionSidebarTitle(next.children, sectionLabel)
    return next
  })
}

/** يستبدل روابط «لوحة التحكم» الثابتة `/dashboard` بمسار الصفحة الرئيسية للدور (مثل `/hr` للموظف). */
function rewriteDashboardHomeLinks(items: NavItemWithPermission[], homePath: string): NavItemWithPermission[] {
  if (homePath === '/dashboard' || homePath === '')
    return items

  return items.map((item) => {
    const next: NavItemWithPermission = { ...item }
    if (typeof next.to === 'string' && next.to === '/dashboard')
      next.to = homePath

    if (next.href === '/dashboard')
      next.href = homePath

    if (next.children?.length)
      next.children = rewriteDashboardHomeLinks(next.children, homePath)

    return next
  })
}

export interface NavItemWithPermission {
  heading?: string
  title?: string
  icon?: { icon: string }
  href?: string
  to?: string | { path?: string; name?: string }
  permission?: string
  /** Show link if user has any of these slugs (OR). Ignored when empty. */
  permissionsAny?: string[]
  /** يظهر لمن لديه عهدة مسندة إليه حتى من دون صلاحية عرض كل العهد */
  showIfHasAssignedCustodies?: boolean
  /** يظهر أيضاً لمن له مرؤوسون مباشرون حتى من دون الصلاحية */
  showIfHasTeam?: boolean
  /** خرائط زمنية: يظهر فقط إذا show_roadmap_nav من السيرفر (مهام معيّنة على الخريطة) */
  showIfHasRoadmapTasks?: boolean
  /** عنوان مجموعة داخل قائمة منسدلة (بدون رابط) */
  isSection?: boolean
  children?: NavItemWithPermission[]
  /** صفحات مجمّعة تحت عنصر واحد وتظهر كتبويبات أعلى الصفحة */
  tabs?: NavItemWithPermission[]
}

/** التبويب المطابق للرابط الحالي (أطول مسار)؛ `/finance` تطابق حرفياً فقط */
export function matchTab(tabs: NavItemWithPermission[], url: string): NavItemWithPermission | undefined {
  const current = url.split('?')[0]
  const pathOf = (t: NavItemWithPermission) => String(t.to).split('?')[0]
  return tabs
    .filter(t => current === pathOf(t) || (pathOf(t) !== '/finance' && current.startsWith(`${pathOf(t)}/`)))
    .sort((a, b) => pathOf(b).length - pathOf(a).length)[0]
}

/** رابط العنصر المجمّع = التبويب المفتوح (ليظل مُبرَزاً)، وإلا أول تبويب مسموح */
function resolveTabs(items: NavItemWithPermission[], url: string): NavItemWithPermission[] {
  return items.map((item) => {
    if (item.tabs)
      return { ...item, to: (matchTab(item.tabs, url) ?? item.tabs[0]).to }
    return item.children ? { ...item, children: resolveTabs(item.children, url) } : item
  })
}

/** للبحث: كل تبويب يُعامل كرابط مستقل */
export function expandTabs<T extends { tabs?: any[] }>(items: T[]): T[] {
  return items.flatMap(item => item.tabs ? item.tabs.map(t => ({ ...item, ...t, tabs: undefined })) : [item])
}

function hasPermission(userPermissions: string[] | undefined, required: string | undefined): boolean {
  if (!required)
    return true
  if (!userPermissions || userPermissions.length === 0)
    return false
  if (userPermissions.includes('*'))
    return true
  return userPermissions.includes(required)
}

function hasAnyListedPermission(userPermissions: string[] | undefined, slugs: string[] | undefined): boolean {
  if (!slugs || slugs.length === 0)
    return true
  if (!userPermissions || userPermissions.length === 0)
    return false
  if (userPermissions.includes('*'))
    return true
  return slugs.some(s => userPermissions!.includes(s))
}

function itemPassesPermission(
  userPermissions: string[] | undefined,
  item: NavItemWithPermission,
  authUser?: { has_assigned_custodies?: boolean; has_team?: boolean; role?: string; is_superadmin?: unknown; email?: string },
): boolean {
  if (authUser && userHasUnrestrictedUiAccess(authUser))
    return true

  if (item.showIfHasAssignedCustodies)
    return authUser?.has_assigned_custodies === true

  if (item.showIfHasTeam && authUser?.has_team === true)
    return true

  if (
    item.showIfHasRoadmapTasks
    && authUser
    && !userHasUnrestrictedUiAccess(authUser)
    && authUser.show_roadmap_nav !== true
  ) {
    return false
  }

  if (item.permissionsAny && item.permissionsAny.length > 0)
    return hasAnyListedPermission(userPermissions, item.permissionsAny)

  return !item.permission || hasPermission(userPermissions, item.permission)
}

/** سوبر أدمن + full_ui_access من السيرفر + أدوار الوصول الكامل — نفس permissionStore / CASL */
function isFullAccessUser(user: { role?: string; is_superadmin?: unknown; email?: string; full_ui_access?: unknown } | undefined): boolean {
  return userHasUnrestrictedUiAccess(user)
}

/** إزالة عناوين الأقسام التي لم يبقَ تحتها روابط بعد فلترة الصلاحيات */
function pruneNavSections(items: NavItemWithPermission[]): NavItemWithPermission[] {
  const blocks: Array<{ title?: string; links: NavItemWithPermission[] }> = []
  let cur: { title?: string; links: NavItemWithPermission[] } | null = null
  for (const ch of items) {
    if (ch.isSection) {
      if (cur && cur.links.length)
        blocks.push(cur)
      cur = { title: ch.title, links: [] }
      continue
    }
    const hasUrl = !!(ch.to ?? ch.href)
    if (!hasUrl)
      continue
    if (!cur)
      cur = { links: [] }
    cur.links.push(ch)
  }
  if (cur && cur.links.length)
    blocks.push(cur)
  const out: NavItemWithPermission[] = []
  for (const b of blocks) {
    if (b.title)
      out.push({ title: b.title, isSection: true })
    out.push(...b.links)
  }
  return out
}

/** يحذف روابط الموديولات غير المتاحة في اشتراك المستأجر، والمجموعات التي تفرغ بعدها */
function withoutDeniedModules(items: NavItemWithPermission[]): NavItemWithPermission[] {
  const kept = items.flatMap((item) => {
    if (item.tabs) {
      const tabs = withoutDeniedModules(item.tabs)
      return tabs.length ? [{ ...item, tabs }] : []
    }
    if (item.children) {
      const children = pruneNavSections(withoutDeniedModules(item.children))
      return children.length ? [{ ...item, children, ...(item.to ? { to: children.find(c => c.to)?.to } : {}) }] : []
    }
    const url = item.to ?? item.href
    return typeof url === 'string' && tenantDeniesPath(url) ? [] : [item]
  })
  return kept.filter((item, i) => !item.heading || (kept[i + 1] !== undefined && !kept[i + 1].heading))
}

/** فلترة متداخلة: المجموعات الفرعية (مثل المالية > المحاسبة) تُفلتر حسب الصلاحية أيضاً */
function filterNavItems(
  items: NavItemWithPermission[],
  userPermissions: string[] | undefined,
  authUser?: { has_assigned_custodies?: boolean; has_team?: boolean; role?: string; is_superadmin?: unknown; email?: string },
): NavItemWithPermission[] {
  const result: NavItemWithPermission[] = []
  let pendingHeading: NavItemWithPermission | null = null

  for (const item of items) {
    if (item.heading) {
      pendingHeading = item
      continue
    }

    let visible = false
    if (item.tabs) {
      const tabs = item.tabs.filter(t => itemPassesPermission(userPermissions, t, authUser))
      if (tabs.length > 0) {
        if (pendingHeading) {
          result.push(pendingHeading)
          pendingHeading = null
        }
        result.push({ ...item, tabs })
      }
    }
    else if (item.children) {
      const filteredChildren = pruneNavSections(filterNavItems(item.children, userPermissions, authUser))
      if (filteredChildren.length > 0) {
        visible = itemPassesPermission(userPermissions, item, authUser)
        if (visible) {
          if (pendingHeading) {
            result.push(pendingHeading)
            pendingHeading = null
          }
          result.push({ ...item, children: filteredChildren })
        }
      }
    }
    else {
      visible = itemPassesPermission(userPermissions, item, authUser)
      if (visible) {
        if (pendingHeading) {
          result.push(pendingHeading)
          pendingHeading = null
        }
        result.push(item)
      }
    }
  }

  return result
}

/** سايد بار مخصص للعميل: لوحة التحكم، بروفايلي، ملفاته، عقوده، فواتيره، كشف الحساب، التقويم، الشكاوي، التقارير */
function getClientNavItems(clientId: number | null): NavItemWithPermission[] {
  const items: NavItemWithPermission[] = [
    { heading: 'منطقة العميل' },
    { title: 'لوحة التحكم', icon: { icon: 'tabler-smart-home' }, href: ROUTES.DASHBOARD },
    { title: 'المشاريع', icon: { icon: 'tabler-folder' }, href: '/projects' },
    { title: 'العقود', icon: { icon: 'tabler-file-text' }, href: '/work/contracts' },
    { title: 'الفواتير', icon: { icon: 'tabler-file-invoice' }, href: '/finance/invoices' },
    {
      title: 'كشف الحساب',
      icon: { icon: 'tabler-report-money' },
      href: clientId ? `/finance/reports/client-statement?client_id=${clientId}` : '/finance/reports/client-statement',
    },
    { title: 'التقويم', icon: { icon: 'tabler-calendar' }, href: '/calendar' },
    { title: 'الشكاوي', icon: { icon: 'tabler-ticket' }, href: '/tickets' },
    { title: 'التقارير', icon: { icon: 'tabler-file-report' }, href: '/reports' },
  ]
  if (clientId)
    items.splice(2, 0, { title: 'بروفايلي', icon: { icon: 'tabler-user' }, href: `/leads/${clientId}` })

  return items
}

/** سايد بار مخصص للموظف: لوحة التحكم، بياناتي، مهامي، الحضور، الإجازات، التقويم، الشكاوي، التقارير */
function getEmployeeNavItems(): NavItemWithPermission[] {
  return [
    { heading: 'منطقة الموظف' },
    { title: 'لوحة التحكم', icon: { icon: 'tabler-smart-home' }, href: ROUTES.DASHBOARD },
    { title: 'بياناتي', icon: { icon: 'tabler-user' }, href: '/pages/user-profile/overview' },
    { title: 'المشاريع', icon: { icon: 'tabler-folder' }, href: '/projects' },
    { title: 'المهام', icon: { icon: 'tabler-checklist' }, href: '/work/tasks' },
    { title: 'الحضور', icon: { icon: 'tabler-calendar-check' }, href: '/hr/attendance' },
    { title: 'الإجازات', icon: { icon: 'tabler-calendar-off' }, href: '/hr/leaves' },
    { title: 'طلبات الأذن', icon: { icon: 'tabler-clock-play' }, href: '/hr/permission-requests' },
    { title: 'الراتب', icon: { icon: 'tabler-cash' }, href: '/hr/salaries' },
    { title: 'الحوافز والتقدير', icon: { icon: 'tabler-award' }, href: '/hr/appreciations' },
    { title: 'التقويم', icon: { icon: 'tabler-calendar' }, href: '/calendar' },
    { title: 'الشكاوي', icon: { icon: 'tabler-ticket' }, href: '/tickets' },
    { title: 'التقارير', icon: { icon: 'tabler-file-report' }, href: '/reports' },
  ]
}

type PagePropsWithBlog = { blog_section?: { section_label?: string } }

export function useFilteredNavItems(navItems: NavItemWithPermission[]) {
  const page = usePage()
  const blogSectionLabel = computed(
    () => (page.props as PagePropsWithBlog).blog_section?.section_label,
  )
  const authUser = computed(
    () =>
      (page.props as { auth?: { user?: { role?: string; client_id?: number; default_home_path?: string; permissions?: string[]; has_assigned_custodies?: boolean; has_team?: boolean; show_roadmap_nav?: boolean; full_ui_access?: unknown; is_superadmin?: unknown; email?: string } } }).auth
        ?.user,
  )
  const userPermissions = computed(() => authUser.value?.permissions ?? [])

  const isSuperAdminOrAdmin = computed(() => userHasUnrestrictedUiAccess(authUser.value))
  const isClient = computed(() => authUser.value?.role === 'client')
  const clientId = computed(() => authUser.value?.client_id ?? null)

  return computed(() => {
    const label = blogSectionLabel.value
    const allNavItems = page.props.tenant_modules ? withoutDeniedModules(navItems) : navItems

    // Super Admin / Admin: كل الموديولات (بدون إخفاء عنصر)
    if (isFullAccessUser(authUser.value))
      return withBlogSectionSidebarTitle(resolveTabs(allNavItems, page.url), label)

    // Client: Show only client-specific navigation
    if (isClient.value)
      return page.props.tenant_modules ? withoutDeniedModules(getClientNavItems(clientId.value)) : getClientNavItems(clientId.value)

    // For other roles (employee, staff, etc.), filter based on permissions
    let filtered = filterNavItems(allNavItems, userPermissions.value, authUser.value)
    const homePath = authUser.value?.default_home_path ?? ROUTES.DASHBOARD
    filtered = rewriteDashboardHomeLinks(filtered, homePath)

    return withBlogSectionSidebarTitle(resolveTabs(filtered, page.url), label)
  })
}
