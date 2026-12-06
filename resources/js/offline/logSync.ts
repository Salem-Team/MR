/**
 * Phase 6 — Sync error logs to server when connectivity returns.
 */
import { getRecentLogs } from './logger'
import { useNetworkStore } from './networkStore'
import { jsonInertiaFetchHeaders } from '@/utils/xsrfHeaders'

const SYNC_URL = '/autonomous-system/sync-client-logs'
const MAX_LOGS_PER_SYNC = 20

export async function syncLogsToServer(): Promise<void> {
  const store = useNetworkStore()
  if (!store.canSync())
    return

  const logs = await getRecentLogs(MAX_LOGS_PER_SYNC)
  if (logs.length === 0)
    return

  const headers = jsonInertiaFetchHeaders()

  const payload = {
    logs: logs.map(l => ({
      type: l.type,
      message: l.message,
      timestamp: l.timestamp,
      userActionContext: l.userActionContext ?? undefined,
      networkState: l.networkState ?? undefined,
    })),
  }

  await fetch(SYNC_URL, {
    method: 'POST',
    headers,
    credentials: 'same-origin',
    body: JSON.stringify(payload),
  })
}
