<script setup lang="ts">
import { computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { type NavItemWithPermission, matchTab } from '@/composables/useFilteredNavItems'

const props = defineProps<{ navItems: NavItemWithPermission[] }>()
const page = usePage()

function findGroup(items: NavItemWithPermission[]): NavItemWithPermission | undefined {
  for (const item of items) {
    if (item.tabs && matchTab(item.tabs, page.url))
      return item
    const found = item.children && findGroup(item.children)
    if (found)
      return found
  }
}

const tabs = computed(() => findGroup(props.navItems)?.tabs ?? [])
const active = computed(() => matchTab(tabs.value, page.url)?.to as string | undefined)
</script>

<template>
  <VTabs
    v-if="tabs.length > 1"
    :model-value="active"
    show-arrows
    density="comfortable"
    class="mb-4"
    dir="rtl"
  >
    <VTab
      v-for="tab in tabs"
      :key="String(tab.to)"
      :value="String(tab.to)"
      @click="router.visit(String(tab.to))"
    >
      {{ tab.title }}
    </VTab>
  </VTabs>
</template>
