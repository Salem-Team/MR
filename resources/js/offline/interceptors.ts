/**
 * Offline-First request interception
 * When offline: queue mutations (POST/PUT/PATCH/DELETE), reject with OFFLINE_QUEUED so UI can show "saved for sync".
 * When online: normal request with optional retry on 5xx/network (Phase 12); on restore we process queue in sync.ts.
 */
import { useNetworkStore } from './networkStore'
import * as queue from './queue'
import { OFFLINE_QUEUED, isOfflineQueuedError } from './errorHandler'
import { processQueue } from './sync'
import { onConnectionRestored } from './recovery'
import { fetchWithRetry } from './retry'
import { readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'

function isSameOrigin(url: string): boolean {
  if (typeof window === 'undefined')
    return false
  if (!url || url.startsWith('/'))
    return true
  try {
    return new URL(url, window.location.origin).origin === window.location.origin
  }
  catch {
    return false
  }
}

/** Install fetch interceptor: queue same-origin mutations when offline */
export function installFetchInterceptor(): void {
  const origFetch = window.fetch
  window.fetch = async function (input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
    const isRequest = input instanceof Request
    const url = typeof input === 'string' ? input : isRequest ? input.url : String(input)
    const method = (init?.method ?? (isRequest ? input.method : 'GET')).toUpperCase()

    if (!isSameOrigin(url))
      return origFetch.call(this, input, init)

    const store = useNetworkStore()
    if (store.isOffline() && queue.shouldQueueRequest(method)) {
      const headers: Record<string, string> = {}
      const rawHeaders = init?.headers ?? (isRequest ? input.headers : undefined)
      if (rawHeaders) {
        const h = rawHeaders instanceof Headers ? Object.fromEntries(rawHeaders) : rawHeaders as Record<string, string>
        Object.assign(headers, h)
      }
      if (!headers['X-XSRF-TOKEN']) {
        const xsrf = readXsrfTokenFromCookie()
        if (xsrf)
          headers['X-XSRF-TOKEN'] = xsrf
      }
      let body: string | null = null
      const rawBody = init?.body ?? (isRequest ? input.body : undefined)
      if (rawBody) {
        if (typeof rawBody === 'string') { body = rawBody }
        else if (rawBody instanceof FormData) {
          const obj: Record<string, unknown> = {}
          rawBody.forEach((v, k) => { obj[k] = v })
          body = JSON.stringify(obj)
        }
        else {
          try {
            body = JSON.stringify(rawBody)
          }
          catch {
            body = null
          }
        }
      }
      const fullUrl = url.startsWith('http') ? url : `${window.location.origin}${url.startsWith('/') ? url : `/${url}`}`
      await queue.enqueueRequest({
        url: fullUrl,
        method,
        headers,
        body,
      })
      return Promise.reject(OFFLINE_QUEUED)
    }

    // Phase 12: retry GET/HEAD on 5xx or network error (same-origin only; use origFetch to avoid recursion)
    if (method === 'GET' || method === 'HEAD') {
      const realFetch = (i: RequestInfo | URL, opts?: RequestInit) => origFetch.call(window, i, opts)
      return fetchWithRetry(input, init, { maxRetries: 2, fetchImpl: realFetch }).then(r => r)
    }
    return origFetch.call(this, input, init)
  }
}

/** Install axios response interceptor: on network error, queue the request if mutation */
export function installAxiosInterceptor(): void {
  if (typeof window === 'undefined' || !window.axios)
    return
  const axios = window.axios
  axios.interceptors.response.use(
    (r: any) => r,
    async (err: any) => {
      const config = err?.config
      if (!config || config.__offlineQueued)
        return Promise.reject(err)
      const store = useNetworkStore()
      const method = (config.method || 'get').toUpperCase()
      const isNetworkError = !err.response && (err.message === 'Network Error' || err.code === 'ERR_NETWORK')
      if (store.isOffline() && queue.shouldQueueRequest(method)) {
        const url = config.url?.startsWith('http') ? config.url : (config.baseURL || '') + config.url
        const fullUrl = url.startsWith('http') ? url : `${window.location.origin}${url}`
        await queue.enqueueRequest({
          url: fullUrl,
          method,
          headers: config.headers as Record<string, string>,
          body: config.data ? (typeof config.data === 'string' ? config.data : JSON.stringify(config.data)) : null,
        })
        return Promise.reject(OFFLINE_QUEUED)
      }
      if (isNetworkError && queue.shouldQueueRequest(method) && config.url) {
        const url = config.url?.startsWith('http') ? config.url : (config.baseURL || '') + config.url
        const fullUrl = url.startsWith('http') ? url : `${window.location.origin}${url}`
        await queue.enqueueRequest({
          url: fullUrl,
          method,
          headers: config.headers as Record<string, string>,
          body: config.data ? (typeof config.data === 'string' ? config.data : JSON.stringify(config.data)) : null,
        })
        return Promise.reject(OFFLINE_QUEUED)
      }
      return Promise.reject(err)
    },
  )
}

/** Listen for online and trigger sync */
export function installOnlineListener(): void {
  if (typeof window === 'undefined')
    return
  window.addEventListener('online', () => {
    onConnectionRestored().catch(() => {})
  })
}

export { isOfflineQueuedError }
