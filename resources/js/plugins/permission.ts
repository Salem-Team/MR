import type { App, DirectiveBinding } from 'vue'
import { usePermissionStore } from '@/stores/permissionStore'

/**
 * v-permission: show element only if user has the given permission slug.
 * Usage: v-permission="'clients.delete'" or v-permission="['finance.invoices.edit', 'finance.invoices.create']" (any)
 * v-permission:all="['a','b']" requires all listed permissions.
 */
export default function permissionPlugin(app: App) {
  app.directive('permission', {
    mounted(el: HTMLElement, binding: DirectiveBinding<string | string[]>) {
      const store = usePermissionStore()
      const value = binding.value
      const arg = binding.arg
      const has = arg === 'all'
        ? (Array.isArray(value) ? value : [value]).every(s => store.hasPermission(s))
        : store.hasAnyPermission(Array.isArray(value) ? value : [value])
      if (!has)
        el.style.setProperty('display', 'none')
    },
    updated(el: HTMLElement, binding: DirectiveBinding<string | string[]>) {
      const store = usePermissionStore()
      const value = binding.value
      const arg = binding.arg
      const has = arg === 'all'
        ? (Array.isArray(value) ? value : [value]).every(s => store.hasPermission(s))
        : store.hasAnyPermission(Array.isArray(value) ? value : [value])
      el.style.setProperty('display', has ? '' : 'none')
    },
  })
}
