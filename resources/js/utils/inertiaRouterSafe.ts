import { router as inertiaRouter } from '@inertiajs/vue3'

/**
 * يمنع TypeError: Cannot read properties of undefined (reading 'on') إذا تعطّل استيراد/تهيئة الـ router.
 */
export function getInertiaRouter(): typeof inertiaRouter | null {
  try {
    const r = inertiaRouter
    if (r && typeof (r as { on?: unknown }).on === 'function')
      return r
  }
  catch {
    /* ignore */
  }
  return null
}

export function safeRouterOn(
  event: string,
  handler: (e: unknown) => unknown,
): (() => void) | undefined {
  const r = getInertiaRouter()
  if (!r)
    return undefined
  try {
    return r.on(event as never, handler as never)
  }
  catch {
    return undefined
  }
}
