import { userHasImplicitPermissionGrant } from '@/utils/permissionShared'

/** User shape from Inertia auth.user */
export interface CanAccessUser {
  role?: string
  is_superadmin?: unknown
  isSuperAdmin?: unknown
  email?: string
  full_ui_access?: unknown
  permissions?: string[]
}

/**
 * فحص صلاحية واحدة — يطابق السايدبار (سوبر أدمن + أدوار الوصول الكامل + قائمة permissions).
 */
export function canAccess(user: CanAccessUser | null | undefined, slug: string): boolean {
  if (userHasImplicitPermissionGrant(user, slug))
    return true
  return Boolean(user?.permissions?.includes(slug))
}

export function canAccessAny(user: CanAccessUser | null | undefined, slugs: string[]): boolean {
  return slugs.some(s => canAccess(user, s))
}

export function canAccessAll(user: CanAccessUser | null | undefined, slugs: string[]): boolean {
  if (!slugs.length)
    return true
  return slugs.every(s => canAccess(user, s))
}
