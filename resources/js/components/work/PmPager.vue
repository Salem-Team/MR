<script setup lang="ts">
import CrmPagination from '@/components/crm/CrmPagination.vue'

// نفس ترقيم قوائم CRM + اختيار عدد الصفوف
defineProps<{ page: number; lastPage: number; perPage: number; total: number }>()
const emit = defineEmits<{ page: [value: number]; perPage: [value: number] }>()

const perPageOptions = [5, 15, 25, 50, 100].map(value => ({ value, title: `${value} صف` }))
</script>

<template>
  <div v-if="total > 5" class="d-flex flex-wrap align-center justify-space-between gap-3 pa-3">
    <AppSelect
      :model-value="perPage"
      :items="perPageOptions"
      aria-label="عدد الصفوف"
      hide-details
      style="max-inline-size: 130px;"
      @update:model-value="(v: number) => emit('perPage', v)"
    />
    <CrmPagination :model-value="page" :length="lastPage" @update:model-value="(v: number) => emit('page', v)" />
  </div>
</template>
