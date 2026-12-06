/**
 * Offline-First — shared types
 */

export type NetworkStatus = 'online' | 'offline' | 'unstable'

export interface QueuedRequest {
  id: string
  url: string
  method: string
  headers: Record<string, string>
  body: string | null
  timestamp: number
  retryCount: number
  maxRetries: number
  idempotencyKey?: string
  /** Optional: entity key for conflict resolution */
  entityKey?: string
  /** Optional: user-facing description */
  label?: string
}

export type ConflictStrategy = 'last-write-wins' | 'server-wins' | 'client-wins' | 'merge' | 'ask-user'

export interface ErrorLogEntry {
  id: string
  type: string
  message: string
  stack?: string
  timestamp: number
  userActionContext?: string
  requestDetails?: { url?: string; method?: string }
  networkState?: NetworkStatus
  payload?: unknown
}

export interface CacheEntry<T = unknown> {
  key: string
  data: T
  timestamp: number
  ttlMs?: number
}
