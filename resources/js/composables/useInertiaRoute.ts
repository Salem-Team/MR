import { type ComputedRef, computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useCurrentUrl } from '@/composables/useCurrentUrl'

/**
 * Composable to provide router-like API for Inertia
 * This replaces Vue Router's useRoute() and useRouter()
 */
export function useInertiaRoute() {
  const page = usePage()
  const { currentUrl, currentPath } = useCurrentUrl()

  const route = computed(() => ({
    path: currentPath.value,
    fullPath: currentUrl.value,
    name: page.component,
    meta: {},
    params: {},
    query: {},
  }))

  return route
}

export function useInertiaRouter() {
  let pageComponent: unknown = undefined
  try {
    const page = usePage()
    pageComponent = page.component
  }
  catch (_) { /* Inertia page context not available yet */ }

  let currentUrl: ComputedRef<string>
  let currentPath: ComputedRef<string>

  try {
    const result = useCurrentUrl()
    currentUrl = result.currentUrl
    currentPath = result.currentPath
  }
  catch (_) {
    const fallbackPath = typeof window !== 'undefined' ? window.location?.pathname ?? '/' : '/'
    currentUrl = computed(() => fallbackPath)
    currentPath = computed(() => fallbackPath)
  }

  return {
    currentRoute: computed(() => ({
      path: currentPath.value,
      fullPath: currentUrl.value,
      name: typeof pageComponent === 'string' ? pageComponent : (pageComponent as { value?: string })?.value ?? undefined,
      meta: {},
      params: {},
      query: {},
    })),
    options: {
      routes: [],
    },
    // Stub methods so any code that injects this router and calls these won't fail
    on: () => () => {},
    beforeEach: () => () => {},
    afterEach: () => () => {},
    push: (_to: unknown) => {},
    replace: (_to: unknown) => {},
    resolve: (_to: unknown) => ({ path: currentPath.value, name: '', meta: {}, params: {}, query: {}, fullPath: currentPath.value, hash: '', matched: [] }),
  }
}
