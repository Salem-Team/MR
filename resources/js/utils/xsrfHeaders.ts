/** App-specific name (not Laravel's XSRF-TOKEN): keep in sync with App\Http\Middleware\VerifyCsrfToken::COOKIE_NAME */
export const XSRF_COOKIE_NAME = 'MR-XSRF-TOKEN'

/**
 * Laravel web session + XSRF for same-origin fetch (Inertia / cookie-based CSRF).
 * Prefer cookie; optional fallback matches HandleInertiaRequests shared props when present.
 */
export function readXsrfTokenFromCookie(): string {
  if (typeof document === 'undefined')
    return ''
  const prefix = `${XSRF_COOKIE_NAME}=`
  const pair = document.cookie.split(/;\s*/).find(c => c.startsWith(prefix))
  return pair ? decodeURIComponent(pair.slice(prefix.length)) : ''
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
