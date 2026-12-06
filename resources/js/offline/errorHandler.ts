/**
 * Phase 1 & 8 — Global error handling: capture all failures, log, then show error page when critical.
 */
import { logError } from './logger'
import { useNetworkStore } from './networkStore'
import { ERROR_TYPES } from './errorTypes'
import { reportCriticalError } from './errorDisplay'

export const OFFLINE_QUEUED = Symbol('OFFLINE_QUEUED')

export function isOfflineQueuedError(err: unknown): boolean {
  return err === OFFLINE_QUEUED || (err && typeof err === 'object' && (err as any).__offline_queued === true)
}

/** أخطاء من إضافات Chrome (ليست من التطبيق) — لا نسجّلها ولا نفتح معالج الاسترداد */
function isBrowserExtensionNoise(msg: string): boolean {
  const m = msg.toLowerCase()
  return (
    m.includes('receiving end does not exist')
    || m.includes('could not establish connection')
    || m.includes('extension context invalidated')
    || m.includes('message channel closed')
    || m.includes('the message port closed')
  )
}

/**
 * تحذيرات متصفح حميدة (ليست أعطالاً) — يجب ألا تنقل المستخدم لصفحة الخطأ أبداً.
 * "ResizeObserver loop ..." تحذير رسمي حميد من المتصفح يظهر مع القوائم/الجداول الكبيرة (Vuetify).
 */
function isBenignBrowserWarning(msg: string): boolean {
  const m = msg.toLowerCase()
  return (
    m.includes('resizeobserver loop')
    || m.includes('resizeobserver')
    || m === 'script error.'
    || m === 'script error'
  )
}

export async function handleApiError(context: {
  error: unknown
  url?: string
  method?: string
  userActionContext?: string
}): Promise<void> {
  const store = useNetworkStore()
  const message = context.error instanceof Error ? context.error.message : String(context.error)
  const stack = context.error instanceof Error ? context.error.stack : undefined

  await logError({
    type: 'api_error',
    message,
    stack,
    userActionContext: context.userActionContext,
    requestDetails: context.url ? { url: context.url, method: context.method } : undefined,
    networkState: store.status,
    payload: context.error,
  })
}

function isCriticalNetworkError(msg: string): boolean {
  const lower = msg.toLowerCase()
  return (
    lower.includes('failed to fetch')
    || lower.includes('network error')
    || lower.includes('network request failed')
    || lower.includes('load failed')
    || lower.includes('err_network')
    || lower.includes('connection refused')
    || lower === 'offline'
    || lower.includes('internet disconnected')
    || lower.includes('err_internet_disconnected')
    || lower.includes('err_name_not_resolved')
    || lower.includes('err_network_changed')
  )
}

export function installGlobalHandlers(): void {
  if (typeof window === 'undefined')
    return

  window.addEventListener('unhandledrejection', (e) => {
    if (isOfflineQueuedError(e.reason)) {
      e.preventDefault()
      e.stopPropagation()
      return
    }
    const msg = e.reason?.message ?? String(e.reason)
    if (!msg || msg.includes('play') || msg.includes('AbortError'))
      return
    if (isBrowserExtensionNoise(msg)) {
      e.preventDefault()
      return
    }

    handleApiError({
      error: e.reason,
      userActionContext: 'unhandledrejection',
    }).catch(() => {})

    if (isCriticalNetworkError(msg)) {
      e.preventDefault()
      reportCriticalError({
        type: ERROR_TYPES.NETWORK_CONNECTION_LOST,
        message: msg,
        operation: 'unhandledrejection',
        error: e.reason,
        skipRecovery: false,
      }).catch(() => {})
    }
  })

  window.onerror = (message, source, line, col, error) => {
    const msg = String(message)
    if (isBenignBrowserWarning(msg) || isBrowserExtensionNoise(msg))
      return true

    const err = error || new Error(msg)
    handleApiError({
      error: err,
      userActionContext: `window.onerror ${source}:${line}:${col}`,
    }).catch(() => {})

    reportCriticalError({
      type: ERROR_TYPES.UNEXPECTED_SYSTEM_ERROR,
      message: msg,
      operation: `${source}:${line}:${col}`,
      error: err,
      skipRecovery: true,
    }).catch(() => {})
  }
}
