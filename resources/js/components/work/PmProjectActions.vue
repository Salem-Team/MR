<script setup lang="ts">
import PmRowActions from '@/components/work/PmRowActions.vue'

defineProps<{ id: number; name: string; can?: { edit: boolean; delete: boolean } }>()
</script>

<template>
  <PmRowActions
    :name="name"
    :view="`/work/projects/${id}`"
    :edit="can?.edit ? `/work/projects/${id}/edit` : undefined"
    :remove="can?.delete ? { url: `/work/projects/${id}`, message: `حذف المشروع «${name}»؟` } : null"
  />
</template>
