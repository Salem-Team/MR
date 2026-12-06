import '../css/app.css'

import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { registerPlugins } from './plugins'
import App from './App.vue'
import { themeConfig } from '@themeConfig'
import { applyBrandingToDom } from './utils/applyBrandingToDom'
import { brandingDisplayName } from './composables/useBranding'

function resolveAppName(props) {
  const pageProps = props?.initialPage?.props || {}
  const branding = pageProps.branding
  if (branding) {
    const locale = typeof pageProps.locale === 'string' ? pageProps.locale : 'ar'
    return brandingDisplayName(branding, locale)
  }
  return 'Default Company'
}

function applyVuetifyBrandColors(vueApp, colors) {
  if (!colors?.primary_color)
    return
  try {
    const vuetify = vueApp.config.globalProperties.$vuetify
    const themes = vuetify?.theme?.themes?.value || vuetify?.theme?.themes
    if (!themes)
      return
    for (const mode of ['light', 'dark']) {
      const t = themes[mode]
      if (!t?.colors)
        continue
      t.colors.primary = colors.primary_color
      if (colors.secondary_color) {
        t.colors['primary-darken-1'] = colors.secondary_color
        t.colors.secondary = colors.secondary_color
      }
      if (colors.accent_color)
        t.colors.accent = colors.accent_color
      if (mode === 'light') {
        if (colors.surface_warm)
          t.colors.background = colors.surface_warm
        if (colors.ink) {
          t.colors['on-background'] = colors.ink
          t.colors['on-surface'] = colors.ink
        }
      }
    }
  }
  catch {
    // Vuetify may not expose themes the same way across versions
  }
}

createInertiaApp({
  title: (title) => {
    const base = (typeof window !== 'undefined' && window.__crmAppName)
      || 'Default Company'
    if (title && title.trim())
      return title.includes('|') ? title : `${title} | ${base}`
    return base
  },
  resolve: name => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
  setup({ el, App: InertiaApp, props, plugin }) {
    const appName = resolveAppName(props)
    if (typeof window !== 'undefined')
      window.__crmAppName = appName

    themeConfig.app.title = appName
    const branding = props?.initialPage?.props?.branding
    if (branding?.logoLightUrl) {
      themeConfig.app.logo = h('img', {
        src: branding.logoLightUrl,
        alt: appName,
        class: 'app-logo-img',
      })
    }
    if (branding?.colors)
      applyBrandingToDom(branding.colors)

    const primary = branding?.colors?.primary_color || '#1180ee'

    const vueApp = createApp({
      render: () => h(App, {}, {
        default: () => h(InertiaApp, props),
      }),
    })

    vueApp.use(plugin)
    registerPlugins(vueApp)
    vueApp.mount(el)

    applyVuetifyBrandColors(vueApp, branding?.colors)

    // Update Inertia progress bar color if DOM node exists
    try {
      const bar = document.querySelector('#nprogress .bar, .inertia-progress')
      if (bar)
        bar.style.background = primary
    }
    catch {
      // ignore
    }
  },
  progress: {
    color: 'var(--brand-primary)',
    delay: 220,
    includeCSS: true,
    showSpinner: false,
  },
})
