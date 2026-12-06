<script setup lang="ts">
import { nextTick } from 'vue'
import { useTheme } from 'vuetify'
import { usePreferredColorScheme } from '@vueuse/core'
import { applyThemeToDocument, resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import { themeConfig } from '@themeConfig'
import type { ThemeSwitcherTheme } from '@layouts/types'

const props = defineProps<{
  themes: ThemeSwitcherTheme[]
}>()

const configStore = useConfigStore()
const vuetifyTheme = useTheme()
const preferredColorScheme = usePreferredColorScheme()

const THEME_STORAGE_KEY = themeConfig.app.themeStorageKey || 'app-ui-theme-v1'

/** الثيم الفعلي المعروض (بعد تطبيق «النظام») — للأيقونة والتلميح */
const effectiveTheme = computed(() =>
  resolveEffectiveTheme(configStore.theme, preferredColorScheme),
)

/** تلميح المتصفح الأصلي (بدون VTooltip/VOverlay) — يمنع طبقات z-index تغطي اللوحة بعد النقر */
const nativeTitleHint = computed(() =>
  effectiveTheme.value === 'dark'
    ? 'الوضع الداكن — انقر للتبديل إلى الفاتح'
    : 'الوضع الفاتح — انقر للتبديل إلى الداكن',
)

/** Apply theme instantly: DOM + Vuetify + localStorage. No page reload, no flicker. */
async function applyThemeNow(name: 'light' | 'dark') {
  try {
    if (typeof window !== 'undefined')
      window.localStorage.setItem(THEME_STORAGE_KEY, name)
  }
  catch (_) {}
  configStore.theme = name
  const effective = resolveEffectiveTheme(name, preferredColorScheme)
  vuetifyTheme.global.name.value = effective
  applyThemeToDocument(effective)
  await nextTick()
  vuetifyTheme.global.name.value = effective
}

function toggleThemeNow() {
  applyThemeNow(effectiveTheme.value === 'dark' ? 'light' : 'dark')
}
</script>

<template>
  <!-- زر HTML فقط — بدون IconBtn/VBtn حتى لا تُنشئ Vuetify أي VTooltip/overlay مرتبط بالمكوّن -->
  <button
    type="button"
    class="theme-switcher-btn"
    :aria-label="effectiveTheme === 'dark' ? 'تفعيل الوضع الفاتح' : 'تفعيل الوضع الداكن'"
    :title="nativeTitleHint"
    data-theme-switcher="1"
    @click="toggleThemeNow"
  >
    <VIcon
      :icon="effectiveTheme === 'dark' ? 'tabler-moon-stars' : 'tabler-sun-high'"
      class="theme-switcher-icon"
      size="22"
    />
  </button>
</template>

<style scoped>
.theme-switcher-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 40px;
  min-height: 40px;
  padding: 8px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: rgba(var(--v-theme-on-surface), var(--v-high-emphasis-opacity));
  cursor: pointer;
  transition:
    background 0.2s ease,
    opacity 0.2s ease,
    transform 0.2s ease;
}

.theme-switcher-btn:hover {
  background: rgba(var(--v-theme-on-surface), 0.08);
}

.theme-switcher-btn:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
}

.theme-switcher-icon {
  transition: opacity 0.2s ease, transform 0.2s ease;
}
</style>
