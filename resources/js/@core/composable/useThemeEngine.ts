import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import { resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import { usePreferredColorScheme } from '@vueuse/core'

/**
 * Theme Engine composable: theme preference, effective theme (resolved for system), and helpers.
 * Use for components that need to react to light/dark or show theme-dependent content.
 */
export function useThemeEngine() {
  const config = useConfigStore()
  const { theme } = storeToRefs(config)
  const preferredColorScheme = usePreferredColorScheme()

  const effectiveTheme = computed<'light' | 'dark'>(() =>
    resolveEffectiveTheme(theme.value, preferredColorScheme),
  )

  const isDark = computed(() => effectiveTheme.value === 'dark')
  const isLight = computed(() => effectiveTheme.value === 'light')

  function setTheme(preference: 'light' | 'dark') {
    config.theme = preference
  }

  return {
    theme,
    setTheme,
    effectiveTheme,
    isDark,
    isLight,
    preferredColorScheme,
  }
}
