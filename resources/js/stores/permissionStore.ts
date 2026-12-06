import { defineStore } from 'pinia'
import { ref } from 'vue'
import {
  authUserIsSuperAdmin,
  normalizeRole,
  userHasImplicitPermissionGrant,
  userHasUnrestrictedUiAccess,
} from '@/utils/permissionShared'

export { authUserIsSuperAdmin } from '@/utils/permissionShared'
export { roleHasFullUiAccess, userHasUnrestrictedUiAccess } from '@/utils/permissionShared'

/**
 * Store for current user permissions — synced from Inertia auth.user in App.vue.
 * السوبر أدمن وأدوار الوصول الكامل (admin/owner/…): كل الصلاحيات في الواجهة — يطابق السايدبار.
 */
export const usePermissionStore = defineStore('permission', () => {
  const permissions = ref<string[]>([])
  const role = ref<string>('')
  const isSuperadmin = ref<boolean>(false)
  /** سوبر أدمن + admin/owner من السيرفر (يشمل pivot) — يطابق CASL manage all */
  const fullUiAccess = ref<boolean>(false)
  const email = ref<string>('')

  function currentUserPayload() {
    return {
      role: role.value,
      email: email.value,
      full_ui_access: fullUiAccess.value,
      is_superadmin: isSuperadmin.value,
      permissions: permissions.value,
    }
  }

  function hasPermission(slug: string): boolean {
    if (!slug)
      return true
    if (userHasImplicitPermissionGrant(currentUserPayload(), slug))
      return true
    return permissions.value.includes(slug)
  }

  function hasAnyPermission(slugs: string[]): boolean {
    return slugs.some(s => hasPermission(s))
  }

  function hasAllPermissions(slugs: string[]): boolean {
    if (!slugs.length)
      return true
    return slugs.every(s => hasPermission(s))
  }

  function setUser(user: { permissions?: string[]; role?: string; is_superadmin?: unknown; isSuperAdmin?: unknown; email?: string; full_ui_access?: unknown } | null) {
    if (!user) {
      permissions.value = []
      role.value = ''
      isSuperadmin.value = false
      fullUiAccess.value = false
      email.value = ''
      return
    }
    permissions.value = user.permissions ?? []
    role.value = normalizeRole(user.role)
    email.value = (user.email ?? '').toString()
    isSuperadmin.value = authUserIsSuperAdmin(user)
    fullUiAccess.value = userHasUnrestrictedUiAccess(user)
  }

  return {
    permissions,
    role,
    isSuperadmin,
    fullUiAccess,
    email,
    hasPermission,
    hasAnyPermission,
    hasAllPermissions,
    setUser,
  }
})
