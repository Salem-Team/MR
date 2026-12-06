/**
 * Phase 12 — Retry with exponential backoff for transient failures.
 * Used for same-origin fetch when response is 5xx or network error.
 */

const DEFAULT_MAX_RETRIES = 2
const INITIAL_DELAY_MS = 1000

function delay(ms: number): Promise<void> {
  return new Promise(resolve => setTimeout(resolve, ms))
}

export function isRetryableStatus(status: number): boolean {
  return status >= 500 && status < 600
}

export function isRetryableNetworkError(err: unknown): boolean {
  const msg = err && typeof err === 'object' && 'message' in err
    ? String((err as Error).message)
    : String(err)
  return /failed to fetch|networkerror|network request failed|load failed|err_network|timeout|aborted/i.test(msg)
}

type FetchFn = (input: RequestInfo | URL, init?: RequestInit) => Promise<Response>

/**
 * Call fetch with retries on 5xx or network error.
 * Only retries GET/HEAD by default; set retryOnMutation to true to retry POST/PUT/PATCH (use with care).
 * Pass fetchImpl to use the real fetch (e.g. when fetch is patched) and avoid recursion.
 */
export async function fetchWithRetry(
  input: RequestInfo | URL,
  init?: RequestInit,
  options?: { maxRetries?: number; retryOnMutation?: boolean; fetchImpl?: FetchFn },
): Promise<Response> {
  const maxRetries = options?.maxRetries ?? DEFAULT_MAX_RETRIES
  const retryOnMutation = options?.retryOnMutation ?? false
  const fetchImpl = options?.fetchImpl ?? fetch
  const method = (init?.method ?? 'GET').toUpperCase()
  const canRetryMethod = method === 'GET' || method === 'HEAD' || (retryOnMutation && ['POST', 'PUT', 'PATCH'].includes(method))

  if (typeof navigator !== 'undefined' && !navigator.onLine && canRetryMethod) {
    const err = new Error('OFFLINE')
    ;(err as Error & { code?: string }).code = 'ERR_OFFLINE'
    throw err
  }

  let lastError: unknown
  for (let attempt = 0; attempt <= maxRetries; attempt++) {
    try {
      const response = await fetchImpl(input, init)
      if (response.ok || !isRetryableStatus(response.status) || !canRetryMethod || attempt === maxRetries)
        return response

      lastError = new Error(`HTTP ${response.status}`)
    }
    catch (err) {
      lastError = err
      if ((err as Error & { code?: string })?.code === 'ERR_OFFLINE')
        throw err
      if (!isRetryableNetworkError(err) || !canRetryMethod || attempt === maxRetries)
        throw err
    }
    const backoff = INITIAL_DELAY_MS * 2 ** attempt
    await delay(backoff)
  }
  throw lastError
}
