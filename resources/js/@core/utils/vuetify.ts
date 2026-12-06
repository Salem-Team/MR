import type { LiteralUnion } from 'type-fest'

/**
 * Resolve theme name to Vuetify theme ('light' | 'dark').
 * - 'light' / 'dark' → same
 * - 'system' → use prefers-color-scheme (dark → 'dark', else 'light')
 */
export function resolveVuetifyTheme(defaultTheme: LiteralUnion<'light' | 'dark' | 'system', string>): 'light' | 'dark' {
  if (defaultTheme === 'light')
    return 'light'
  if (defaultTheme === 'dark')
    return 'dark'
  if (defaultTheme === 'system' && typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches)
    return 'dark'
  return 'light'
}
