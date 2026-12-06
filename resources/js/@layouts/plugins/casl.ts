import { getCurrentInstance } from 'vue'
import { useAbility } from '@casl/vue'
import type { RouteLocationNormalized } from 'vue-router'
import type { NavGroup } from '@layouts/types'
import { usePermissionStore } from '@/stores/permissionStore'
import { roleHasFullUiAccess } from '@/utils/permissionShared'

/**
 * Returns ability result if ACL is configured or else just return true
 * We should allow passing string | undefined to can because for admin ability we omit defining action & subject
 *
 * Useful if you don't know if ACL is configured or not
 * Used in @core files to handle absence of ACL without errors
 *
 * @param {string} action CASL Actions // https://casl.js.org/v4/en/guide/intro#basics
 * @param {string} subject CASL Subject // https://casl.js.org/v4/en/guide/intro#basics
 */
export function can(action: string | undefined, subject: string | undefined) {
  // If no action/subject specified, allow by default
  if (!action && !subject)
    return true

  try {
    const perm = usePermissionStore()
    if (perm.fullUiAccess || perm.isSuperadmin)
      return true
  }
  catch {
    //
  }

  const vm = getCurrentInstance()

  // If no instance, allow by default (for navigation items without permissions)
  if (!vm)
    return true

  const localCan = vm.proxy && '$can' in vm.proxy

  // @ts-expect-error We will get TS error in below line because we aren't using $can in component instance
  return localCan ? vm.proxy?.$can(action, subject) : true
}

/**
 * Check if user can view item based on it's ability
 * Based on item's action and subject & Hide group if all of it's children are hidden
 * @param {object} item navigation object item
 */
export function canViewNavMenuGroup(item: NavGroup) {
  // If no children, don't show group
  if (!item.children || item.children.length === 0)
    return false

  const hasAnyVisibleChild = item.children.some((i) => {
    // Check if child is visible
    const isVisible = can(i.action, i.subject)
    return isVisible
  })

  // If subject and action is defined in item => Return based on children visibility (Hide group if no child is visible)
  // Else check for ability using provided subject and action along with checking if has any visible child
  if (!(item.action && item.subject))
    return hasAnyVisibleChild

  return can(item.action, item.subject) && hasAnyVisibleChild
}

export function canNavigate(to: RouteLocationNormalized) {
  const ability = useAbility()
  // Super Admin: تجاوز كامل لـ CASL على المسارات ذات meta (يتطابق مع Gate::before في Laravel).
  if (ability.can('manage', 'all'))
    return true
  try {
    const perm = usePermissionStore()
    if (perm.fullUiAccess || perm.isSuperadmin)
      return true
    if (roleHasFullUiAccess(perm.role))
      return true
  }
  catch {
    // Pinia غير جاهز نادراً أثناء أول tick
  }
  // Routes without ACL meta are allowed; routes with action/subject require ability
  return to.matched.every((route) => {
    const action = route.meta?.action as string | undefined
    const subject = route.meta?.subject as string | undefined
    if (action === undefined && subject === undefined)
      return true
    // @ts-expect-error We should allow passing string | undefined to can because for admin ability we omit defining action & subject
    return ability.can(action, subject)
  })
}
