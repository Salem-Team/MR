/**
 * Laravel web session + XSRF for same-origin fetch (Inertia / cookie-based CSRF).
 * Prefer cookie; optional fallback matches HandleInertiaRequests shared props when present.
 */
export function readXsrfTokenFromCookie(): string {
  if (typeof document === 'undefined')
    return ''
  const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/)
  return m ? decodeURIComponent(m[1]) : ''
}

/** Blade / legacy layouts that expose the token in a meta tag (cookie is preferred for SPAs). */
export function readCsrfMetaContent(): string {
  if (typeof document === 'undefined')
    return ''
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')?.trim() ?? ''
}

export function jsonInertiaFetchHeaders(fallbackXsrfToken = ''): Record<string, string> {
  const h: Record<string, string> = {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  const xsrf = readXsrfTokenFromCookie() || fallbackXsrfToken
  if (xsrf)
    h['X-XSRF-TOKEN'] = xsrf
  return h
}

/** Same-origin JSON API headers without `Content-Type` (use with `FormData` / multipart). */
export function inertiaSameOriginHeaders(fallbackXsrfToken = ''): Record<string, string> {
  const h: Record<string, string> = {
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  const xsrf = readXsrfTokenFromCookie() || fallbackXsrfToken
  if (xsrf)
    h['X-XSRF-TOKEN'] = xsrf
  return h
}
