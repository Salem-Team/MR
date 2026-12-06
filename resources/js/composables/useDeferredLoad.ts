/**
 * Phase 8 — Deferred loading for heavy components.
 * Use to delay rendering until after first paint or when in viewport (optional).
 */
import { type Ref, onMounted, ref } from 'vue'

/**
 * Defer loading until after mount + requestIdleCallback (or setTimeout fallback).
 * Use for below-the-fold charts, maps, or heavy widgets.
 */
export function useDeferredLoad(delayMs = 0): Ref<boolean> {
  const ready = ref(false)
  onMounted(() => {
    const run = () => { ready.value = true }
    if (typeof requestIdleCallback !== 'undefined')
      requestIdleCallback(run, { timeout: Math.max(50, delayMs) })
    else
      setTimeout(run, Math.max(50, delayMs))
  })
  return ready
}

/**
 * Defer until after a short delay (e.g. 100ms) to prioritize critical content.
 */
export function useDeferredLoadAfter(delayMs = 100): Ref<boolean> {
  const ready = ref(false)
  onMounted(() => {
    setTimeout(() => { ready.value = true }, delayMs)
  })
  return ready
}
