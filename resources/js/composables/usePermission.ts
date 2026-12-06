import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermissionStore } from '@/stores/permissionStore'
import { canAccess } from '@/utils/canAccess'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'

export interface AuthUser {
  id?: number
  name?: string
  email?: string
  role?: string
  is_superadmin?: boolean
  isSuperAdmin?: boolean
  full_ui_access?: unknown
  permissions?: string[]
  [key: string]: unknown
}

/**
 * Composable for permission-based UI (buttons, links, sections).
 * Uses permission store (synced from Inertia auth.user in App.vue) — same source as backend Gates.
 *
 * @example
 * const { hasPermission, hasAnyPermission, can } = usePermission()
 * if (hasPermission('clients.delete')) { ... }
 * <VBtn v-if="hasPermission('clients.delete')" />
 * <div v-permission="'invoices.edit'">...</div>
 */
export function usePermission() {
  const page = usePage()
  const user = computed(() => (page.props.auth as { user?: AuthUser })?.user)
  const store = usePermissionStore()

  const permissions = computed(() => store.permissions)

  /** يجب أن يطابق useCrudCan و App.vue — يشمل isSuperadmin من الـ store بعد تسجيل الدخول */
  const isSuperAdmin = computed(() => {
    const u = user.value as AuthUser | undefined
    if (userHasUnrestrictedUiAccess(u))
      return true
    return store.fullUiAccess || store.isSuperadmin
  })

  const hasPermission = (slug: string): boolean => store.hasPermission(slug)
  const hasAnyPermission = (slugs: string[]): boolean => store.hasAnyPermission(slugs)
  const hasAllPermissions = (slugs: string[]): boolean => store.hasAllPermissions(slugs)

  return {
    user,
    permissions,
    isSuperAdmin,
    hasPermission,
    hasAnyPermission,
    hasAllPermissions,
    /** Alias for hasPermission (matches backend "can" wording) */
    can: hasPermission,
    /** Pure check on auth.user — same rules as hasPermission when store is synced */
    canAccess: (slug: string) => canAccess(user.value as AuthUser | undefined, slug),
  }
}
