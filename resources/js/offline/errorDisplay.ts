/**
 * Phase 1, 7: Central error display — attempt recovery then show error page.
 * Ensures no silent failures; every critical error is logged and communicated.
 */
import { useNetworkStore } from './networkStore'
import { ERROR_TYPES } from './errorTypes'
import type { ErrorType } from './errorTypes'
import { logError } from './logger'
import { processQueue } from './sync'
import { isRetryableError } from './recovery'

export interface ReportErrorOptions {
  type: ErrorType
  message?: string
  operation?: string
  error?: unknown
  url?: string
  method?: string
  skipRecovery?: boolean
}

/**
 * Attempt recovery: process queue if online, then decide if we show error page.
 */
export async function attemptRecovery(): Promise<boolean> {
  const store = useNetworkStore()
  if (store.canSync()) {
    try {
      await processQueue()
      return true
    }
    catch (_) {
      return false
    }
  }
  return false
}

/**
 * Report a critical error: log it, optionally attempt recovery, then show error page.
 */
export async function reportCriticalError(options: ReportErrorOptions): Promise<void> {
  const { type, message, operation, error, url, method, skipRecovery } = options
  const store = useNetworkStore()

  await logError({
    type: type === ERROR_TYPES.UNEXPECTED_SYSTEM_ERROR ? 'system_error' : type,
    message: message ?? (error instanceof Error ? error.message : String(error)),
    stack: error instanceof Error ? error.stack : undefined,
    userActionContext: operation,
    requestDetails: url ? { url, method } : undefined,
    networkState: store.status,
    payload: error,
  })

  if (!skipRecovery && isRetryableError(error)) {
    const recovered = await attemptRecovery()
    if (recovered)
      return
  }

  if (typeof window === 'undefined')
    return

  const errorStore = (await import('@/stores/errorStore')).useErrorStore()
  const router = (await import('@inertiajs/vue3')).router

  errorStore.setError({
    type,
    message,
    timestamp: Date.now(),
    operation,
    networkStatus: store.status,
  })

  const timestamp = Date.now()
  router.visit('/errors/unified', {
    method: 'get',
    data: {
      type,
      message: message ?? undefined,
      operation: operation ?? undefined,
      networkStatus: store.status,
      timestamp,
    },
    replace: true,
  })
}
