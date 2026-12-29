<script setup lang="ts">
// قائمة حالة مرحلة المشروع؛ المرحلة التلقائية أو من لا يملك التعديل: عرض فقط
import { router } from '@inertiajs/vue3'
import { STAGE_STATE } from '@/components/work/projectStatus'
import type { ProjectStage } from '@/components/work/projectStatus'

const props = defineProps<{ projectId: number; stage: ProjectStage; can?: boolean }>()

defineSlots<{ default: (p: { menu?: Record<string, any> }) => any }>()

const set = (state: string) => router.patch(`/projects/${props.projectId}/stages`, { stage: props.stage.key, state }, { preserveScroll: true, preserveState: true })
</script>

<template>
  <VMenu v-if="can && stage.editable">
    <template #activator="{ props: menu }">
      <slot :menu="menu" />
    </template>
    <VList density="compact" :aria-label="`حالة مرحلة ${stage.title}`">
      <VListItem
        v-for="(s, key) in STAGE_STATE"
        :key="key"
        :title="s.title"
        :prepend-icon="s.icon"
        :active="stage.state === key"
        @click="set(key)"
      />
    </VList>
  </VMenu>
  <slot v-else :menu="undefined" />
</template>
