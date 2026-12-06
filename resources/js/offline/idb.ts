/**
 * Phase 4 — Local data storage layer (IndexedDB + lightweight LocalStorage)
 * Primary: IndexedDB for queue, logs, cache. LocalStorage only for small key-value.
 */
const DB_NAME = 'AppOfflineStore'
const DB_VERSION = 1
const STORES = {
  queue: 'request_queue',
  logs: 'error_logs',
  cache: 'response_cache',
  meta: 'meta',
} as const

let dbPromise: Promise<IDBDatabase> | null = null

function openDb(): Promise<IDBDatabase> {
  if (typeof indexedDB === 'undefined')
    return Promise.reject(new Error('IndexedDB not available'))

  if (dbPromise)
    return dbPromise
  dbPromise = new Promise((resolve, reject) => {
    const req = indexedDB.open(DB_NAME, DB_VERSION)
    req.onerror = () => reject(req.error)
    req.onsuccess = () => resolve(req.result)
    req.onupgradeneeded = (e) => {
      const db = (e.target as IDBOpenDBRequest).result
      if (!db.objectStoreNames.contains(STORES.queue)) {
        const q = db.createObjectStore(STORES.queue, { keyPath: 'id' })
        q.createIndex('by_timestamp', 'timestamp', { unique: false })
        q.createIndex('by_status', 'status', { unique: false })
      }
      if (!db.objectStoreNames.contains(STORES.logs)) {
        const l = db.createObjectStore(STORES.logs, { keyPath: 'id' })
        l.createIndex('by_timestamp', 'timestamp', { unique: false })
      }
      if (!db.objectStoreNames.contains(STORES.cache)) {
        const c = db.createObjectStore(STORES.cache, { keyPath: 'key' })
        c.createIndex('by_timestamp', 'timestamp', { unique: false })
      }
      if (!db.objectStoreNames.contains(STORES.meta))
        db.createObjectStore(STORES.meta, { keyPath: 'key' })
    }
  })
  return dbPromise
}

// --- Queue (with status for processing)
export interface QueueRecord {
  id: string
  url: string
  method: string
  headers: Record<string, string>
  body: string | null
  timestamp: number
  retryCount: number
  maxRetries: number
  idempotencyKey?: string
  entityKey?: string
  label?: string
  status: 'pending' | 'processing' | 'failed'
}

export async function queueGetAll(): Promise<QueueRecord[]> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.queue, 'readonly')
    const store = t.objectStore(STORES.queue)
    const req = store.getAll()
    req.onsuccess = () => resolve((req.result as QueueRecord[]).sort((a, b) => a.timestamp - b.timestamp))
    req.onerror = () => reject(req.error)
  })
}

export async function queueAdd(record: QueueRecord): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.queue, 'readwrite')
    t.objectStore(STORES.queue).put(record)
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
}

export async function queueDelete(id: string): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.queue, 'readwrite')
    t.objectStore(STORES.queue).delete(id)
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
}

export async function queueUpdateStatus(id: string, status: QueueRecord['status']): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.queue, 'readwrite')
    const store = t.objectStore(STORES.queue)
    const get = store.get(id)
    get.onsuccess = () => {
      const r = get.result as QueueRecord
      if (r) {
        r.status = status
        store.put(r)
      }
      t.oncomplete = () => resolve()
    }
    t.onerror = () => reject(t.error)
  })
}

export async function queueIncrementRetry(id: string): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.queue, 'readwrite')
    const store = t.objectStore(STORES.queue)
    const get = store.get(id)
    get.onsuccess = () => {
      const r = get.result as QueueRecord
      if (r) {
        r.retryCount += 1
        r.status = 'pending'
        store.put(r)
      }
      t.oncomplete = () => resolve()
    }
    t.onerror = () => reject(t.error)
  })
}

// --- Logs
export interface LogRecord {
  id: string
  type: string
  message: string
  stack?: string
  timestamp: number
  userActionContext?: string
  requestDetails?: { url?: string; method?: string }
  networkState?: string
  payload?: unknown
}

export async function logsAdd(entry: LogRecord): Promise<void> {
  try {
    const db = await openDb()
    await new Promise<void>((resolve, reject) => {
      try {
        const t = db.transaction(STORES.logs, 'readwrite')
        t.objectStore(STORES.logs).add(entry)
        t.oncomplete = () => resolve()
        t.onerror = () => reject(t.error)
      }
      catch (e) {
        reject(e instanceof Error ? e : new Error(String(e)))
      }
    })
  }
  catch {
    /* إغلاق الصفحة أو إغلاق قاعدة IDB — لا نرفع */
  }
}

export async function logsGetRecent(limit: number): Promise<LogRecord[]> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.logs, 'readonly')
    const store = t.objectStore(STORES.logs)
    const idx = store.index('by_timestamp')
    const req = idx.openCursor(null, 'prev')
    const result: LogRecord[] = []
    req.onsuccess = () => {
      const cursor = req.result
      if (cursor && result.length < limit) {
        result.push(cursor.value)
        cursor.continue()
      }
      else {
        resolve(result)
      }
    }
    req.onerror = () => reject(req.error)
  })
}

// --- Cache (key -> { data, timestamp, ttlMs? })
export interface CacheRecord {
  key: string
  data: unknown
  timestamp: number
  ttlMs?: number
}

export async function cacheSet(key: string, data: unknown, ttlMs?: number): Promise<void> {
  const db = await openDb()
  const record: CacheRecord = { key, data, timestamp: Date.now(), ttlMs }
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.cache, 'readwrite')
    t.objectStore(STORES.cache).put(record)
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
}

export async function cacheGet<T>(key: string): Promise<T | null> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.cache, 'readonly')
    const get = t.objectStore(STORES.cache).get(key)
    get.onsuccess = () => {
      const r = get.result as CacheRecord | undefined
      if (!r) {
        resolve(null)
        return
      }
      if (r.ttlMs && Date.now() - r.timestamp > r.ttlMs) {
        resolve(null)
        return
      }
      resolve(r.data as T)
    }
    get.onerror = () => reject(get.error)
  })
}

export async function cacheRemove(key: string): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.cache, 'readwrite')
    t.objectStore(STORES.cache).delete(key)
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
}

// --- Meta (e.g. session summary for offline display)
const META_KEYS = {
  userSession: 'user_session',
  userProfile: 'user_profile',
  lastSync: 'last_sync',
} as const

export async function metaSet(key: string, value: unknown): Promise<void> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.meta, 'readwrite')
    t.objectStore(STORES.meta).put({ key, value })
    t.oncomplete = () => resolve()
    t.onerror = () => reject(t.error)
  })
}

export async function metaGet<T>(key: string): Promise<T | null> {
  const db = await openDb()
  return new Promise((resolve, reject) => {
    const t = db.transaction(STORES.meta, 'readonly')
    const get = t.objectStore(STORES.meta).get(key)
    get.onsuccess = () => {
      const r = get.result as { key: string; value: T } | undefined
      resolve(r ? r.value : null)
    }
    get.onerror = () => reject(get.error)
  })
}

export { META_KEYS, STORES }
