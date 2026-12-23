<script setup lang="ts">
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps<{
  group: 'projects' | 'execution' | 'costs'
  active: string
  only?: string[]
}>()

const GROUPS = {
  projects: [
    { value: 'list', title: 'القائمة', icon: 'tabler-list', href: '/work/projects' },
    { value: 'phases', title: 'المراحل', icon: 'tabler-route', href: '/work/pm/projects?tab=phases' },
    { value: 'gantt', title: 'المخطط الزمني', icon: 'tabler-chart-bar', href: '/work/pm/projects?tab=gantt' },
  ],
  execution: [
    { value: 'tasks', title: 'المهام', icon: 'tabler-checklist', href: '/work/pm/execution?tab=tasks' },
    { value: 'resources', title: 'المعدات والموارد', icon: 'tabler-tools', href: '/work/pm/execution?tab=resources' },
    { value: 'partners', title: 'المقاولون والموردون', icon: 'tabler-truck', href: '/work/pm/execution?tab=partners' },
  ],
  costs: [
    { value: 'costs', title: 'التكاليف', icon: 'tabler-report-money', href: '/work/pm/costs?tab=costs' },
    { value: 'contracts', title: 'العقود', icon: 'tabler-file-certificate', href: '/work/pm/costs?tab=contracts' },
    { value: 'documents', title: 'المستندات', icon: 'tabler-files', href: '/work/pm/costs?tab=documents' },
  ],
}

const tabs = computed(() => GROUPS[props.group].filter(t => !props.only || props.only.includes(t.value)))
const loading = ref(false)

const open = (tab: { value: string; href: string }) => {
  if (tab.value !== props.active)
    router.visit(tab.href, { onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
}
</script>

<template>
  <div class="mb-4">
    <VTabs :model-value="active" color="primary" show-arrows height="48">
      <VTab v-for="tab in tabs" :key="tab.value" :value="tab.value" :prepend-icon="tab.icon" @click="open(tab)">
        {{ tab.title }}
      </VTab>
    </VTabs>
    <VDivider />
    <VProgressLinear :active="loading" indeterminate color="primary" height="3" aria-label="جارٍ التحميل" />
  </div>
</template>
