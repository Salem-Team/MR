import { route as ziggyRoute } from 'ziggy-js'

/**
 * Safe wrapper around Ziggy route() to avoid "argument name is invalid" and other
 * runtime errors when route name or params are missing/invalid (e.g. after Ziggy config change).
 * Use in dashboard and other pages that must not crash on route generation.
 */
const ROUTE_FALLBACKS: Record<string, string> = {
  'dashboard': '/dashboard',
  'finance.reports.export': '/finance/reports/export',
  'finance.reports.export.download': '/finance/reports/export-download',
  'finance.reports.export.queue': '/finance/reports/export-queue',
  'finance.payments.index': '/finance/payments',
  'work.projects.index': '/work/projects',
  'work.projects.export': '/work/projects/export',
  'work.contracts.index': '/work/contracts',
  'finance.ai-cfo.index': '/finance/ai-cfo',
  'finance.ai-cfo.export': '/finance/ai-cfo/export',
  'finance.index': '/finance',
  'pages.user-profile.tab': '/pages/user-profile/profile',
  'account.settings': '/account/settings',
  'account.security': '/account/security',
  'roles.index': '/roles',
  'permissions.index': '/permissions',
  'landing.contacts.index': '/landing/contacts',
  'landing.trust.index': '/landing/trust',
  'landing.content.index': '/landing/content',
  'logout': '/logout',
  'hr.leaves.index': '/hr/leaves',
  'hr.leaves.store': '/hr/leaves',
  'hr.leaves.create': '/hr/leaves/create',
}

export function safeRoute(name: string, params?: Record<string, string | number | undefined>): string {
  try {
    if (params && Object.keys(params).length > 0) {
      const cleanParams: Record<string, string> = {}
      for (const [k, v] of Object.entries(params)) {
        if (typeof k === 'string' && /^[a-zA-Z_][a-zA-Z0-9_]*$/.test(k) && v != null && v !== '')
          cleanParams[k] = String(v)
      }
      return ziggyRoute(name, cleanParams)
    }
    return ziggyRoute(name)
  }
  catch {
    const fallback = ROUTE_FALLBACKS[name]
    if (fallback) {
      if (params && Object.keys(params).length > 0) {
        const q = new URLSearchParams()
        for (const [key, val] of Object.entries(params)) {
          if (val != null && val !== '')
            q.set(key, String(val))
        }

        const query = q.toString()
        return query ? `${fallback}?${query}` : fallback
      }
      return fallback
    }
    return name.startsWith('/') ? name : `/${name}`
  }
}

/**
 * مسار DELETE لحذف موظف — دائماً نسبي وثابت (لا يعتمد على Ziggy/APP_URL) حتى لا يفشل الحذف في الإنتاج.
 * يطابق Route::delete('hr/employees/{employee}', ...).
 */
export function hrEmployeeDestroyUrl(id: number | string): string {
  const raw = String(id).trim()
  const n = Number(raw)
  if (Number.isFinite(n) && n > 0)
    return `/hr/employees/${n}`
  return `/hr/employees/${encodeURIComponent(raw)}`
}
