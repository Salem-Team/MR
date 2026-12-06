import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermissionStore } from '@/stores/permissionStore'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'

/**
 * Central permission check for the frontend.
 * Super Admin + full-UI roles (admin/owner/…) → always true for slug checks (via store).
 */
export function useCan() {
  const store = usePermissionStore()
  const page = usePage()
  const authUser = computed(() => (page.props.auth as { user?: { role?: string; full_ui_access?: unknown; is_superadmin?: unknown; email?: string } })?.user)

  const can = (slug: string): boolean => store.hasPermission(slug)

  const isSuperAdmin = computed(
    () =>
      userHasUnrestrictedUiAccess(authUser.value)
      || store.fullUiAccess
      || store.isSuperadmin,
  )

  return {
    can,
    isSuperAdmin,
  }
}
