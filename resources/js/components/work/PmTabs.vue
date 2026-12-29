<script setup lang="ts">
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { usePermission } from '@/composables/usePermission'

const props = defineProps<{
  group: 'projects' | 'execution' | 'costs'
  active: string
  only?: string[]
}>()

const GROUPS = {
  projects: [
    { value: 'list', title: 'القائمة', icon: 'tabler-list', href: '/projects' },
    { value: 'phases', title: 'المراحل', icon: 'tabler-route', href: '/projects/phases?tab=phases' },
    { value: 'gantt', title: 'المخطط الزمني', icon: 'tabler-chart-bar', href: '/projects/phases?tab=gantt' },
  ],
  execution: [
    { value: 'tasks', title: 'المهام', icon: 'tabler-clipboard-check', href: '/projects/execution?tab=tasks' },
    { value: 'resources', title: 'المعدات والموارد', icon: 'tabler-tools', href: '/projects/execution?tab=resources' },
    { value: 'partners', title: 'المقاولون والموردون', icon: 'tabler-users', href: '/projects/execution?tab=partners' },
  ],
  costs: [
    { value: 'costs', title: 'التكاليف', icon: 'tabler-report-money', href: '/projects/costs?tab=costs' },
    { value: 'contracts', title: 'العقود', icon: 'tabler-file-certificate', href: '/projects/costs?tab=contracts' },
    { value: 'documents', title: 'المستندات', icon: 'tabler-files', href: '/projects/costs?tab=documents' },
  ],
}

const tabs = computed(() => GROUPS[props.group].filter(t => !props.only || props.only.includes(t.value)))
const loading = ref(false)
const { hasPermission } = usePermission()

const open = (tab: { value: string; href: string }) => {
  if (tab.value !== props.active)
    router.visit(tab.href, { onStart: () => { loading.value = true }, onFinish: () => { loading.value = false } })
}
</script>

<template>
  <div class="mb-4">
    <div class="d-flex align-center gap-2">
      <VTabs :model-value="active" color="primary" show-arrows height="48" class="flex-grow-1" style="min-inline-size: 0;">
        <VTab v-for="tab in tabs" :key="tab.value" :value="tab.value" :prepend-icon="tab.icon" @click="open(tab)">
          {{ tab.title }}
        </VTab>
      </VTabs>
      <VMenu v-if="group === 'projects' && hasPermission('settings.system.view')">
        <template #activator="{ props: menu }">
          <VBtn v-bind="menu" icon="tabler-settings" variant="text" size="small" aria-label="إعدادات المشاريع" title="إعدادات المشاريع" />
        </template>
        <VList density="compact">
          <VListItem prepend-icon="tabler-forms" title="إعدادات فورم المشروع" @click="router.visit('/system/settings/project-form')" />
          <VListItem prepend-icon="tabler-route" title="إعدادات المراحل" @click="router.visit('/system/settings/project-stages')" />
        </VList>
      </VMenu>
    </div>
    <VDivider />
    <VProgressLinear :active="loading" indeterminate color="primary" height="3" aria-label="جارٍ التحميل" />
  </div>
</template>
