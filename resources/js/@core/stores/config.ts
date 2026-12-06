import { storeToRefs } from 'pinia'
import { useTheme } from 'vuetify'
import { cookieRef, namespaceConfig, useLayoutConfigStore } from '@layouts/stores/config'
import { themeConfig } from '@themeConfig'

const THEME_STORAGE_KEY = () => themeConfig.app.themeStorageKey || namespaceConfig('theme')

export type ThemePreference = 'light' | 'dark' | 'system'

function getInitialTheme(cookieVal: unknown): ThemePreference {
  if (typeof window !== 'undefined') {
    const stored = window.localStorage.getItem(THEME_STORAGE_KEY())
    if (stored === 'light' || stored === 'dark' || stored === 'system')
      return stored
    // لا قيمة تحت المفتاح الحالي: الأساس الاحترافي = فاتح (لا نقرأ كوكي قديم قد يصطدم مع Vuetify/html)
    return 'light'
  }
  if (cookieVal === 'light' || cookieVal === 'dark' || cookieVal === 'system')
    return cookieVal
  return themeConfig.app.theme === 'dark' ? 'dark' : 'light'
}

// SECTION Store
export const useConfigStore = defineStore('config', () => {
  // 👉 Theme: ref so updates apply immediately without reload; persist to localStorage + cookie
  const userPreferredColorScheme = usePreferredColorScheme()
  const cookieColorScheme = cookieRef<'light' | 'dark'>('color-scheme', 'light')

  watch(
    userPreferredColorScheme,
    (val) => {
      if (val !== 'no-preference')
        cookieColorScheme.value = val
    },
    { immediate: true },
  )

  const themeCookie = cookieRef('theme', themeConfig.app.theme)
  const theme = ref<ThemePreference>(getInitialTheme(themeCookie.value))

  watch(theme, (val) => {
    if (typeof window !== 'undefined') {
      window.localStorage.setItem(THEME_STORAGE_KEY(), val)
      themeCookie.value = val
    }
  }, { immediate: true })

  // 👉 isVerticalNavSemiDark
  const isVerticalNavSemiDark = cookieRef('isVerticalNavSemiDark', themeConfig.verticalNav.isVerticalNavSemiDark)

  // 👉 isVerticalNavSemiDark
  const skin = cookieRef('skin', themeConfig.app.skin)

  // ℹ️ We need to use `storeToRefs` to forward the state
  const {
    isLessThanOverlayNavBreakpoint,
    appContentWidth,
    navbarType,
    isNavbarBlurEnabled,
    appContentLayoutNav,
    isVerticalNavCollapsed,
    footerType,
    isAppRTL,
  } = storeToRefs(useLayoutConfigStore())

  return {
    theme,
    isVerticalNavSemiDark,
    skin,

    // @layouts exports
    isLessThanOverlayNavBreakpoint,
    appContentWidth,
    navbarType,
    isNavbarBlurEnabled,
    appContentLayoutNav,
    isVerticalNavCollapsed,
    footerType,
    isAppRTL,
  }
})
// !SECTION

/** Resolve stored preference (light | dark | system) → effective light | dark for Vuetify + DOM */
export function resolveEffectiveTheme(
  preference: ThemePreference,
  preferredColorScheme: { value: string },
): 'light' | 'dark' {
  if (preference === 'light')
    return 'light'
  if (preference === 'dark')
    return 'dark'
  // system: must match app.blade.php + getInitialThemeForVuetify() (matchMedia — not VueUse alone).
  // VueUse can report "no-preference" while prefers-color-scheme: dark is true → wrong flip to light.
  if (typeof window !== 'undefined' && window.matchMedia)
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'

  const v = preferredColorScheme.value
  if (v === 'dark')
    return 'dark'
  return 'light'
}

/** Canonical theme surfaces — must match enterprise-design-tokens + app.blade.php inline init */
const THEME_SURFACES = {
  light: {
    bg: '#ffffff',
    text: '#0f172a',
    card: '#f8fafc',
    border: '#e2e8f0',
    /** هيدر + شريط سفلي (موبايل): أبيض صريح — ليس نفس ‎card‎ (#f8fafc) */
    chrome: '#ffffff',
  },
  dark: {
    bg: '#0f172a',
    text: '#f8fafc',
    card: '#1e293b',
    border: '#475569',
    /** يطابق ‎surface‎ في ثيم Vuetify الداكن */
    chrome: '#1e293b',
  },
} as const

/** Parse computed rgb()/rgba() — للتحقق من التباين بعد الطلاء */
function parseRgbLike(s: string): { r: number; g: number; b: number } | null {
  const m = /rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/.exec((s || '').trim())
  if (!m)
    return null
  return { r: Number(m[1]), g: Number(m[2]), b: Number(m[3]) }
}

function relativeLuminance(r: number, g: number, b: number): number {
  const lin = [r, g, b].map((v) => {
    const x = v / 255
    return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]
}

/** WCAG contrast ratio (أقل قبول للنص ~4.5؛ هنا عتبة أمان ضد «شاشة سوداء») */
function contrastRatio(l1: number, l2: number): number {
  const lighter = Math.max(l1, l2)
  const darker = Math.min(l1, l2)
  return (lighter + 0.05) / (darker + 0.05)
}

/**
 * إذا بقي الوضع الداكن بلا تباين كافٍ بعد الطلاء → إرجاع آمن إلى فاتح (self-healing).
 * يُستدعى بعد تطبيق dark فقط.
 */
function scheduleDarkModeContrastFailsafe(configStore: ReturnType<typeof useConfigStore>) {
  if (typeof window === 'undefined')
    return
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      try {
        const root = document.documentElement
        if (!root.classList.contains('v-theme--dark'))
          return
        const app = document.querySelector('.v-application')
        if (!app)
          return
        const bgS = getComputedStyle(app).backgroundColor
        const fgS = getComputedStyle(app).color
        const bg = parseRgbLike(bgS)
        const fg = parseRgbLike(fgS)
        if (!bg || !fg)
          return
        const lb = relativeLuminance(bg.r, bg.g, bg.b)
        const lf = relativeLuminance(fg.r, fg.g, fg.b)
        const ratio = contrastRatio(lb, lf)
        // تباين منهار فقط — لا نستخدم |lb−lf| صغيراً: قد يعيد فاتحاً بالخطأ مع ثيم داكن صالح
        if (ratio < 2.2) {
          configStore.theme = 'light'
          try {
            const vuetifyTheme = useTheme()
            vuetifyTheme.global.name.value = 'light'
          }
          catch (_) {}
          applyThemeToDocument('light')
          try {
            window.localStorage.setItem(THEME_STORAGE_KEY(), 'light')
          }
          catch (_) {}
        }
      }
      catch (_) {}
    })
  })
}

/** Apply theme to document (classes + data-theme). Instant; no reload. Keeps Vuetify and .dark in sync. */
export function applyThemeToDocument(effective: 'light' | 'dark') {
  if (typeof document === 'undefined' || !document.documentElement)
    return
  const root = document.documentElement
  root.removeAttribute('data-theme')
  root.setAttribute('data-theme', effective)
  root.classList.remove('v-theme--light', 'v-theme--dark', 'dark')
  root.classList.add(`v-theme--${effective}`)
  if (effective === 'dark')
    root.classList.add('dark')

  const surf = THEME_SURFACES[effective]
  try {
    root.style.setProperty('--bg', surf.bg)
    root.style.setProperty('--text', surf.text)
    root.style.setProperty('--card', surf.card)
    root.style.setProperty('--border', surf.border)
    root.style.setProperty('--app-chrome-bg', surf.chrome)
  }
  catch (_) {}

  // يطابق قواعد `body.v-theme--dark` في base/_dark.scss (مثل شريط التمرير) دون الاعتماد على html فقط
  if (typeof document.body !== 'undefined' && document.body) {
    document.body.setAttribute('data-theme', effective)
    document.body.classList.remove('v-theme--light', 'v-theme--dark')
    document.body.classList.add(`v-theme--${effective}`)
    try {
      document.body.style.setProperty('--bg', surf.bg)
      document.body.style.setProperty('--text', surf.text)
      document.body.style.setProperty('--card', surf.card)
      document.body.style.setProperty('--border', surf.border)
      document.body.style.setProperty('--app-chrome-bg', surf.chrome)
    }
    catch (_) {}
  }
}

// Singleton: Blank + Default layouts both call onMounted — بدون هذا يُسجَّل watch و storage عدة مرات → وميض/تعارض ثيم.
let themeSyncBootstrapped = false

// SECTION Init: apply theme without reload; sync Vuetify + document.documentElement. Call after mount (e.g. layout onMounted) so useTheme() is available.
export function initConfigStore() {
  if (themeSyncBootstrapped)
    return
  themeSyncBootstrapped = true

  const userPreferredColorScheme = usePreferredColorScheme()
  const configStore = useConfigStore()

  const applyTheme = () => {
    const effective = resolveEffectiveTheme(configStore.theme, userPreferredColorScheme)
    try {
      const vuetifyTheme = useTheme()
      vuetifyTheme.global.name.value = effective
    }
    catch {
      // Vuetify not ready (e.g. store watcher runs outside component context)
    }
    applyThemeToDocument(effective)
    if (effective === 'dark')
      scheduleDarkModeContrastFailsafe(configStore)
  }

  watch(
    [() => configStore.theme, userPreferredColorScheme],
    applyTheme,
    { immediate: true },
  )

  // عند «تلقائي (النظام)»: إعادة الحساب عند تغيّر prefers-color-scheme حتى لو لم يحدّث VueUse الوسيط
  if (typeof window !== 'undefined' && window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
      if (configStore.theme === 'system')
        applyTheme()
    })
  }

  // Cross-tab sync: when theme changes in another tab, apply here without reload
  if (typeof window !== 'undefined') {
    window.addEventListener('storage', (e: StorageEvent) => {
      if (e.key !== THEME_STORAGE_KEY())
        return
      if (e.newValue === 'light' || e.newValue === 'dark' || e.newValue === 'system')
        configStore.theme = e.newValue as ThemePreference
    })
  }
}
// !SECTION
