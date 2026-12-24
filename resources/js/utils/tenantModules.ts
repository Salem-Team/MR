import { usePage } from '@inertiajs/vue3'

/** Shared by HandleInertiaRequests for tenants only; absent on a single-company install (nothing is denied). */
interface TenantModules { paths: Record<string, boolean>; denied: string[] }

function current(): TenantModules | undefined {
  return usePage().props?.tenant_modules as TenantModules | undefined
}

export function tenantDeniesPermission(slug: string): boolean {
  return current()?.denied.includes(slug) ?? false
}

/** Same rule as Tenancy::deniesPath: the longest matching prefix decides. */
export function tenantDeniesPath(url: string): boolean {
  const rules = current()?.paths
  if (!rules)
    return false
  const path = url.replace(/^https?:\/\/[^/]+/, '').split(/[?#]/)[0].replace(/^\/+|\/+$/g, '')
  const match = Object.keys(rules)
    .filter(prefix => path === prefix || path.startsWith(`${prefix}/`))
    .sort((a, b) => b.length - a.length)[0]
  return match !== undefined && !rules[match]
}
