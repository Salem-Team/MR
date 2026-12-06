/**
 * Offline-First bootstrap
 * Call initOfflineFirst() after Pinia is installed (e.g. in main.js setup).
 */
import { PING_INTERVAL_MS, useNetworkStore } from './networkStore'
import { installAxiosInterceptor, installFetchInterceptor, installOnlineListener } from './interceptors'
import { installGlobalHandlers } from './errorHandler'
import { initQueueStore } from './queue'

let intervalId: ReturnType<typeof setInterval> | null = null

export function initOfflineFirst(): void {
  if (typeof window === 'undefined')
    return

  const store = useNetworkStore()
  store.updateFromNavigator()

  window.addEventListener('online', () => {
    store.updateFromNavigator()
    store.resetPingBackoff()
    store.checkStability()
  })
  window.addEventListener('offline', () => {
    store.setStatus('offline')
  })

  intervalId = setInterval(store.checkStability, PING_INTERVAL_MS)

  installFetchInterceptor()
  installAxiosInterceptor()
  installOnlineListener()
  installGlobalHandlers()
  initQueueStore().catch(() => {})
}

export function disposeOfflineFirst(): void {
  if (intervalId) {
    clearInterval(intervalId)
    intervalId = null
  }
}

export { useNetworkStore } from './networkStore'
export { pendingCount, enqueueRequest, shouldQueueRequest } from './queue'
export { processQueue, isSyncingRef } from './sync'
export { logError, getRecentLogs } from './logger'
export { isOfflineQueuedError, handleApiError } from './errorHandler'
export { metaSet, metaGet, META_KEYS } from './idb'
export { ERROR_TYPES, getErrorMeta } from './errorTypes'
export { fetchWithRetry, isRetryableStatus, isRetryableNetworkError } from './retry'
export type { ErrorType, ErrorTypeMeta, ErrorStep, ErrorAction } from './errorTypes'
export { reportCriticalError, attemptRecovery } from './errorDisplay'
export * from './types'
