import { deepMerge } from '@antfu/utils'
import type { App } from 'vue'
import { useI18n } from 'vue-i18n'
import { createVuetify } from 'vuetify'
import { VBtn } from 'vuetify/components/VBtn'
import { createVueI18nAdapter } from 'vuetify/locale/adapters/vue-i18n'
import { ar } from 'vuetify/locale'
import { themeConfig } from '@themeConfig'
import { resolveVuetifyTheme } from '@core/utils/vuetify'
import { cookieRef, namespaceConfig } from '@layouts/stores/config'
import defaults from './defaults'
import { useUnifiedTableFooter } from '@/utils/unifiedTableFooter'
import { icons } from './icons'
import { staticPrimaryColor, staticPrimaryDarkenColor, themes } from './theme'

// Brand — أزرار رئيسية بلون Secondary (#1180ee) مع hover #0B2A6F
import { readableOnDark } from '@/utils/brandContrast'
import { getI18n } from '@/plugins/i18n/index'
import { highlightRequiredStars } from '@/utils/requiredStar'

// Styles
import '@core/scss/template/libs/vuetify/index.scss'
import 'vuetify/styles'

function getInitialThemeForVuetify(): 'light' | 'dark' {
  if (typeof window !== 'undefined') {
    const key = themeConfig.app.themeStorageKey || namespaceConfig('theme')
    const stored = window.localStorage.getItem(key)
    if (stored === 'light' || stored === 'dark')
      return stored
    if (stored === 'system')
      return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
    // يطابق Pinia + app.blade.php: بلا تخزين = وضع فاتح
    return 'light'
  }
  const themeCookie = cookieRef('theme', themeConfig.app.theme)
  return resolveVuetifyTheme(themeCookie.value)
}

function initialBrandColor(cssVar: string, fallback: string): string {
  if (typeof document === 'undefined')
    return fallback
  return getComputedStyle(document.documentElement).getPropertyValue(cssVar).trim() || fallback
}

export default function (app: App) {
  highlightRequiredStars()

  const initialTheme = getInitialThemeForVuetify()
  const runtimePrimary = initialBrandColor('--brand-primary', staticPrimaryColor)
  const runtimeSecondary = initialBrandColor('--brand-secondary', staticPrimaryDarkenColor)
  // Only tenants and the admin panel have this one: they pick any colour, so the dark theme needs a readable shade.
  const panel = initialBrandColor('--brand-panel-color', '')
  const darkPrimary = panel ? readableOnDark(runtimePrimary, 3.5) : runtimePrimary
  const darkSecondary = panel ? readableOnDark(runtimeSecondary, 4.5) : runtimeSecondary

  const cookieThemeValues = {
    defaultTheme: initialTheme,
    themes: {
      light: {
        colors: {
          'primary': runtimePrimary,
          'primary-darken-1': runtimeSecondary,
          'secondary': runtimeSecondary,
        },
      },
      dark: {
        colors: {
          'primary': darkPrimary,
          'primary-darken-1': darkSecondary,
          'secondary': darkSecondary,
        },
      },
    },
  }

  const optionTheme = deepMerge({ themes }, cookieThemeValues)

  const vuetify = createVuetify({
    aliases: {
      IconBtn: VBtn,
    },
    defaults,
    icons,
    theme: {
      defaultTheme: optionTheme.defaultTheme ?? 'light',
      themes: optionTheme.themes,
      variations: {
        colors: ['primary', 'secondary', 'success', 'error', 'warning', 'info'],
        lighten: 2,
        darken: 2,
      },
    },
    locale: {
      locale: 'ar',
      fallback: 'en',
      adapter: createVueI18nAdapter({ i18n: getI18n(), useI18n }),
    },
  })

  useUnifiedTableFooter()
  app.use(vuetify)
}
