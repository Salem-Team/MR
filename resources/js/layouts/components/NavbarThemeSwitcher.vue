<script setup lang="ts">
import { useTheme } from 'vuetify'
import { usePreferredColorScheme } from '@vueuse/core'
import { applyThemeToDocument, resolveEffectiveTheme, useConfigStore } from '@core/stores/config'
import ThemeSwitcher from '@core/components/ThemeSwitcher.vue'
import type { ThemeSwitcherTheme } from '@layouts/types'

const themes: ThemeSwitcherTheme[] = [
  { name: 'light', icon: 'tabler-sun-high', label: 'فاتح' },
  { name: 'dark', icon: 'tabler-moon-stars', label: 'داكن' },
  { name: 'system', icon: 'tabler-device-desktop', label: 'تلقائي (النظام)' },
]
</script>

<template>
  <div class="navbar-theme-switcher">
    <ThemeSwitcher :themes="themes" />
  </div>
</template>

<style lang="scss" scoped>
.navbar-theme-switcher {
  display: inline-flex;
  align-items: center;
}
</style>
