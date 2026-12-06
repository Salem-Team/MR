/**
 * Phase 6 — Automatic request synchronization
 * When online: process queue sequentially, prevent duplicates, retry failed safely.
 */
import { ref } from 'vue'
import { useNetworkStore } from './networkStore'
import * as queue from './queue'
import * as idb from './idb'
import { logError } from './logger'
import { resolveConflict } from './conflict'
import { readXsrfTokenFromCookie } from '@/utils/xsrfHeaders'

const processedIds = new Set<string>()

function getFullUrl(url: string): string {
  if (url.startsWith('http'))
    return url
  const base = typeof window !== 'undefined' ? window.location.origin : ''
  return `${base}${url.startsWith('/') ? url : `/${url}`}`
}

async function executeOne(record: idb.QueueRecord): Promise<boolean> {
  const url = getFullUrl(record.url)
  const headers: Record<string, string> = {
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    ...record.headers,
  }
  const xsrf = readXsrfTokenFromCookie()
  if (xsrf)
    headers['X-XSRF-TOKEN'] = xsrf

  const options: RequestInit = {
    method: record.method,
    headers,
    credentials: 'same-origin',
  }
  if (record.body && (record.method === 'POST' || record.method === 'PUT' || record.method === 'PATCH')) {
    try {
      const parsed = JSON.parse(record.body) as Record<string, unknown>
      if (parsed && typeof FormData !== 'undefined' && Object.values(parsed).some(v => v instanceof File || v instanceof Blob)) {
        const form = new FormData()
        for (const [k, v] of Object.entries(parsed)) {
          if (v instanceof File || v instanceof Blob)
            form.append(k, v)
          else form.append(k, typeof v === 'string' ? v : JSON.stringify(v))
        }
        options.body = form
        delete (headers as Record<string, string>)['Content-Type']
      }
      else {
        options.body = record.body
        headers['Content-Type'] = 'application/json'
      }
    }
    catch {
      options.body = record.body
      headers['Content-Type'] = 'application/json'
    }
  }

  const response = await fetch(url, options)

  if (response.ok || response.status === 422) {
    await queue.removeFromQueue(record.id)
    return true
  }

  const strategy = resolveConflict({
    entityKey: record.entityKey,
    localPayload: record.body,
    serverResponse: null,
    serverStatus: response.status,
  })

  if (strategy === 'use_local' && response.status >= 400) {
    if (record.retryCount < record.maxRetries) {
      await idb.queueIncrementRetry(record.id)
      return false
    }
  }

  if (response.status >= 400 && record.retryCount < record.maxRetries) {
    await idb.queueIncrementRetry(record.id)
    return false
  }

  await queue.markFailed(record.id)
  await logError({
    type: 'sync_failed',
    message: `Request ${record.id} failed after retries: ${response.status}`,
    requestDetails: { url: record.url, method: record.method },
    payload: { status: response.status },
  })
  return false
}
export const isSyncingRef = ref(false)

export async function processQueue(): Promise<void> {
  const store = useNetworkStore()
  if (!store.canSync() || isSyncingRef.value)
    return

  isSyncingRef.value = true
  processedIds.clear()

  try {
    let next = await queue.getNextPending()
    while (next) {
      if (processedIds.has(next.id)) {
        await queue.removeFromQueue(next.id)
        next = await queue.getNextPending()
        continue
      }
      processedIds.add(next.id)
      await queue.markProcessing(next.id)
      const success = await executeOne(next).catch(async (err) => {
        await queue.markFailed(next!.id)
        await logError({
          type: 'sync_error',
          message: err?.message || String(err),
          stack: err?.stack,
          requestDetails: { url: next!.url, method: next!.method },
        })
        return false
      })
      if (!success && next.retryCount < next.maxRetries)
        await idb.queueUpdateStatus(next.id, 'pending')

      next = await queue.getNextPending()
    }
  }
  finally {
    isSyncingRef.value = false
    await queue.initQueueStore()
    try {
      await idb.metaSet(idb.META_KEYS.lastSync, Date.now())
    }
    catch (_) {}
  }
}
