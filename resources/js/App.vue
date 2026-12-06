<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePreferredColorScheme } from '@vueuse/core'
import { useTheme } from 'vuetify'
import ScrollToTop from '@core/components/ScrollToTop.vue'
import initCore from '@core/initCore'
import { type ThemePreference, initConfigStore, resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import { hexToRgb } from '@core/utils/colorConverter'
import { safeRouterOn } from '@/utils/inertiaRouterSafe'
import FlashToast from '@/components/FlashToast.vue'
import GlobalConfirmDialog from '@/components/GlobalConfirmDialog.vue'
import GlobalInfoDialog from '@/components/GlobalInfoDialog.vue'
import ExportFlashFeedback from '@/components/ExportFlashFeedback.vue'
import GlobalAlertSnackbar from '@/components/GlobalAlertSnackbar.vue'
import OfflineBanner from '@/components/OfflineBanner.vue'
import { ability } from '@/plugins/casl/ability'
import { usePermissionStore } from '@/stores/permissionStore'
import { userHasUnrestrictedUiAccess } from '@/utils/permissionShared'
import { useDialogStore } from '@/stores/dialogStore'
import AdaptiveInsightsBar from '@/components/AdaptiveInsightsBar.vue'
import { useBranding } from '@/composables/useBranding'

const { global } = useTheme()
const { branding } = useBranding()
// Safe primary RGB for CSS var (theme may not be ready on first render)
const themePrimaryRgb = computed(() => {
  const primary = global.current.value?.colors?.primary
  return primary ? hexToRgb(primary) : (hexToRgb(branding.value.colors.primary_color) || '71,85,105')
})

// CSP-safe: set --v-global-theme-primary via a <style> tag with nonce (no inline style attribute)
function applyThemePrimaryVariable() {
  const rgb = themePrimaryRgb.value
  const selector = ':root, [data-theme], .v-application'
  const css = `${selector} { --v-global-theme-primary: ${rgb}; }`
  let el = document.getElementById('app-theme-primary-var') as HTMLStyleElement | null
  if (!el) {
    el = document.createElement('style')
    el.id = 'app-theme-primary-var'
    const nonce = (typeof window !== 'undefined' && (window as any).__CSP_NONCE__) || ''
    if (nonce)
      el.setAttribute('nonce', nonce)
    document.head.appendChild(el)
  }
  el.textContent = css
}
watch(themePrimaryRgb, () => applyThemePrimaryVariable(), { immediate: true })

initCore()

/** شريط تحميل خفيف عند التنقل (يظهر بعد ~200ms لتفادي الوميض على الطلبات السريعة) */
const navRouteSkeleton = ref(false)
let navRouteSkelTimer: ReturnType<typeof setTimeout> | null = null
function clearNavRouteSkeleton() {
  if (navRouteSkelTimer) {
    clearTimeout(navRouteSkelTimer)
    navRouteSkelTimer = null
  }
  navRouteSkeleton.value = false
}
safeRouterOn('start', () => {
  clearNavRouteSkeleton()
  navRouteSkelTimer = window.setTimeout(() => {
    navRouteSkeleton.value = true
  }, 200)
})
safeRouterOn('finish', clearNavRouteSkeleton)
safeRouterOn('error', clearNavRouteSkeleton)

// ℹ️ Apply theme without reload; run after mount so Vuetify theme is available
onMounted(() => {
  initConfigStore()
  // تحويل أي alert() متبقي في النظام إلى popup احترافي
  const dialogStore = useDialogStore()
  window.alert = (message: string) => {
    dialogStore.showAlert(String(message), 'info')
  }
})

const configStore = useConfigStore()
const preferredColorScheme = usePreferredColorScheme()

/** شريط عنوان المتصفح / PWA — يتبع الوضع الفعلي (فاتح أو داكن) */
watch(
  [() => configStore.theme, preferredColorScheme],
  () => {
    if (typeof document === 'undefined')
      return
    const effective = resolveEffectiveTheme(
      configStore.theme as ThemePreference,
      preferredColorScheme,
    )
    const meta = document.querySelector('meta[name="theme-color"]')
    if (meta)
      meta.setAttribute('content', effective === 'dark'
        ? (branding.value.colors.theme_color_dark || branding.value.colors.secondary_color)
        : (branding.value.colors.theme_color_light || branding.value.colors.primary_color))
  },
  { immediate: true },
)

const page = usePage()
const permissionStore = usePermissionStore()

/** لتنسيقات عامة حسب سياق التكيّف (guided | standard | dense) */
const adaptiveUiMode = computed(() => {
  const ax = (page.props as { adaptive_ux?: { ui_mode?: string } }).adaptive_ux
  const m = ax?.ui_mode
  return typeof m === 'string' && m.length > 0 ? m : 'standard'
})

// Sync CASL ability + permission store with Inertia permissions
// Phase 4: persist user session to IndexedDB for offline display
watch(
  () => (page.props.auth as any)?.user,
  (user) => {
    permissionStore.setUser(user ?? null)

    if (!user) {
      ability.update([])
      metaSet(META_KEYS.userSession, null).catch(() => {})
      metaSet(META_KEYS.userProfile, null).catch(() => {})
      return
    }

    const snapshot = {
      id: user.id,
      name: user.name ?? '',
      email: user.email ?? '',
      role: user.role ?? '',
    }
    metaSet(META_KEYS.userSession, snapshot).catch(() => {})
    metaSet(META_KEYS.userProfile, snapshot).catch(() => {})

    // سوبر أدمن + full_ui_access من Laravel + أدوار الوصول الكامل: CASL manage all — يطابق السايدبار والـ store.
    if (userHasUnrestrictedUiAccess(user)) {
      ability.update([{ action: 'manage', subject: 'all' }])
      return
    }

    const permissions = user.permissions || []
    const rules = permissions.map((slug: string) => {
      const parts = slug.split('.')
      const action = parts.pop() || 'read'
      const subject = parts.join('.') || 'all'

      const actionMap: Record<string, string> = {
        view: 'read',
        read: 'read',
        create: 'create',
        edit: 'update',
        update: 'update',
        delete: 'delete',
        approve: 'manage',
        export: 'read',
        manage: 'manage',
        access: 'read',
      }

      return {
        action: actionMap[action] || action,
        subject,
      }
    })

    ability.update(rules)
  },
  { immediate: true },
)
</script>

<template>
  <VLocaleProvider :rtl="configStore.isAppRTL">
    <!-- Theme primary is set CSP-safe via applyThemePrimaryVariable() (injected <style> with nonce) -->
    <VApp :data-adaptive-ui-mode="adaptiveUiMode">
      <div
        v-if="navRouteSkeleton"
        class="inertia-route-skeleton"
        aria-hidden="true"
      />
      <AdaptiveInsightsBar />
      <OfflineBanner />
      <slot />
      <FlashToast />
      <ExportFlashFeedback />
      <GlobalConfirmDialog />
      <GlobalInfoDialog />
      <GlobalAlertSnackbar />
    </VApp>
  </VLocaleProvider>
</template>

<style>
/* غير scoped: فوق كل المحتوى أثناء انتقال Inertia */
.inertia-route-skeleton {
  position: fixed;
  inset-block-start: 0;
  inset-inline: 0;
  height: 3px;
  z-index: 10050;
  pointer-events: none;
  background: linear-gradient(
    90deg,
    transparent,
    rgba(var(--v-global-theme-primary, 11, 42, 111), 0.25),
    rgba(var(--v-global-theme-primary, 11, 42, 111), 0.72),
    rgba(var(--v-global-theme-primary, 11, 42, 111), 0.25),
    transparent
  );
  background-size: 200% 100%;
  animation: app-inertia-route-skel 0.95s ease-in-out infinite;
}
@keyframes app-inertia-route-skel {
  0% {
    background-position: 100% 0;
  }
  100% {
    background-position: -100% 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .inertia-route-skeleton {
    animation: none;
    background: rgba(var(--v-global-theme-primary, 11, 42, 111), 0.45);
    background-size: auto;
  }
}
</style>
