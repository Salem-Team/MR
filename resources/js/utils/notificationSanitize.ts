import { resolveSafeNotificationActionTarget } from '@/utils/notificationActionUrlPolicy'

const ALLOWED_TYPES = new Set(['success', 'info', 'warning', 'error', 'activity', 'system', 'security'])
const ALLOWED_PRIORITIES = new Set(['low', 'normal', 'high', 'critical'])

function stripTags(s: string): string {
  return s.replace(/<[^>]*>/g, '')
}

function collapseWs(s: string): string {
  return s.replace(/\s+/g, ' ').trim()
}

function limitChars(s: string, max: number): string {
  return s.length > max ? s.slice(0, max) : s
}

export function sanitizeNotificationPlainText(raw: unknown, max: number): string {
  const s = typeof raw === 'string' ? raw : raw != null && typeof raw !== 'object' ? String(raw) : ''
  return limitChars(collapseWs(stripTags(s)), max)
}

export function sanitizeNotificationActionUrl(raw: unknown): string | null {
  if (raw == null)
    return null
  const s = collapseWs(stripTags(String(raw)))
  if (!s)
    return null
  return resolveSafeNotificationActionTarget(s)
}

export function sanitizeBroadcastNotificationType(raw: unknown): string {
  const t = typeof raw === 'string' ? raw : 'activity'
  return ALLOWED_TYPES.has(t) ? t : 'activity'
}

export function sanitizeBroadcastNotificationPriority(raw: unknown): string {
  const p = typeof raw === 'string' ? raw : 'normal'
  return ALLOWED_PRIORITIES.has(p) ? p : 'normal'
}

export function sanitizeBroadcastIcon(raw: unknown): string | null {
  if (raw == null)
    return null
  const s = String(raw).trim()
  if (!s || s.length > 120)
    return null
  if (!/^[\w\-:.]+$/.test(s))
    return null
  return s
}
