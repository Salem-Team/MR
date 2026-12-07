import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'
import { readLastProjectChatPath } from '@/utils/lastProjectChatStorage'

export interface MobileBottomNavItem {
  id: string
  label: string
  icon: string
  to: string
}

export type MobileBottomNavMenuItem = MobileBottomNavItem & { action: 'open-menu' }

export type MobileBottomNavEntry = MobileBottomNavItem | MobileBottomNavMenuItem

function isMenuEntry(e: MobileBottomNavEntry): e is MobileBottomNavMenuItem {
  return 'action' in e && e.action === 'open-menu'
}

/** مسار موحّد لمقارنة الروابط (بدون سلاش زائد، مع / في البداية) */
export function normalizeBottomNavPath(raw: string): string {
  let p = (raw || '').trim() || '/'
  if (!p.startsWith('/'))
    p = `/${p}`
  if (p.length > 1 && p.endsWith('/'))
    p = p.slice(0, -1)
  return p
}

/**
 * رابط واحد فقط «فائز» بين عناصر الشريط السفلي المعروضة (أطول prefix أو تطابق كامل).
 * يمنع تفعيل /hr و /hr/attendance معاً مثلاً.
 */
export function pickWinnerBottomNavTo(path: string, items: Array<{ to: string }>): string | null {
  const p = normalizeBottomNavPath((path || '').split('?')[0] || '/')
  let bestRaw: string | null = null
  let bestScore = -1
  for (const { to: raw } of items) {
    const t = normalizeBottomNavPath(raw)
    if (!t)
      continue
    let s = -1
    if (t === '/dashboard' && (p === '/' || p === '/dashboard'))
      s = 500_000 + t.length
    else if (p === t)
      s = t.length * 1000 + 500
    else if (t !== '/' && p.startsWith(`${t}/`))
      s = t.length * 1000
    if (s < 0)
      continue
    const lenT = t.length
    const lenB = bestRaw != null ? normalizeBottomNavPath(bestRaw).length : -1
    if (s > bestScore || (s === bestScore && lenT > lenB)) {
      bestScore = s
      bestRaw = raw
    }
  }
  return bestRaw
}

/** تطابق مسار واحد (للاستخدام المنعزل؛ للقائمة كاملة استخدم pickWinnerBottomNavTo) */
export function isMobileNavActive(path: string, to: string): boolean {
  const w = pickWinnerBottomNavTo(path, [{ to }])
  return w != null && normalizeBottomNavPath(w) === normalizeBottomNavPath(to)
}

interface NavCandidate { id: string; perm: string; to: string; label: string; icon: string }

function staffCandidateVisible(c: NavCandidate, hasPermission: (slug: string) => boolean): boolean {
  if (c.perm === '')
    return true
  if (c.id === 'attendance') {
    return hasPermission('hr.attendance.view')
      || hasPermission('hr.attendance.checkin')
      || hasPermission('hr.attendance.create')
  }
  return hasPermission(c.perm)
}

const STAFF_CANDIDATES: NavCandidate[] = [
  { id: 'home', perm: 'dashboard.view', to: '/dashboard', label: 'الرئيسية', icon: 'tabler-smart-home' },
  { id: 'profile', perm: '', to: '/pages/user-profile/overview', label: 'حسابي', icon: 'tabler-user-circle' },
  { id: 'tasks', perm: 'work.tasks.view', to: '/work/tasks', label: 'المهام', icon: 'tabler-checklist' },
  { id: 'projects', perm: 'work.projects.view', to: '/work/projects', label: 'المشاريع', icon: 'tabler-folder' },
  { id: 'attendance', perm: 'hr.attendance.view', to: '/hr/attendance', label: 'الحضور', icon: 'tabler-calendar-check' },
  { id: 'leaves', perm: 'hr.leaves.view', to: '/hr/leaves', label: 'الإجازات', icon: 'tabler-calendar-off' },
  { id: 'calendar', perm: 'calendar.view', to: '/calendar', label: 'التقويم', icon: 'tabler-calendar' },
  { id: 'tickets', perm: 'tickets.view', to: '/tickets', label: 'الشكاوي', icon: 'tabler-ticket' },
  { id: 'reports', perm: 'reports.view', to: '/reports', label: 'التقارير', icon: 'tabler-file-report' },
  { id: 'notifications', perm: 'notifications.view', to: '/notifications/history', label: 'التنبيهات', icon: 'tabler-bell' },
  { id: 'finance', perm: 'finance.dashboard.view', to: '/finance', label: 'المالية', icon: 'tabler-report-money' },
  { id: 'hr', perm: 'hr.dashboard.view', to: '/hr', label: 'الموارد البشرية', icon: 'tabler-users-group' },
]

interface ClientRow { id: string; perm?: string; to: string; label: string; icon: string }

const CLIENT_ORDER: ClientRow[] = [
  { id: 'home', to: '/dashboard', label: 'الرئيسية', icon: 'tabler-smart-home' },
  { id: 'profile', to: '/pages/user-profile/overview', label: 'حسابي', icon: 'tabler-user-circle' },
  { id: 'projects', perm: 'work.projects.view', to: '/work/projects', label: 'المشاريع', icon: 'tabler-folder' },
  { id: 'tickets', perm: 'tickets.view', to: '/tickets', label: 'الشكاوي', icon: 'tabler-ticket' },
  { id: 'reports', perm: 'reports.view', to: '/reports', label: 'التقارير', icon: 'tabler-file-report' },
  { id: 'calendar', perm: 'calendar.view', to: '/calendar', label: 'التقويم', icon: 'tabler-calendar' },
]

const MAX_ROUTE_SLOTS = 4

/** يضبط زر «الرئيسية» حسب الدور ويمنع تكرار وجهة مع «الموارد البشرية» أو «المهام». */
function staffCandidatesForRole(homeTo: string): NavCandidate[] {
  let list = STAFF_CANDIDATES.map(c => (c.id === 'home' ? { ...c, to: homeTo } : c))
  if (homeTo === '/hr')
    list = list.filter(c => c.id !== 'hr')

  if (homeTo === '/work/tasks')
    list = list.filter(c => c.id !== 'tasks')

  return list
}

function insertLastChatAfterProjects(candidates: NavCandidate[], lastPath: string | null): NavCandidate[] {
  if (!lastPath)
    return [...candidates]
  const i = candidates.findIndex(c => c.id === 'projects')
  if (i === -1)
    return [...candidates]
  const next = [...candidates]
  next.splice(i + 1, 0, {
    id: 'last_chat',
    perm: 'work.projects.view',
    to: lastPath,
    label: 'المحادثة',
    icon: 'tabler-messages',
  })
  return next
}

function insertLastChatClientRows(rows: ClientRow[], lastPath: string | null): ClientRow[] {
  if (!lastPath)
    return [...rows]
  const i = rows.findIndex(r => r.id === 'projects')
  if (i === -1)
    return [...rows]
  const next = [...rows]
  next.splice(i + 1, 0, {
    id: 'last_chat',
    perm: 'work.projects.view',
    to: lastPath,
    label: 'المحادثة',
    icon: 'tabler-messages',
  })
  return next
}

/**
 * عناصر الشريط السفلي للموبايل: أول 4 وجهات حسب الدور والصلاحيات + «المزيد».
 * إن وُجد مسار ملف محفوظ محلياً بعد فتح محادثة الملف، يُدرج «المحادثة» مباشرة بعد «الملفات» (نقرة واحدة للعودة).
 */
export function useMobileBottomNavItems() {
  const page = usePage()
  const { hasPermission } = usePermission()

  const authUser = computed(
    () => (page.props as { auth?: { user?: { role?: string; client_id?: number; default_home_path?: string } } }).auth?.user,
  )

  const entries = computed((): MobileBottomNavEntry[] => {
    // إعادة حساب بعد التنقل — component دائماً؛ url عند توفره (بعض إصدارات Inertia)
    void (page.props as { component?: string }).component
    void (page as { url?: string }).url

    const user = authUser.value
    if (!user)
      return []

    const role = (user.role ?? '').toString().toLowerCase()
    const fullAccessUi = userHasUnrestrictedUiAccess(user)
    const lastChat = readLastProjectChatPath()

    const menuMore: MobileBottomNavMenuItem = {
      id: 'more',
      action: 'open-menu',
      to: '',
      label: 'المزيد',
      icon: 'tabler-layout-sidebar-right-expand',
    }

    if (role === 'client') {
      const rows = insertLastChatClientRows(CLIENT_ORDER, lastChat)
      const picked: MobileBottomNavItem[] = []
      for (const row of rows) {
        if (picked.length >= MAX_ROUTE_SLOTS)
          break
        if (!row.perm || hasPermission(row.perm)) {
          picked.push({
            id: row.id,
            label: row.label,
            icon: row.icon,
            to: row.to,
          })
        }
      }
      return [...picked, menuMore]
    }

    const homeTo = (user.default_home_path ?? '/dashboard').toString() || '/dashboard'
    const expandedStaff = insertLastChatAfterProjects(staffCandidatesForRole(homeTo), lastChat)

    if (fullAccessUi) {
      const picked = expandedStaff.slice(0, MAX_ROUTE_SLOTS).map(c => ({
        id: c.id,
        label: c.label,
        icon: c.icon,
        to: c.to,
      }))
      return [...picked, menuMore]
    }

    const picked: MobileBottomNavItem[] = []
    for (const c of expandedStaff) {
      if (picked.length >= MAX_ROUTE_SLOTS)
        break
      if (staffCandidateVisible(c, hasPermission)) {
        picked.push({
          id: c.id,
          label: c.label,
          icon: c.icon,
          to: c.to,
        })
      }
    }

    if (picked.length === 0) {
      if (hasPermission('dashboard.view'))
        picked.push({ id: 'home', label: 'الرئيسية', icon: 'tabler-smart-home', to: homeTo })
    }

    return [...picked, menuMore]
  })

  return { entries }
}

export { isMenuEntry }
