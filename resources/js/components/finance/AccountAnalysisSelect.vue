<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
  accountId: number | null
  analyses?: Array<{ id: number; account_id: number; label: string }>
  errorMessages?: string
}>()

const model = defineModel<number | null>()

const items = computed(() => (props.analyses ?? [])
  .filter(a => a.account_id === props.accountId)
  .map(a => ({ title: a.label, value: a.id })))
</script>

<template>
  <AppSelect
    v-model="model"
    :items="items"
    label="التحليل (عام › خاص)"
    :hint="accountId ? '' : 'اختر الحساب أولاً'"
    persistent-hint
    clearable
    :error-messages="errorMessages"
  />
</template>
