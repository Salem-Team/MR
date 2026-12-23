<script setup lang="ts">
defineProps<{ centers?: { id: number; code: string; name: string }[]; errorMessages?: string }>()

const model = defineModel<number | null>()
</script>

<template>
  <AppSelect
    v-model="model"
    :items="(centers ?? []).map(c => ({ title: `${c.code} - ${c.name}`, value: c.id }))"
    label="مركز التكلفة (اختياري)"
    hint="عند تركه فارغاً يؤخذ مركز المشروع"
    persistent-hint
    clearable
    :error-messages="errorMessages"
  />
</template>
