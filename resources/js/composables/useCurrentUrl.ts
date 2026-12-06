import { computed } from 'vue'

/**
 * Returns the current full URL (path + search) without ever touching Inertia's page.
 * Uses only window.location to avoid "page.url is not a function" and any reactive quirks.
 */
export function useCurrentUrl() {
  const currentUrl = computed(() => {
    if (typeof window === 'undefined')
      return ''
    const path = window.location?.pathname ?? ''
    const search = window.location?.search ?? ''
    return (path || '/') + (search || '')
  })

  const currentPath = computed(() => {
    const url = currentUrl.value
    if (typeof url !== 'string')
      return '/'
    const path = url.split('?')[0]?.trim() || ''
    return path || '/'
  })

  return { currentUrl, currentPath }
}
