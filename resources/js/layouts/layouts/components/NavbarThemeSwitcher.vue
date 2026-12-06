<script setup lang="ts">
import ThemeSwitcher from '@core/components/ThemeSwitcher.vue'
import type { ThemeSwitcherTheme } from '@layouts/types'

const themes: ThemeSwitcherTheme[] = [
  {
    name: 'light',
    icon: 'tabler-sun-high',
  },
  {
    name: 'dark',
    icon: 'tabler-moon-stars',
  },
]
</script>

<template>
  <ThemeSwitcher :themes="themes" />
</template>
