import { type ComputedRef, computed, useAttrs, useId } from 'vue'

/**
 * Returns a stable labelId for the external <label :id="labelId"> element.
 * The form input uses aria-labelledby="labelId" — no <label for> matching needed.
 */
export function useStableFormElementId(_prefix?: string): ComputedRef<string | undefined> {
  const attrs = useAttrs()
  const uid = useId()

  return computed(() => {
    // Only generate a labelId when there is actually a label to show
    const token = attrs.label
    if (token == null || token === '')
      return undefined

    // Use explicit id as base if provided, otherwise use Vue's stable uid
    const base = typeof attrs.id === 'string' && attrs.id.trim() ? `${attrs.id.trim()}-label` : uid
    return base
  })
}
