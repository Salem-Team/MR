/**
 * Phase 10 — Automatic error recovery engine
 * Diagnose, retry safe operations, restore cache, requeue.
 */
import { useNetworkStore } from './networkStore'
import { processQueue } from './sync'
import { logError } from './logger'
import { syncLogsToServer } from './logSync'
import * as queue from './queue'

export async function onConnectionRestored(): Promise<void> {
  const store = useNetworkStore()
  store.updateFromNavigator()
  store.checkStability()
  if (!store.canSync())
    return

  await logError({
    type: 'recovery',
    message: 'Connection restored; starting sync.',
    networkState: 'online',
  })

  await processQueue()
  await syncLogsToServer().catch(() => {})
}

export function isRetryableError(err: unknown): boolean {
  const msg = err && typeof err === 'object' && 'message' in err ? String((err as Error).message) : String(err)
  const retryable = [
    'Failed to fetch',
    'NetworkError',
    'Network request failed',
    'Load failed',
    'ERR_NETWORK',
    'timeout',
    'AbortError',
  ]
  return retryable.some(s => msg.includes(s))
}

export async function requeueIfRetryable(requestId: string, err: unknown): Promise<boolean> {
  if (!isRetryableError(err))
    return false
  const all = await queue.getAllPending()
  const existing = all.find(r => r.id === requestId)
  if (existing)
    return true
  return false
}
