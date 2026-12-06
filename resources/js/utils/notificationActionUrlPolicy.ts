/**
 * Single source of truth for in-app notification action URLs (matches server NotificationPayloadSanitizer intent).
 * Call with plain text (already stripped); use sanitizeNotificationActionUrl() when input may contain HTML.
 */
export const NOTIFICATION_ACTION_URL_MAX_LENGTH = 2048

export function resolveSafeNotificationActionTarget(plain: string): string | null {
  const s = plain.trim()
  if (!s)
    return null
  const lower = s.toLowerCase()
  if (
    lower.startsWith('javascript:')
    || lower.startsWith('data:')
    || lower.startsWith('vbscript:')
    || lower.startsWith('mailto:')
    || lower.startsWith('tel:')
    || lower.startsWith('file:')
  )
    return null

  if (s.startsWith('//'))
    return null
  if (s.startsWith('/')) {
    return s.length > NOTIFICATION_ACTION_URL_MAX_LENGTH
      ? s.slice(0, NOTIFICATION_ACTION_URL_MAX_LENGTH)
      : s
  }

  if (typeof window === 'undefined' || !window.location?.hostname)
    return null

  try {
    const u = new URL(s)
    if (u.protocol !== 'http:' && u.protocol !== 'https:')
      return null
    if (u.hostname !== window.location.hostname)
      return null
    const path = `${u.pathname}${u.search}${u.hash}`
    return path.length > NOTIFICATION_ACTION_URL_MAX_LENGTH
      ? path.slice(0, NOTIFICATION_ACTION_URL_MAX_LENGTH)
      : path
  }
  catch {
    return null
  }
}
