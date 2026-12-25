<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'

// ترقيم واحد للنظام كله: ترقيم CRM
defineProps<{ modelValue: number; length: number }>()
defineEmits<{ 'update:modelValue': [value: number] }>()
</script>

<template>
  <CrmPagination
    :model-value="modelValue"
    :length="length"
    @update:model-value="(v: number) => $emit('update:modelValue', v)"
  />
</template>
