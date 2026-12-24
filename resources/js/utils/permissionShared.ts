import { tenantDeniesPermission } from '@/utils/tenantModules'

/** Normalized role slug (lowercase) for permission list checks */
export function normalizeRole(r: string | undefined): string {
  return (r ?? '').toString().trim().toLowerCase()
}

/** Matches backend User::normalizedRoleIndicatesSuperAdmin (incl. spaced variants). */
export function roleStringIsSuperAdmin(r: string | undefined): boolean {
  const raw = normalizeRole(r).replace(/[\s_-]+/g, '')
  return raw === 'superadmin'
}

/** البريد المعروف لحساب السوبر أدمن (احتياطي لو role لم يُرسل) */
export const SUPERADMIN_EMAIL_FALLBACK = 'superadmin@admin.com'

/**
 * نفس منطق الباكند تقريباً — يدعم is_superadmin كـ boolean أو 1 أو "1"، و isSuperAdmin (camelCase).
 */
export function authUserIsSuperAdmin(user: {
  role?: string
  is_superadmin?: unknown
  isSuperAdmin?: unknown
  email?: string
} | null | undefined): boolean {
  if (!user)
    return false
  const flag = user.is_superadmin ?? user.isSuperAdmin
  if (flag === true || flag === 1 || flag === '1')
    return true
  if (typeof flag === 'string' && flag.toLowerCase() === 'true')
    return true
  if (roleStringIsSuperAdmin(user.role))
    return true
  if ((user.email ?? '').toString().toLowerCase().trim() === SUPERADMIN_EMAIL_FALLBACK)
    return true
  return false
}

/**
 * أدوار تُعرض لها القائمة كاملة في useFilteredNavItems — يجب أن تتطابق فحوصات الأزرار/القوالب معها.
 */
export function roleHasFullUiAccess(role: string | undefined): boolean {
  if (!role)
    return false
  const r = normalizeRole(role).replace(/[\s_-]+/g, '')
  return (
    r === 'superadmin'
    || r === 'admin'
    || r === 'owner'
    || r === 'superuser'
    || r === 'root'
    || r === 'manager'
  )
}

/** يطابق الحقل full_ui_access من Laravel (User::hasFullUiAccess) */
export function authUserHasFullUiPayload(user: { full_ui_access?: unknown } | null | undefined): boolean {
  if (!user)
    return false
  const f = user.full_ui_access
  if (f === true || f === 1 || f === '1')
    return true
  if (typeof f === 'string' && f.toLowerCase() === 'true')
    return true
  return false
}

/**
 * مصدر واحد للواجهة: سوبر أدمن، أدوار الوصول الكامل، أو full_ui_access من السيرفر (يشمل admin من pivot).
 */
export function userHasUnrestrictedUiAccess(
  user: {
    role?: string
    is_superadmin?: unknown
    isSuperAdmin?: unknown
    email?: string
    full_ui_access?: unknown
  } | null | undefined,
): boolean {
  if (!user)
    return false
  if (authUserHasFullUiPayload(user))
    return true
  return authUserIsSuperAdmin(user) || roleHasFullUiAccess(user.role)
}

/**
 * صلاحيات لا تُمنح تلقائياً مع «واجهة كاملة» (أدمن/مالك…) — يجب أن تُمنح صراحة من السوبر أدمن في الأدوار.
 * يطابق استثناءات Gate::before في الباكند.
 */
export const EXPLICIT_GRANT_ONLY_SLUGS: ReadonlySet<string> = new Set([
  'clients.copy_portal_credentials',
  'hr.employees.copy_credentials',
])

type Userish = {
  role?: string
  is_superadmin?: unknown
  isSuperAdmin?: unknown
  email?: string
  full_ui_access?: unknown
} | null | undefined

/** سوبر أدمن فقط، أو واجهة كاملة مع استثناء الصلاحيات الحساسة */
export function userHasImplicitPermissionGrant(user: Userish, slug: string): boolean {
  if (!slug)
    return true
  if (tenantDeniesPermission(slug))
    return false
  if (authUserIsSuperAdmin(user))
    return true
  if (!userHasUnrestrictedUiAccess(user))
    return false

  return !EXPLICIT_GRANT_ONLY_SLUGS.has(slug)
}
