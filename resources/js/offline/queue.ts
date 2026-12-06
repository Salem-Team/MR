/**
 * Phase 5 — Offline request queue system
 * Queues mutations when offline; persists to IndexedDB; exposes reactive count for UI.
 */
import { ref } from 'vue'
import * as idb from './idb'

const MAX_RETRIES = 3
const DEBOUNCE_MS = 150

function generateId(): string {
  return `req_${Date.now()}_${Math.random().toString(36).slice(2, 11)}`
}

export const pendingCount = ref(0)

let refreshTimeout: ReturnType<typeof setTimeout> | null = null

async function refreshPendingCountImmediate() {
  const all = await idb.queueGetAll()
  pendingCount.value = all.filter(r => r.status === 'pending').length
}

/** Phase 12: debounce to avoid repeated IDB reads when many enqueues in burst */
function refreshPendingCount() {
  if (refreshTimeout)
    clearTimeout(refreshTimeout)
  refreshTimeout = setTimeout(() => {
    refreshTimeout = null
    refreshPendingCountImmediate().catch(() => {})
  }, DEBOUNCE_MS)
}

export async function enqueueRequest(params: {
  url: string
  method: string
  headers?: Record<string, string>
  body?: string | null
  idempotencyKey?: string
  entityKey?: string
  label?: string
}): Promise<string> {
  const id = generateId()
  const record: idb.QueueRecord = {
    id,
    url: params.url,
    method: params.method.toUpperCase(),
    headers: params.headers || {},
    body: params.body ?? null,
    timestamp: Date.now(),
    retryCount: 0,
    maxRetries: MAX_RETRIES,
    idempotencyKey: params.idempotencyKey,
    entityKey: params.entityKey,
    label: params.label,
    status: 'pending',
  }
  await idb.queueAdd(record)
  pendingCount.value += 1
  refreshPendingCount()
  return id
}

export async function getNextPending(): Promise<idb.QueueRecord | null> {
  const all = await idb.queueGetAll()
  return all.find(r => r.status === 'pending') || null
}

export async function markProcessing(id: string): Promise<void> {
  await idb.queueUpdateStatus(id, 'processing')
  refreshPendingCount()
}

export async function markFailed(id: string): Promise<void> {
  await idb.queueUpdateStatus(id, 'failed')
  refreshPendingCount()
}

export async function removeFromQueue(id: string): Promise<void> {
  await idb.queueDelete(id)
  if (pendingCount.value > 0)
    pendingCount.value -= 1
  refreshPendingCount()
}

export async function getAllPending(): Promise<idb.QueueRecord[]> {
  const all = await idb.queueGetAll()
  return all.filter(r => r.status === 'pending')
}

export function shouldQueueRequest(method: string): boolean {
  const m = method.toUpperCase()
  return m === 'POST' || m === 'PUT' || m === 'PATCH' || m === 'DELETE'
}

export async function initQueueStore() {
  await refreshPendingCountImmediate()
}
