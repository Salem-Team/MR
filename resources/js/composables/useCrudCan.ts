import { type MaybeRefOrGetter, computed, toValue } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermissionStore } from '@/stores/permissionStore'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'

export interface CrudCanSlugs {
  create: string
  edit: string
  delete: string
}

export interface PageCan {
  create?: boolean
  edit?: boolean
  delete?: boolean
}

/**
 * Single source of truth for CRUD button visibility.
 * Order: Super Admin (always true) → backend can (props) → permission store.
 * Use in every CRUD Index page so buttons are permission-driven.
 */
export function useCrudCan(
  slugs: CrudCanSlugs,
  propsCan: MaybeRefOrGetter<PageCan | undefined> = () => undefined,
) {
  const page = usePage()
  const store = usePermissionStore()

  const authUser = computed(() => (page.props.auth as { user?: { role?: string; is_superadmin?: unknown; email?: string; full_ui_access?: unknown } })?.user)
  const isSuperAdmin = computed(() => {
    const u = authUser.value
    if (userHasUnrestrictedUiAccess(u))
      return true
    return store.fullUiAccess || store.isSuperadmin
  })

  const can = computed<PageCan>(() => toValue(propsCan) ?? {})
  const hasBackendCanCreate = computed(() =>
    Object.prototype.hasOwnProperty.call(can.value ?? {}, 'create'),
  )
  const hasBackendCanEdit = computed(() =>
    Object.prototype.hasOwnProperty.call(can.value ?? {}, 'edit'),
  )
  const hasBackendCanDelete = computed(() =>
    Object.prototype.hasOwnProperty.call(can.value ?? {}, 'delete'),
  )

  const canCreate = computed(
    () =>
      isSuperAdmin.value
      || (hasBackendCanCreate.value
        ? Boolean(can.value?.create)
        : store.hasPermission(slugs.create)),
  )
  const canEdit = computed(
    () =>
      isSuperAdmin.value
      || (hasBackendCanEdit.value
        ? Boolean(can.value?.edit)
        : store.hasPermission(slugs.edit)),
  )
  const canDelete = computed(
    () =>
      isSuperAdmin.value
      || (hasBackendCanDelete.value
        ? Boolean(can.value?.delete)
        : store.hasPermission(slugs.delete)),
  )

  return {
    canCreate,
    canEdit,
    canDelete,
    isSuperAdmin,
  }
}
