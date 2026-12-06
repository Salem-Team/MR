/**
 * Phase 7 — Conflict resolution engine
 * Strategies: last-write-wins, server-wins, client-wins, merge, ask-user.
 */
import type { ConflictStrategy } from './types'

type EntityKey = string

const strategyByEntity: Map<EntityKey, ConflictStrategy> = new Map()

const DEFAULT_STRATEGY: ConflictStrategy = 'last-write-wins'

export function setConflictStrategy(entityKey: EntityKey, strategy: ConflictStrategy): void {
  strategyByEntity.set(entityKey, strategy)
}

export function getConflictStrategy(entityKey?: EntityKey): ConflictStrategy {
  if (entityKey && strategyByEntity.has(entityKey))
    return strategyByEntity.get(entityKey)!

  return DEFAULT_STRATEGY
}

export interface ConflictContext {
  entityKey?: string
  localPayload: unknown
  serverResponse?: unknown
  serverStatus?: number
}

/**
 * Resolve conflict: returns 'use_local' | 'use_server' | 'merge' | 'ask_user'
 */
export function resolveConflict(ctx: ConflictContext): 'use_local' | 'use_server' | 'merge' | 'ask_user' {
  const strategy = getConflictStrategy(ctx.entityKey)
  switch (strategy) {
    case 'client-wins':
      return 'use_local'
    case 'server-wins':
      return 'use_server'
    case 'last-write-wins':
      return 'use_server' // server is source of truth after sync; client retries with latest
    case 'merge':
      return 'merge'
    case 'ask-user':
      return 'ask_user'
    default:
      return 'use_server'
  }
}
