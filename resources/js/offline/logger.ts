/**
 * Phase 9 — Structured logging system
 * Every error records type, message, stack, timestamp, context, request details, network state.
 */
import * as idb from './idb'
import type { NetworkStatus } from './types'

function generateLogId(): string {
  return `log_${Date.now()}_${Math.random().toString(36).slice(2, 9)}`
}

export interface LogPayload {
  type: string
  message: string
  stack?: string
  userActionContext?: string
  requestDetails?: { url?: string; method?: string }
  networkState?: NetworkStatus
  payload?: unknown
}

export async function logError(payload: LogPayload): Promise<void> {
  const entry: idb.LogRecord = {
    id: generateLogId(),
    type: payload.type,
    message: payload.message,
    stack: payload.stack,
    timestamp: Date.now(),
    userActionContext: payload.userActionContext,
    requestDetails: payload.requestDetails,
    networkState: payload.networkState,
    payload: payload.payload,
  }
  try {
    await idb.logsAdd(entry)
  }
  catch (e) {
    const msg = e instanceof Error ? e.message : String(e)
    const name = e instanceof Error ? e.name : ''
    /* أثناء إغلاق الصفحة/التاب — الاتصال بـ IDB يُغلق: لا نُزعج الـ console */
    if (name === 'InvalidStateError' || /closing|connection is closing/i.test(msg))
      return
    if (typeof console !== 'undefined' && console.error)
      console.error('[Offline Logger] Failed to persist log:', e)
  }
}

export async function getRecentLogs(limit = 50): Promise<idb.LogRecord[]> {
  return idb.logsGetRecent(limit)
}
